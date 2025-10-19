<?php

namespace App\Console\Commands;

use App\Models\ImportLead;
use App\Models\LeadContactRef;
use Illuminate\Console\Command;

class ParseLeadContactNames extends Command
{
    protected $signature = 'import:parse-lead-contacts {--limit=0}';

    protected $description = 'Parse contact_names from leads to lead_contact_refs';

    public function handle()
    {
        $q = ImportLead::query();
        if ($this->option('limit')) {
            $q->limit((int) $this->option('limit'));
        }
        $q->chunk(1000, function ($leads) {
            foreach ($leads as $lead) {
                if (empty($lead->contact_names)) {
                    continue;
                }
                $parts = preg_split('/[,;\\n]+/', $lead->contact_names);
                foreach ($parts as $p) {
                    $name = trim($p);
                    if ($name === '') {
                        continue;
                    }
                    LeadContactRef::create([
                        'lead_id' => $lead->id,
                        'contact_raw_name' => $name,
                        'status' => 'pending',
                    ]);
                }
            }
        });

        $this->info('Parsed lead_contact_refs');
    }
}
