<?php

namespace App\Jobs;

use App\Models\EntityMapping;
use App\Models\ImportCompany;
use App\Models\ImportConflict;
use GuzzleHttp\Client;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class CreateCompanyJob implements ShouldQueue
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
        $exists = EntityMapping::where('entity_type', 'company')
            ->where('survivor_staging_id', $this->survivorId)
            ->whereNotNull('crm_id')
            ->exists();
        if ($exists) {
            Log::info("CreateCompanyJob: crm_id already exists for survivor {$this->survivorId}, skipping.");

            return;
        }

        $mappings = EntityMapping::where('entity_type', 'company')
            ->where('survivor_staging_id', $this->survivorId)
            ->pluck('staging_id')
            ->toArray();

        $rows = ImportCompany::whereIn('id', $mappings)->get();

        if ($rows->isEmpty()) {
            Log::warning("CreateCompanyJob: no rows for survivor {$this->survivorId}");

            return;
        }

        $survivor = $rows->firstWhere('id', $this->survivorId) ?? $rows->first();
        $name = $survivor->name ?: 'Без названия';

        $phones = $rows->pluck('normalized_phone')->filter()->unique()->values()->all();
        $emails = $rows->pluck('normalized_email')->filter()->unique()->values()->all();
        $externalIds = $rows->pluck('external_id')->filter()->unique()->values()->all();

        $externalFieldPath = storage_path('app/amo/external_field_ids.json');
        $externalFieldIds = [];
        if (file_exists($externalFieldPath)) {
            $externalFieldIds = json_decode(file_get_contents($externalFieldPath), true) ?: [];
        }

        $externalFieldId = $externalFieldIds['companies'] ?? null;
        $custom_fields_values = [];

        if (!empty($phones)) {
            $phoneFieldId = $externalFieldIds['phone_companies'] ?? null;
            if ($phoneFieldId) {
                $values = [];
                foreach ($phones as $p) {
                    $values[] = ['value' => $p, 'enum' => 'WORK'];
                }
                $custom_fields_values[] = [
                    'field_id' => $phoneFieldId,
                    'values' => $values,
                ];
            }
        }

        if (!empty($emails)) {
            $emailFieldId = $externalFieldIds['email_companies'] ?? null;
            if ($emailFieldId) {
                $values = [];
                foreach ($emails as $e) {
                    $values[] = ['value' => $e, 'enum' => 'WORK'];
                }
                $custom_fields_values[] = [
                    'field_id' => $emailFieldId,
                    'values' => $values,
                ];
            }
        }

        if ($externalFieldId && !empty($externalIds)) {
            $custom_fields_values[] = [
                'field_id' => $externalFieldId,
                'values' => [['value' => (string) $externalIds[0]]],
            ];
        }

        $payload = [
            'name' => $name,
        ];
        if (!empty($custom_fields_values)) {
            $payload['custom_fields_values'] = $custom_fields_values;
        }

        $tokenFile = config('amocrm.token_file', storage_path('app/amo/token_info.json'));
        if (!file_exists($tokenFile)) {
            Log::error("CreateCompanyJob: token file missing: {$tokenFile}");
            $this->fail(new \RuntimeException('Token file missing'));

            return;
        }

        $token = json_decode(file_get_contents($tokenFile), true);
        $accessToken = $token['accessToken'] ?? null;
        $baseDomain = $token['baseDomain'] ?? null;
        if (!$accessToken || !$baseDomain) {
            Log::error('CreateCompanyJob: invalid token file');
            $this->fail(new \RuntimeException('Invalid token file'));

            return;
        }

        $rawBaseDomain = $token['baseDomain'] ?? null;
        Log::info('CreateCompanyJob: raw baseDomain from token file: '.var_export($rawBaseDomain, true));

        $baseHost = $rawBaseDomain !== null ? preg_replace('#^https?://#i', '', rtrim((string) $rawBaseDomain, '/')) : null;

        if (!$baseHost) {
            Log::error('CreateCompanyJob: resolved empty baseHost from token file: '.var_export($rawBaseDomain, true));
            $this->fail(new \RuntimeException('Invalid baseDomain in token file'));

            return;
        }

        $baseUri = 'https://'.$baseHost;
        Log::info("CreateCompanyJob: using resolved base URI: {$baseUri}");

        $client = new Client([
            'base_uri' => $baseUri,
            'headers' => [
                'Authorization' => "Bearer {$accessToken}",
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ],
            'http_errors' => false,
            'timeout' => 30,
        ]);

        try {
            $resp = $client->post('/api/v4/companies', [
                'json' => [$payload],
            ]);
        } catch (\Throwable $e) {
            Log::error('CreateCompanyJob HTTP error: '.$e->getMessage());
            ImportConflict::create([
                'entity_type' => 'company',
                'staging_id' => $this->survivorId,
                'related_data' => ['exception' => $e->getMessage(), 'payload' => $payload],
                'reason' => 'http_error',
            ]);

            return;
        }

        $status = $resp->getStatusCode();
        $body = json_decode((string) $resp->getBody(), true) ?: [];

        if ($status >= 200 && $status < 300) {
            $created = $body['_embedded']['companies'][0] ?? null;
            $crmId = $created['id'] ?? null;

            if ($crmId) {
                EntityMapping::where('entity_type', 'company')->whereIn('staging_id', $mappings)
                    ->update(['crm_id' => $crmId]);

                ImportCompany::whereIn('id', $mappings)->update(['crm_id' => $crmId, 'status' => 'done']);

                Log::info("CreateCompanyJob: created company crm_id={$crmId} for survivor {$this->survivorId}");

                return;
            } else {
                Log::error('CreateCompanyJob: unexpected create response: '.json_encode($body));
            }
        }

        Log::error('CreateCompanyJob failed: status='.$status.' body='.(string) $resp->getBody());
        ImportConflict::create([
            'entity_type' => 'company',
            'staging_id' => $this->survivorId,
            'related_data' => ['status' => $status, 'body' => $body, 'payload' => $payload],
            'reason' => 'api_error',
        ]);
    }
}
