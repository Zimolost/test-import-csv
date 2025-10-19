<?php

namespace App\Console\Commands;

use GuzzleHttp\Client;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class CreateCustomFields extends Command
{
    protected $signature = 'app:create-custom-fields';
    protected $description = 'Command description';

    protected string $tokenFile;

    public function __construct()
    {
        parent::__construct();
        $this->tokenFile = config('amocrm.token_file', storage_path('app/amo/token_info.json'));
    }

    protected function getAccessToken()
    {
        if (!File::exists($this->tokenFile)) {
            throw new \RuntimeException("Token not found: {$this->tokenFile}");
        }
        $token = json_decode(File::get($this->tokenFile), true);

        return $token['accessToken'] ?? throw new \RuntimeException('No accessToken in token file');
    }

    protected function getBaseDomain()
    {
        $token = json_decode(File::get($this->tokenFile), true);

        return $token['baseDomain'] ?? throw new \RuntimeException('No baseDomain in token file');
    }

    public function handle()
    {
        $accessToken = $this->getAccessToken();

        $baseDomain = $this->getBaseDomain();

        $client = new Client([
            'base_uri' => "https://{$baseDomain}",
            'headers' => [
                'Authorization' => "Bearer {$accessToken}",
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ],
            'http_errors' => false,
            'timeout' => 30,
        ]);

        $entities = ['leads', 'contacts', 'companies'];
        $resultIds = [];

        foreach ($entities as $entity) {
            $resp = $client->get("/api/v4/{$entity}/custom_fields");
            $status = $resp->getStatusCode();
            $bodyRaw = (string) $resp->getBody();
            $this->info("GET /{$entity}/custom_fields -> HTTP {$status}");
            $this->line($bodyRaw);

            $body = json_decode($bodyRaw, true);

            $found = null;
            if (!empty($body['_embedded']['custom_fields'])) {
                foreach ($body['_embedded']['custom_fields'] as $f) {
                    if (isset($f['name']) && $f['name'] === 'External ID') {
                        $found = $f;
                        break;
                    }
                }
            } else {
                if (!empty($body) && isset($body['name']) && $body['name'] === 'External ID') {
                    $found = $body;
                }
            }

            if ($found) {
                $this->info("Found existing field for {$entity}: id={$found['id']}, name={$found['name']}");
                $resultIds[$entity] = $found['id'];
                continue;
            }

            $payload = [
                'name' => 'External ID',
                'type' => 'text',
            ];

            $respCreate = $client->post("/api/v4/{$entity}/custom_fields", [
                'json' => $payload,
            ]);

            $statusCreate = $respCreate->getStatusCode();
            $bodyCreateRaw = (string) $respCreate->getBody();
            $this->info("POST /{$entity}/custom_fields -> HTTP {$statusCreate}");
            $this->line($bodyCreateRaw);

            $bodyCreate = json_decode($bodyCreateRaw, true);

            $created = null;
            if (!empty($bodyCreate['_embedded']['custom_fields'][0])) {
                $created = $bodyCreate['_embedded']['custom_fields'][0];
            } elseif (!empty($bodyCreate) && isset($bodyCreate['id'])) {
                $created = $bodyCreate;
            }

            if ($statusCreate >= 200 && $statusCreate < 300 && $created && isset($created['id'])) {
                $this->info("Created External ID for: {$entity}, id={$created['id']}");
                $resultIds[$entity] = $created['id'];
            } else {
                $this->error("Failed to create field for {$entity}, status {$statusCreate}, body={$bodyCreateRaw}");
            }
        }

        $outPath = storage_path('app/amo/external_field_ids.json');
        file_put_contents($outPath, json_encode($resultIds, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        $this->info("Saved created/existing field ids to {$outPath}");
    }
}
