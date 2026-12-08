<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Finds rows linking one user's records to another user's, which the unscoped routes and validation fixed on
 * 2026-11-06 allowed. By default it only reports. With --fix it removes the cross-user links (entries, results,
 * bloodline links, sale listings) and clears foreign clutch references. Pairings made from another user's birds
 * are only listed: they belong to the user who made them, so review them before deleting.
 *
 * Race rows are checked in the race tables (races, flights, entries, results, winnings). The old OLR and club tables
 * they were copied from are only kept as a backup and are not checked.
 *
 * Not detectable: races renamed or flights created inside another user's race (those rows have no record of who
 * changed them).
 */
class FindCrossUserRows extends Command
{
    protected $signature = 'security:cross-user-rows
        {--fix : Remove the cross-user links and clear foreign clutch references}
        {--details : List the ids of every row found}';

    protected $description = 'Find (and optionally remove) rows that link one user\'s data to another user\'s';

    public function handle(): int
    {
        $checks = $this->checks();
        $rows = [];
        $found = 0;

        foreach ($checks as $name => $check) {
            $ids = $check['query']()->pluck('id')->all();
            $found += count($ids);
            $rows[] = [$name, count($ids), count($ids) ? $check['action'] : '-'];

            if ($ids && $this->option('details')) {
                $this->line("<comment>{$name}</comment>: ".implode(', ', $ids));
            }
        }

        $this->table(['Check', 'Rows', 'With --fix'], $rows);

        if (! $found) {
            $this->info('No cross-user rows found.');

            return self::SUCCESS;
        }

        if (! $this->option('fix')) {
            $this->warn("{$found} cross-user rows found. Run again with --fix to clean up (pairings are only listed).");

            return self::FAILURE;
        }

        DB::transaction(function () use ($checks) {
            foreach ($checks as $name => $check) {
                if (! isset($check['fix'])) {
                    continue;
                }

                $ids = $check['query']()->pluck('id')->all();

                if ($ids) {
                    $check['fix']($ids);
                    $this->line("Fixed {$name}: ".count($ids));
                }
            }
        });

        $this->info('Done. Review the pairings listed above by hand.');

        return self::SUCCESS;
    }

    /**
     * @return array<string, array{query: callable(): Builder, action: string, fix?: callable(array<int, int>): void}>
     */
    private function checks(): array
    {
        // A bird in another user's race: [table, how the row reaches its race]
        $raceLinks = [
            'Race entries' => ['race_entries', null],
            'Race results' => ['race_results', 'race_flight_id'],
            'Race winnings' => ['race_winnings', null],
        ];

        $checks = [];

        foreach ($raceLinks as $name => [$table, $flightFk]) {
            $query = function () use ($table, $flightFk) {
                $query = DB::table("{$table} as link")->select('link.id');

                if ($flightFk) {
                    $query->join('race_flights as flight', 'flight.id', '=', "link.{$flightFk}")
                        ->join('races as race', 'race.id', '=', 'flight.race_id');
                } else {
                    $query->join('races as race', 'race.id', '=', 'link.race_id');
                }

                return $query
                    ->join('pigeons as bird', 'bird.id', '=', 'link.pigeon_id')
                    ->whereColumn('bird.user_id', '!=', 'race.user_id');
            };

            $checks[$name] = [
                'query' => $query,
                'action' => 'delete',
                'fix' => fn (array $ids) => DB::table($table)->whereIn('id', $ids)->delete(),
            ];
        }

        $checks['Races run by another user\'s organizer'] = [
            'query' => fn () => DB::table('races as race')
                ->select('race.id')
                ->join('race_organizers as organizer', 'organizer.id', '=', 'race.race_organizer_id')
                ->whereColumn('organizer.user_id', '!=', 'race.user_id'),
            'action' => 'clear organizer',
            'fix' => fn (array $ids) => DB::table('races')->whereIn('id', $ids)->update(['race_organizer_id' => null]),
        ];

        $checks['Bloodline links'] = [
            'query' => fn () => DB::table('pigeon_bloodline as link')
                ->select('link.id')
                ->join('pigeons as bird', 'bird.id', '=', 'link.pigeon_id')
                ->join('bloodlines as line', 'line.id', '=', 'link.bloodline_id')
                ->whereColumn('bird.user_id', '!=', 'line.user_id'),
            'action' => 'delete',
            'fix' => fn (array $ids) => DB::table('pigeon_bloodline')->whereIn('id', $ids)->delete(),
        ];

        $checks['Sale listings for another user\'s bird'] = [
            'query' => fn () => DB::table('sales as sale')
                ->select('sale.id')
                ->join('pigeons as bird', 'bird.id', '=', 'sale.pigeon_id')
                ->whereColumn('bird.user_id', '!=', 'sale.user_id'),
            'action' => 'delete',
            'fix' => fn (array $ids) => DB::table('sales')->whereIn('id', $ids)->delete(),
        ];

        $checks['Foster clutches pointing at another user\'s pairing'] = [
            'query' => fn () => DB::table('clutches as clutch')
                ->select('clutch.id')
                ->join('pairings as pairing', 'pairing.id', '=', 'clutch.pairing_id')
                ->join('pairings as biological', 'biological.id', '=', 'clutch.biological_pairing_id')
                ->whereColumn('pairing.user_id', '!=', 'biological.user_id'),
            'action' => 'clear biological pairing',
            'fix' => fn (array $ids) => DB::table('clutches')->whereIn('id', $ids)->update(['biological_pairing_id' => null]),
        ];

        $checks['Pigeons in another user\'s clutch'] = [
            'query' => fn () => DB::table('pigeons as bird')
                ->select('bird.id')
                ->join('clutches as clutch', 'clutch.id', '=', 'bird.clutch_id')
                ->join('pairings as pairing', 'pairing.id', '=', 'clutch.pairing_id')
                ->whereColumn('bird.user_id', '!=', 'pairing.user_id'),
            'action' => 'clear clutch',
            'fix' => fn (array $ids) => DB::table('pigeons')->whereIn('id', $ids)->update(['clutch_id' => null]),
        ];

        $checks['Pairings made from another user\'s birds'] = [
            'query' => fn () => DB::table('pairings as pairing')
                ->select('pairing.id')
                ->leftJoin('pigeons as sire', 'sire.id', '=', 'pairing.sire_id')
                ->leftJoin('pigeons as dam', 'dam.id', '=', 'pairing.dam_id')
                ->where(fn ($query) => $query
                    ->whereColumn('sire.user_id', '!=', 'pairing.user_id')
                    ->orWhereColumn('dam.user_id', '!=', 'pairing.user_id')),
            'action' => 'list only: review by hand',
        ];

        return $checks;
    }
}
