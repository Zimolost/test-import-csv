<?php

namespace App\Console\Commands;

use App\Models\ImportCompany;
use App\Models\ImportContact;
use App\Services\ImportNormalizer;
use Illuminate\Console\Command;

class ImportNormalize extends Command
{
    protected $signature = 'import:normalize';
    protected $description = 'Normalize imported staging data (normalized_* fields)';

    public function handle()
    {
        $this->info('Normalizing companies...');
        ImportCompany::chunk(1000, function ($rows) {
            foreach ($rows as $r) {
                $r->normalized_phone = ImportNormalizer::normalizePhone($r->phone);
                $r->normalized_email = ImportNormalizer::normalizeEmail($r->email);
                $r->save();
            }
        });
        $this->info('Companies normalized.');

        $this->info('Normalizing contacts...');
        ImportContact::chunk(1000, function ($rows) {
            foreach ($rows as $r) {
                $r->normalized_phone = ImportNormalizer::normalizePhone($r->phone);
                $r->normalized_email = ImportNormalizer::normalizeEmail($r->email);
                $r->save();
            }
        });
        $this->info('Contacts normalized.');

        $this->info('Normalization finished.');
    }
}
