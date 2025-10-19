<?php

namespace App\Console\Commands;

use App\Models\EntityMapping;
use App\Models\ImportCompany;
use Illuminate\Console\Command;

class ConstructEntityMappings extends Command
{
    protected $signature = 'construct-entity-mappings {--group-by=name}';
    protected $description = 'Build entity_mappings for companies by grouping staging rows. Default grouping by "name".';

    public function handle()
    {
        $groupBy = $this->option('group-by') ?? 'name';
        $this->info("Constructing entity mappings, grouping by '{$groupBy}'...");

        $groups = [];

        ImportCompany::chunk(2000, function ($rows) use (&$groups, $groupBy) {
            foreach ($rows as $r) {
                $key = trim((string) ($r->{$groupBy} ?? $r->name));
                if ($key === '') {
                    $key = '__empty__'.$r->id;
                }
                $groups[$key][] = $r->id;
            }
        });

        $this->info('Groups collected: '.count($groups));

        foreach ($groups as $groupKey => $ids) {
            if (count($ids) === 1) {
                $id = $ids[0];
                EntityMapping::updateOrCreate(
                    ['entity_type' => 'company', 'staging_id' => $id],
                    ['survivor_staging_id' => $id, 'action' => 'create', 'meta' => ['group' => $groupKey]]
                );
                continue;
            }

            $rows = ImportCompany::whereIn('id', $ids)->get();

            // выбрать survivor
            // первая запись с external_id
            $survivor = $rows->first(function ($r) {
                return !empty($r->external_id);
            });

            // если нет external_id - выбрать наиболее 'полную' запись (phone/email)
            if (!$survivor) {
                $survivor = $rows->sortByDesc(function ($r) {
                    return (int) !empty($r->normalized_phone) + (int) !empty($r->normalized_email);
                })->first();
            }

            // если всё ещё нет survivor - возьмём первый элемент
            if (!$survivor) {
                $survivor = $rows->first();
            }

            // считаем сколько у группы уникальных контактных точек — простой эвристический контроль
            $distinctEmails = $rows->pluck('normalized_email')->filter()->unique()->count();
            $distinctPhones = $rows->pluck('normalized_phone')->filter()->unique()->count();
            $distinctExt = $rows->pluck('external_id')->filter()->unique()->count();

            // если слишком много разных контактов/внешних id - помечаем needs_review
            if (($distinctEmails + $distinctPhones + $distinctExt) > 3) {
                foreach ($rows as $r) {
                    EntityMapping::updateOrCreate(
                        ['entity_type' => 'company', 'staging_id' => $r->id],
                        ['survivor_staging_id' => null, 'action' => 'needs_review', 'meta' => ['group' => $groupKey, 'emails' => $rows->pluck('normalized_email')->filter()->unique()->values()->all(), 'phones' => $rows->pluck('normalized_phone')->filter()->unique()->values()->all()]]
                    );
                }
                $this->line("Group needs_review: '{$groupKey}' (ids: ".implode(',', $ids).')');
                continue;
            }

            foreach ($rows as $r) {
                EntityMapping::updateOrCreate(
                    ['entity_type' => 'company', 'staging_id' => $r->id],
                    ['survivor_staging_id' => $survivor->id, 'action' => ($r->id == $survivor->id ? 'create' : 'merged_into'), 'meta' => ['group' => $groupKey]]
                );
            }

            $this->line("Grouped '{$groupKey}' => survivor {$survivor->id}, members: ".count($ids));
        }

        $this->info('Entity mappings construction finished.');

        return 0;
    }
}
