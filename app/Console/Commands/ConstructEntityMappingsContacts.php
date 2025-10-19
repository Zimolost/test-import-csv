<?php

namespace App\Console\Commands;

use App\Models\EntityMapping;
use App\Models\ImportContact;
use Illuminate\Console\Command;

class ConstructEntityMappingsContacts extends Command
{
    protected $signature = 'construct-entity-mappings:contacts {--group-by=external_id}';
    protected $description = 'Construct entity mappings for contacts (group by external_id|phone|email|name_company)';

    public function handle()
    {
        $groupBy = $this->option('group-by');

        $this->info("Grouping contacts by: {$groupBy}");

        $groups = [];

        ImportContact::chunk(2000, function ($rows) use (&$groups, $groupBy) {
            foreach ($rows as $r) {
                $key = null;
                if ($groupBy === 'external_id' && $r->external_id) {
                    $key = 'ext:'.trim((string) $r->external_id);
                } elseif ($groupBy === 'phone' && $r->normalized_phone) {
                    $key = 'phone:'.$r->normalized_phone;
                } elseif ($groupBy === 'email' && $r->normalized_email) {
                    $key = 'email:'.$r->normalized_email;
                } else {
                    $nm = trim((string) $r->name);
                    $cn = trim((string) $r->company_name);
                    $key = 'name_company:'.mb_strtolower($nm).'|'.mb_strtolower($cn);
                    if ($nm === '') {
                        $key = '__empty_'.$r->id;
                    }
                }
                $groups[$key][] = $r->id;
            }
        });

        $this->info('Groups: '.count($groups));

        foreach ($groups as $k => $ids) {
            if (count($ids) === 1) {
                $id = $ids[0];
                EntityMapping::updateOrCreate(
                    ['entity_type' => 'contact', 'staging_id' => $id],
                    ['survivor_staging_id' => $id, 'action' => 'create', 'meta' => ['group' => $k]]
                );

                continue;
            }

            $rows = ImportContact::whereIn('id', $ids)->get();

            $survivor = $rows->first(fn ($r) => !empty($r->external_id))
                     ?? $rows->sortByDesc(fn ($r) => (int) !empty($r->normalized_phone) + (int) !empty($r->normalized_email))->first()
                     ?? $rows->first();

            $distinctPhones = $rows->pluck('normalized_phone')->filter()->unique()->count();
            $distinctEmails = $rows->pluck('normalized_email')->filter()->unique()->count();
            $distinctExt = $rows->pluck('external_id')->filter()->unique()->count();

            if (($distinctPhones + $distinctEmails + $distinctExt) > 2) {
                foreach ($rows as $r) {
                    EntityMapping::updateOrCreate(
                        ['entity_type' => 'contact', 'staging_id' => $r->id],
                        ['survivor_staging_id' => $survivor->id, 'action' => ($r->id == $survivor->id ? 'create' : 'merged_into'), 'meta' => ['group' => $k]]
                    );
                }
                $this->line("Grouped contacts {$k} => survivor {$survivor->id} (".count($ids).')');
            }
            $this->info('Finished contact mappings.');
        }
    }
}
