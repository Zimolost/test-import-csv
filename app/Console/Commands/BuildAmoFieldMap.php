<?php

namespace App\Console\Commands;

use GuzzleHttp\Client;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class BuildAmoFieldMap extends Command
{
    protected $signature = 'amocrm:build-field-map';

    protected $description = 'Fetch external id + phone/email field ids for leads/contacts/companies';

    public function handle()
    {
        $tokenFile = config('amocrm.token_file', storage_path('app/amo/token_info.json'));
        if (!File::exists($tokenFile)) {
            $this->error("Token not found {$tokenFile}");

            return 1;
        }

        $token = json_decode(File::get($tokenFile), true);
        $accessToken = $token['accessToken'];
        $baseDomain = $token['baseDomain'];

        if (!$accessToken || !$baseDomain) {
            $this->error('Invalid token file (missing accessToken or baseDomain).');

            return 1;
        }

        $client = new Client([
            'base_uri' => "https://{$baseDomain}",
            'headers' => [
                'Authorization' => "Bearer {$accessToken}",
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ],
            'http_erros' => false,
            'timeout' => 30,
        ]);

        $entities = ['leads', 'contacts', 'companies'];
        $map = [];
        foreach ($entities as $entity) {
            $this->info("Get api/v4/{$entity}/custom_fields");
            $resp = $client->get("/api/v4/{$entity}/custom_fields");
            $status = $resp->getStatusCode();
            $body = json_decode((string) $resp->getBody(), true) ?: [];

            if ($status < 200 || $status >= 300) {
                $this->error("Failed to fetch {$entity} fields: HTTP {$status}");
                continue;
            }

            $fields = $body['_embedded']['custom_fields'] ?? [];

            foreach ($fields as $f) {
                if (!empty($f['name']) && mb_strtolower($f['name']) === 'external id') {
                    $map[$entity] = (int) $f['id'];
                }

                if (!empty($f['code']) && mb_strtoupper($f['code']) === 'PHONE') {
                    $map['phone_'.$entity] = (int) $f['id'];
                }
                if (!empty($f['code']) && mb_strtoupper($f['code']) === 'EMAIL') {
                    $map['email_'.$entity] = (int) $f['id'];
                }

                if (empty($f['code']) && !empty($f['type']) && $f['type'] === 'multitext') {
                    $nameLower = mb_strtolower($f['name'] ?? '');
                    if (mb_strpos($nameLower, 'телефон') !== false || mb_strpos($nameLower, 'phone') !== false) {
                        $map['phone_'.$entity] = $map['phone_'.$entity] ?? (int) $f['id'];
                    }
                    if (mb_strpos($nameLower, 'email') !== false || mb_strpos($nameLower, 'почта') !== false) {
                        $map['email_'.$entity] = $map['email_'.$entity] ?? (int) $f['id'];
                    }
                }
            }
        }

        $out = storage_path('app/amo/external_field_ids.json');
        File::ensureDirectoryExists(dirname($out));
        File::put($out, json_encode($map, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        $this->info("Saved field map to: {$out}");
        $this->line(json_encode($map, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        return 0;
    }
}
