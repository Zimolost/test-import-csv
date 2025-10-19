<?php

namespace App\Console\Commands;

use App\Jobs\CreateContactJob;
use App\Models\EntityMapping;
use Illuminate\Console\Command;

class CreateContactsFromStagging extends Command
{
    protected $signature = 'create-contacts-from-stagging';

    protected $description = 'Command description';

    public function handle()
    {
        $sids = EntityMapping::where('entity_type', 'contact')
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
                CreateContactJob::dispatch($sid);
            }
            echo 'Dispatched batch '.($i / $batchSize + 1).', '.count($chunk)." jobs\n";
            sleep($sleepSeconds);
        }
    }
}
