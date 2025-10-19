<?php

namespace App\Console\Commands;

use App\Models\EntityMapping;
use App\Models\ImportLead;
use Illuminate\Console\Command;

class ConstructEntityMappingsLeads extends Command
{
    protected $signature = 'construct-entity-mappings:leads {--group-by=external_id}';
    protected $description = 'Construct entity mappings for leads (group by external_id|title|company_name|contact_names)';

    public function handle()
    {
        $groupBy = $this->option('group-by') ?? 'external_id';
        $this->info("Grouping leads by: {$groupBy}");

        $groups = [];

        ImportLead::chunk(2000, function ($rows) use (&$groups, $groupBy) {
            foreach ($rows as $r) {
                $key = null;

                if ($groupBy === 'external_id' && !empty($r->external_id)) {
                    $key = 'ext:'.trim((string) $r->external_id);
                } elseif ($groupBy === 'title' && !empty($r->name)) {
                    $key = 'title:'.mb_strtolower(trim($r->name));
                } elseif ($groupBy === 'company_name' && !empty($r->company_name)) {
                    $key = 'company:'.mb_strtolower(trim($r->company_name));
                } elseif ($groupBy === 'contact_names' && !empty($r->contact_names)) {
                    $key = 'contact:'.mb_strtolower(trim($r->contact_names));
                } else {
                    $key = '__empty_lead_'.$r->id;
                }

                $groups[$key][] = $r->id;
            }
        });

        $this->info('Groups collected: '.count($groups));

        foreach ($groups as $groupKey => $ids) {
            if (count($ids) === 1) {
                $id = $ids[0];
                EntityMapping::updateOrCreate(
                    ['entity_type' => 'lead', 'staging_id' => $id],
                    ['survivor_staging_id' => $id, 'action' => 'create', 'meta' => ['group' => $groupKey]]
                );
                continue;
            }

            $rows = ImportLead::whereIn('id', $ids)->get();

            $survivor = $rows->first(fn ($r) => !empty($r->external_id))
                        ?? $rows->sortByDesc(fn ($r) => (int) !empty($r->company_name) + (int) !empty($r->contact_names) + (int) !empty($r->budget) + (int) !empty($r->name)
                        )->first()
                        ?? $rows->first();

            $distinctExternal = $rows->pluck('external_id')->filter()->unique()->count();
            $distinctCompanies = $rows->pluck('company_name')->filter()->unique()->count();
            $distinctContacts = $rows->pluck('contact_names')->filter()->unique()->count();

            if (($distinctExternal + $distinctCompanies + $distinctContacts) > 3) {
                foreach ($rows as $r) {
                    EntityMapping::updateOrCreate(
                        ['entity_type' => 'lead', 'staging_id' => $r->id],
                        ['survivor_staging_id' => null, 'action' => 'needs_review', 'meta' => [
                            'group' => $groupKey,
                            'external_ids' => $rows->pluck('external_id')->filter()->unique()->values()->all(),
                            'companies' => $rows->pluck('company_name')->filter()->unique()->values()->all(),
                            'contacts' => $rows->pluck('contact_names')->filter()->unique()->values()->all(),
                        ]]
                    );
                }
                $this->line("Group needs_review: '{$groupKey}' (ids: ".implode(',', $ids).')');
                continue;
            }

            foreach ($rows as $r) {
                EntityMapping::updateOrCreate(
                    ['entity_type' => 'lead', 'staging_id' => $r->id],
                    [
                        'survivor_staging_id' => $survivor->id,
                        'action' => ($r->id == $survivor->id ? 'create' : 'merged_into'),
                        'meta' => ['group' => $groupKey],
                    ]
                );
            }

            $this->line("Grouped '{$groupKey}' => survivor {$survivor->id}, members: ".count($ids));
        }

        $this->info('Entity mappings construction for leads finished.');
    }
}
