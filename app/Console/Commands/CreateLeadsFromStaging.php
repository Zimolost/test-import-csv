<?php

namespace App\Console\Commands;

use App\Jobs\CreateLeadJob;
use App\Models\EntityMapping;
use Illuminate\Console\Command;

class CreateLeadsFromStaging extends Command
{
    protected $signature = 'create-leads-from-staging';
    protected $description = 'Dispatch CreateLeadJob for all leads ready to be created';

    public function handle()
    {
        $sids = EntityMapping::where('entity_type', 'lead')
            ->where('action', 'create')
            ->pluck('survivor_staging_id')
            ->unique()
            ->values()
            ->all();

        $batchSize = 50;
        $sleepSeconds = 2;

        $total = count($sids);
        $this->info("Dispatching {$total} leads in batches of {$batchSize}...");

        for ($i = 0; $i < $total; $i += $batchSize) {
            $chunk = array_slice($sids, $i, $batchSize);

            foreach ($chunk as $sid) {
                CreateLeadJob::dispatch($sid);
            }

            $batchNumber = intval($i / $batchSize) + 1;
            $this->line("Dispatched batch {$batchNumber}, ".count($chunk).' jobs.');
            sleep($sleepSeconds);
        }

        $this->info('All CreateLeadJob jobs have been dispatched.');
    }
}
