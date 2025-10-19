<?php

namespace App\Console\Commands;

use App\Jobs\CreateCompanyJob;
use App\Models\EntityMapping;
use Illuminate\Console\Command;

class CreateCompaniesFromStaging extends Command
{
    protected $signature = 'create-companies-from-staging';

    protected $description = 'Command description';

    public function handle()
    {
        $sids = EntityMapping::where('entity_type', 'company')
            ->where('action', 'create')
            ->pluck('survivor_staging_id')
            ->unique()
            ->values()
            ->all();

        $batchSize = 50;
        $sleepSeconds = 2;

        for ($i = 0; $i < count($sids); $i += $batchSize) {
            $chunk = array_slice($sids, $i, $batchSize);
            foreach ($chunk as $sid) {
                CreateCompanyJob::dispatch($sid);
            }
            echo 'Dispatched batch '.($i / $batchSize + 1).', '.count($chunk)." jobs\n";
            sleep($sleepSeconds);
        }
    }
}
