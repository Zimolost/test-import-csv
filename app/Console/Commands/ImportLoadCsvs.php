<?php

namespace App\Console\Commands;

use App\Models\ImportCompany;
use App\Models\ImportContact;
use App\Models\ImportLead;
use App\Services\ImportNormalizer;
use Illuminate\Console\Command;
use League\Csv\Reader;

class ImportLoadCsvs extends Command
{
    protected $signature = 'import:load {companies} {contacts} {leads}';
    protected $description = 'Load CSV files into staging tables';

    public function handle()
    {
        $this->info('Starting import...');

        $this->loadCompanies($this->argument('companies'));
        $this->loadContacts($this->argument('contacts'));
        $this->loadLeads($this->argument('leads'));

        $this->info('Import completed.');
    }

    protected function loadCompanies($path)
    {
        $csv = Reader::from($path, 'r');
        $csv->setHeaderOffset(0);
        foreach ($csv as $row) {
            ImportCompany::create([
                'external_id' => $row['external_id'] ?? null,
                'name' => $row['name'] ?? null,
                'phone' => $row['phone'] ?? null,
                'email' => $row['email'] ?? null,
                'normalized_phone' => ImportNormalizer::normalizePhone($row['phone']),
                'normalized_email' => ImportNormalizer::normalizeEmail($row['email']),
                'raw' => json_encode($row),
            ]);
        }
        $this->info('Companies loaded.');
    }

    protected function loadContacts($path)
    {
        $csv = Reader::from($path, 'r');
        $csv->setHeaderOffset(0);
        foreach ($csv as $row) {
            ImportContact::create([
                'external_id' => $row['external_id'] ?? null,
                'name' => $row['name'] ?? null,
                'phone' => $row['phone'] ?? null,
                'email' => $row['email'] ?? null,
                'company_name' => $row['company_name'] ?? null,
                'normalized_phone' => ImportNormalizer::normalizePhone($row['phone']),
                'normalized_email' => ImportNormalizer::normalizeEmail($row['email']),
                'raw' => json_encode($row),
            ]);
        }
        $this->info('Contacts loaded.');
    }

    protected function loadLeads($path)
    {
        $csv = Reader::from($path, 'r');
        $csv->setHeaderOffset(0);
        foreach ($csv as $row) {
            ImportLead::create([
                'external_id' => $row['external_id'] ?? null,
                'name' => $row['name'] ?? null,
                'budget' => $row['budget'] ?? null,
                'company_name' => $row['company_name'] ?? null,
                'contact_names' => $row['contact_names'] ?? null,
                'pipeline_name' => $row['pipeline_name'] ?? null,
                'status_name' => $row['status_name'] ?? null,
                'raw' => json_encode($row),
            ]);
        }
        $this->info('Leads loaded.');
    }
}
