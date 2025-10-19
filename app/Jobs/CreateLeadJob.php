<?php

namespace App\Jobs;

use App\Models\EntityMapping;
use App\Models\ImportCompany;
use App\Models\ImportContact;
use App\Models\ImportLead;
use GuzzleHttp\Client;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class CreateLeadJob implements ShouldQueue
{
    use Queueable;

    public int $survivorId;

    public function __construct(int $survivorId)
    {
        $this->survivorId = $survivorId;
        $this->queue = 'import';
    }

    public function handle(): void
    {
        $exists = EntityMapping::where('entity_type', 'lead')
            ->where('survivor_staging_id', $this->survivorId)
            ->whereNotNull('crm_id')
            ->exists();

        if ($exists) {
            Log::info("CreateLeadJob: crm_id already exists for survivor {$this->survivorId}");

            return;
        }

        $mappings = EntityMapping::where('entity_type', 'lead')
            ->where('survivor_staging_id', $this->survivorId)
            ->pluck('staging_id')->toArray();

        $rows = ImportLead::whereIn('id', $mappings)->get();
        if ($rows->isEmpty()) {
            Log::warning("CreateLeadJob: no staging rows for survivor {$this->survivorId}");

            return;
        }

        $survivor = $rows->firstWhere('id', $this->survivorId) ?? $rows->first();

        $contactsCrm = [];
        if (!empty($survivor->contact_name) || !empty($survivor->contact_staging_id)) {
            if (!empty($survivor->contact_staging_id)) {
                $map = EntityMapping::where('entity_type', 'contact')->where('staging_id', $survivor->contact_staging_id)->first();
                if ($map && !empty($map->crm_id)) {
                    $contactsCrm[] = (int) $map->crm_id;
                }
            } else {
                $cRow = ImportContact::where('name', $survivor->contact_name)->first();
                if ($cRow) {
                    $map = EntityMapping::where('entity_type', 'contact')->where('staging_id', $cRow->id)->first();
                    if ($map && !empty($map->crm_id)) {
                        $contactsCrm[] = (int) $map->crm_id;
                    }
                }
            }
        }

        $linkedCompanyId = null;
        if (!empty($survivor->company_name) || !empty($survivor->company_staging_id)) {
            if (!empty($survivor->company_staging_id)) {
                $map = EntityMapping::where('entity_type', 'company')->where('staging_id', $survivor->company_staging_id)->first();
                if ($map && !empty($map->crm_id)) {
                    $linkedCompanyId = (int) $map->crm_id;
                }
            } else {
                $companyRow = ImportCompany::where('name', $survivor->company_name)->first();
                if ($companyRow) {
                    $map = EntityMapping::where('entity_type', 'company')->where('staging_id', $companyRow->id)->first();
                    if ($map && !empty($map->crm_id)) {
                        $linkedCompanyId = (int) $map->crm_id;
                    }
                }
            }
        }

        $payloadLead = [
            'name' => $survivor->title ?? ($survivor->name ?? 'Сделка'),
            'price' => (int) ($survivor->price ?? 0),
        ];

        if (!empty($survivor->pipeline_id)) {
            $payloadLead['pipeline_id'] = (int) $survivor->pipeline_id;
        }
        if (!empty($survivor->status_id)) {
            $payloadLead['status_id'] = (int) $survivor->status_id;
        }
        if (!empty($survivor->responsible_user_id)) {
            $payloadLead['responsible_user_id'] = (int) $survivor->responsible_user_id;
        }

        $custom = [];

        $extIds = json_decode(file_get_contents(storage_path('app/amo/external_field_ids.json')), true) ?: [];

        $leadExternalFieldId = $extIds['leads'] ?? null;
        if (!$leadExternalFieldId) {
            $leadExternalFieldId = 2524113;
        }

        $externalIds = $rows->pluck('external_id')->filter()->unique()->values()->all();
        if ($leadExternalFieldId && $externalIds) {
            $custom[] = [
                'field_id' => (int) $leadExternalFieldId,
                'values' => [['value' => (string) $externalIds[0]]],
            ];
        }

        $utmFields = [
            'utm_content' => $extIds['utm_content'] ?? 2518781,
            'utm_medium' => $extIds['utm_medium'] ?? 2518783,
            'utm_campaign' => $extIds['utm_campaign'] ?? 2518785,
            'utm_source' => $extIds['utm_source'] ?? 2518787,
            'utm_term' => $extIds['utm_term'] ?? 2518789,
            'utm_referrer' => $extIds['utm_referrer'] ?? 2518791,
            'roistat' => $extIds['roistat'] ?? 2518793,
            'referrer' => $extIds['referrer'] ?? 2518795,
        ];

        foreach ($utmFields as $key => $fieldId) {
            if ($fieldId && !empty($survivor[$key])) {
                $custom[] = [
                    'field_id' => (int) $fieldId,
                    'values' => [['value' => (string) $survivor[$key]]],
                ];
            }
        }

        if ($custom) {
            $payloadLead['custom_fields_values'] = $custom;
        }

        if ($contactsCrm) {
            $payloadLead['contacts_id'] = array_map('intval', $contactsCrm);
        }
        if ($linkedCompanyId) {
            $payloadLead['linked_company_id'] = (int) $linkedCompanyId;
        }

        $token = json_decode(file_get_contents(config('amocrm.token_file', storage_path('app/amo/token_info.json'))), true);
        $accessToken = $token['accessToken'] ?? null;
        $baseDomain = $token['baseDomain'] ?? null;

        if (!$accessToken || !$baseDomain) {
            Log::error("CreateLeadJob: missing amocrm token_info for survivor {$this->survivorId}");

            return;
        }

        $client = new Client([
            'base_uri' => "https://{$baseDomain}",
            'headers' => [
                'Authorization' => "Bearer {$accessToken}",
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ],
        ]);

        try {
            $resp = $client->post('/api/v4/leads', ['json' => [$payloadLead]]);
        } catch (\Throwable $e) {
            Log::error('CreateLeadJob HTTP error: '.$e->getMessage());

            return;
        }

        $status = $resp->getStatusCode();
        $body = json_decode((string) $resp->getBody(), true) ?: [];

        if ($status >= 200 && $status < 300) {
            $created = $body['_embedded']['leads'][0] ?? null;
            $crmId = $created['id'] ?? null;
            if ($crmId) {
                EntityMapping::where('entity_type', 'lead')->whereIn('staging_id', $mappings)->update(['crm_id' => $crmId]);
                ImportLead::whereIn('id', $mappings)->update(['crm_id' => $crmId, 'status' => 'done']);
                Log::info("CreateLeadJob: created lead {$crmId} for survivor {$this->survivorId}");

                return;
            }
        }

        Log::error("CreateLeadJob failed: status={$status} body=".json_encode($body));
    }
}
