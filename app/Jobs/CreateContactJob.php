<?php

namespace App\Jobs;

use App\Models\EntityMapping;
use App\Models\ImportCompany;
use App\Models\ImportConflict;
use App\Models\ImportContact;
use GuzzleHttp\Client;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class CreateContactJob implements ShouldQueue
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
        $exists = EntityMapping::where('entity_type', 'contact')
            ->where('survivor_staging_id', $this->survivorId)
            ->whereNotNull('crm_id')
            ->exists();
        if ($exists) {
            Log::info("CreateContactJob: crm_id already exists for survivor {$this->survivorId}");

            return;
        }

        $mappings = EntityMapping::where('entity_type', 'contact')
            ->where('survivor_staging_id', $this->survivorId)
            ->pluck('staging_id')->toArray();

        $rows = ImportContact::whereIn('id', $mappings)->get();
        if ($rows->isEmpty()) {
            return;
        }

        $survivor = $rows->firstWhere('id', $this->survivorId) ?? $rows->first();

        $companyCrmId = null;
        if (!empty($survivor->company_name)) {
            $companyRow = ImportCompany::where('name', $survivor->company_name)->first();
            if ($companyRow) {
                $map = EntityMapping::where('entity_type', 'company')->where('staging_id', $companyRow->id)->first();
                $companyCrmId = $map->crm_id ?? null;
            }
        }

        $phones = $rows->pluck('normalized_phone')->filter()->unique()->values()->all();
        $emails = $rows->pluck('normalized_email')->filter()->unique()->values()->all();
        $externalIds = $rows->pluck('external_id')->filter()->unique()->values()->all();

        $payload = ['name' => $survivor->name ?: 'Без имени'];
        $custom = [];
        $extIds = json_decode(file_get_contents(storage_path('app/amo/external_field_ids.json')), true) ?: [];
        $contactExternalFieldId = $extIds['contacts'] ?? null;
        $phoneField = $extIds['phone_contacts'] ?? null;
        $emailField = $extIds['email_contacts'] ?? null;

        $phoneWorkEnumId = 4903047;
        $emailWorkEnumId = 4903059;
        if ($phoneField && $phones) {
            $values = [];
            foreach ($phones as $p) {
                $values[] = ['value' => $p, 'enum_id' => (int) $phoneWorkEnumId];
            }
            $custom[] = ['field_id' => $phoneField, 'values' => $values];
        }

        if ($emailField && $emails) {
            $values = [];
            foreach ($emails as $e) {
                $values[] = ['value' => $e, 'enum_id' => (int) $emailWorkEnumId];
            }
            $custom[] = ['field_id' => $emailField, 'values' => $values];
        }

        if ($contactExternalFieldId && $externalIds) {
            $custom[] = ['field_id' => $contactExternalFieldId, 'values' => [['value' => (string) $externalIds[0]]]];
        }
        if ($custom) {
            $payload['custom_fields_values'] = $custom;
        }
        if ($companyCrmId) {
            $payload['linked_company_id'] = $companyCrmId;
        }

        $token = json_decode(file_get_contents(config('amocrm.token_file', storage_path('app/amo/token_info.json'))), true);
        $accessToken = $token['accessToken'];
        $baseDomain = $token['baseDomain'];

        $client = new Client([
            'base_uri' => "https://{$baseDomain}",
            'headers' => [
                'Authorization' => "Bearer {$accessToken}",
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ],
        ]);

        try {
            $resp = $client->post('/api/v4/contacts', ['json' => [$payload]]);
        } catch (\Throwable $e) {
            ImportConflict::create(['entity_type' => 'contact', 'staging_id' => $this->survivorId, 'related_data' => ['err' => $e->getMessage(), 'payload' => $payload], 'reason' => 'http']);
            Log::error('CreateContactJob HTTP error: '.$e->getMessage());

            return;
        }

        $status = $resp->getStatusCode();
        $body = json_decode((string) $resp->getBody(), true) ?: [];
        if ($status >= 200 && $status < 300) {
            $created = $body['_embedded']['contacts'][0] ?? null;
            $crmId = $created['id'] ?? null;
            if ($crmId) {
                EntityMapping::where('entity_type', 'contact')->whereIn('staging_id', $mappings)->update(['crm_id' => $crmId]);
                ImportContact::whereIn('id', $mappings)->update(['crm_id' => $crmId, 'status' => 'done']);
                Log::info("CreateContactJob: created contact {$crmId} for survivor {$this->survivorId}");

                return;
            }
        }
        ImportConflict::create(['entity_type' => 'contact', 'staging_id' => $this->survivorId, 'related_data' => ['status' => $status, 'body' => $body], 'reason' => 'api_error']);
        Log::error("CreateContactJob failed: status={$status} body=".json_encode($body));
    }
}
