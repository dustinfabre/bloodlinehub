<?php

namespace Tests\Feature;

use App\Enums\MeritType;
use App\Enums\RaceKind;
use App\Models\Pigeon;
use App\Models\PigeonMerit;
use App\Models\Race;
use App\Models\RaceEntry;
use App\Models\RaceFlight;
use App\Models\User;
use App\Services\Merits\MeritSuggester;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MeritSuggestionTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->user = User::factory()->create();
    }

    private function bird(string $ring, array $attributes = [], ?User $owner = null): Pigeon
    {
        return Pigeon::create([
            'user_id' => ($owner ?? $this->user)->id,
            'status' => 'racing',
            'ring_number' => $ring,
            ...$attributes,
        ]);
    }

    private function race(string $status = 'completed', string $name = 'Derby 2025', RaceKind $kind = RaceKind::OneLoft, ?User $owner = null): Race
    {
        return Race::create([
            'user_id' => ($owner ?? $this->user)->id,
            'kind' => $kind,
            'name' => $name,
            'year' => 2025,
            'status' => $status,
        ]);
    }

    private function flight(Race $race, string $name, array $attributes = []): RaceFlight
    {
        return $race->flights()->create([
            'name' => $name,
            'type' => 'regular',
            'distance_unit' => 'km',
            'sequence' => $race->flights()->count() + 1,
            ...$attributes,
        ]);
    }

    /**
     * Record a result: an int position, 'home' (home in race time, no position), 'not_home', or null (basketed,
     * no result yet).
     */
    private function record(RaceFlight $flight, Pigeon $pigeon, int|string|null $outcome): void
    {
        RaceEntry::firstOrCreate(['race_id' => $flight->race_id, 'pigeon_id' => $pigeon->id], ['status' => 'flying']);

        $flight->results()->create([
            'pigeon_id' => $pigeon->id,
            'outcome' => match (true) {
                $outcome === null => null,
                $outcome === 'not_home' => 'not_home',
                default => 'home',
            },
            'position' => is_int($outcome) ? $outcome : null,
            'arrival_time' => is_int($outcome) || $outcome === 'home' ? '10:15:00' : null,
        ]);
    }

    /**
     * @return list<string> merit types suggested for the bird
     */
    private function suggested(Pigeon $pigeon): array
    {
        return array_map(
            fn ($suggestion) => $suggestion['merit']['type'],
            app(MeritSuggester::class)->forPigeons($this->user->id, [$pigeon->id])[$pigeon->id] ?? [],
        );
    }

    private function suggestion(Pigeon $pigeon, MeritType $type): ?array
    {
        return collect(app(MeritSuggester::class)->forPigeons($this->user->id, [$pigeon->id])[$pigeon->id] ?? [])
            ->first(fn ($suggestion) => $suggestion['merit']['type'] === $type->value);
    }

    public function test_superset_and_finisher_from_a_completed_race(): void
    {
        $race = $this->race();
        $laps = [$this->flight($race, 'Lap 1'), $this->flight($race, 'Lap 2'), $this->flight($race, 'Lap 3')];
        $training = $this->flight($race, 'Toss', ['type' => 'training']);

        $allLaps = $this->bird('PHA-1');
        $someLaps = $this->bird('PHA-2');
        $noLaps = $this->bird('PHA-3');

        foreach ($laps as $lap) {
            $this->record($lap, $allLaps, 'home');
            $this->record($lap, $noLaps, 'not_home');
        }
        $this->record($laps[0], $someLaps, 'home');
        $this->record($laps[1], $someLaps, 'not_home');
        $this->record($laps[2], $someLaps, 'home');
        // A training toss is not a lap
        $this->record($training, $someLaps, 'not_home');

        $superset = $this->suggestion($allLaps, MeritType::Superset);
        $this->assertNotNull($superset);
        $this->assertSame('olr', $superset['merit']['level']);
        $this->assertSame(2025, $superset['merit']['year']);
        $this->assertSame('Clocked in all 3 laps', $superset['reason']);
        $this->assertSame("race:{$race->id}", $superset['source']);
        $this->assertSame("SS OLR '25", $superset['merit']['short']);

        $this->assertSame([MeritType::Finisher->value], $this->suggested($someLaps));
        $this->assertSame('Clocked in 2 of 3 laps', $this->suggestion($someLaps, MeritType::Finisher)['reason']);
        $this->assertSame([], $this->suggested($noLaps));
    }

    public function test_series_merits_wait_for_the_race_to_be_completed(): void
    {
        $race = $this->race('active');
        $bird = $this->bird('PHA-1');
        $this->record($this->flight($race, 'Lap 1'), $bird, 'home');
        $this->record($this->flight($race, 'Lap 2'), $bird, 'home');

        $this->assertSame([], $this->suggested($bird));

        $race->update(['status' => 'completed']);
        $this->assertSame([MeritType::Superset->value], $this->suggested($bird));
    }

    public function test_late_birds_and_basketed_birds_are_not_clocked(): void
    {
        $race = $this->race();
        $bird = $this->bird('PHA-1');
        $other = $this->bird('PHA-2');
        $lap1 = $this->flight($race, 'Lap 1');
        $lap2 = $this->flight($race, 'Lap 2');
        $lap3 = $this->flight($race, 'Lap 3');

        $this->record($lap1, $bird, 'home');
        // Basketed, no result yet
        $this->record($lap2, $bird, null);
        $this->record($lap2, $other, 'home');
        $lap3->results()->create(['pigeon_id' => $bird->id, 'outcome' => 'late', 'arrived_on' => '2025-06-02']);

        $this->assertSame('Clocked in 1 of 3 laps', $this->suggestion($bird, MeritType::Finisher)['reason']);
    }

    public function test_a_flight_with_only_basketed_birds_is_not_a_lap_yet(): void
    {
        $race = $this->race();
        $bird = $this->bird('PHA-1');
        $this->record($this->flight($race, 'Lap 1'), $bird, 'home');
        $this->record($this->flight($race, 'Lap 2'), $bird, 'home');
        $this->record($this->flight($race, 'Lap 3'), $bird, null);

        $this->assertSame('Clocked in all 2 laps', $this->suggestion($bird, MeritType::Superset)['reason']);
    }

    public function test_race_merits_from_positions(): void
    {
        $race = $this->race('active');
        $lap = $this->flight($race, 'Lap 1', ['birds_released' => 1200]);
        $hotSpot = $this->flight($race, 'Hot Spot', ['type' => 'hot_spot', 'birds_released' => 800]);
        $final = $this->flight($race, 'Final', ['type' => 'final', 'release_point' => 'Aparri', 'birds_released' => 600]);
        $lap2 = $this->flight($race, 'Lap 2', ['birds_released' => 100]);
        $lap3 = $this->flight($race, 'Lap 3', ['birds_released' => 100]);

        $bird = $this->bird('PHA-1');
        $this->record($lap, $bird, 1);
        $this->record($hotSpot, $bird, 7);
        $this->record($final, $bird, 3);
        $this->record($lap2, $bird, 15);   // top 20% of 100
        $this->record($lap3, $bird, 25);   // outside the prizes

        $this->assertEqualsCanonicalizing([
            MeritType::RaceWinner->value,
            MeritType::HotSpotWinner->value,
            MeritType::FinalRaceWinner->value,
            MeritType::PrizeWinner->value,
        ], $this->suggested($bird));

        $finalMerit = $this->suggestion($bird, MeritType::FinalRaceWinner);
        $this->assertSame('3rd of 600 in the final, Aparri', $finalMerit['reason']);
        $this->assertSame('3rd of 600 in the final · Aparri · Derby 2025', $finalMerit['merit']['detail']);
        $this->assertSame("flight:{$final->id}", $finalMerit['source']);
        $this->assertSame('7th of 800 in the hot spot, Hot Spot', $this->suggestion($bird, MeritType::HotSpotWinner)['reason']);
        $this->assertSame('Top 20% in Lap 2 (15th of 100)', $this->suggestion($bird, MeritType::PrizeWinner)['reason']);
        $this->assertSame("race:{$race->id}", $this->suggestion($bird, MeritType::PrizeWinner)['source']);
        $this->assertSame('1st of 1,200, Lap 1', $this->suggestion($bird, MeritType::RaceWinner)['reason']);
    }

    public function test_the_race_field_size_is_used_when_the_flight_has_none(): void
    {
        $race = $this->race('active');
        $race->update(['field_size' => 50]);
        $bird = $this->bird('PHA-1');
        $this->record($this->flight($race, 'Lap 1'), $bird, 10);

        $this->assertSame('Top 20% in Lap 1 (10th of 50)', $this->suggestion($bird, MeritType::PrizeWinner)['reason']);
    }

    public function test_out_of_the_top_ten_earns_no_final_or_hot_spot_merit(): void
    {
        $race = $this->race('active');
        $bird = $this->bird('PHA-1');
        $this->record($this->flight($race, 'Final', ['type' => 'final']), $bird, 11);
        $this->record($this->flight($race, 'Lap 1'), $bird, 2);

        $this->assertSame([], $this->suggested($bird));
    }

    public function test_overall_winner_from_the_overall_position(): void
    {
        $race = $this->race('active');
        $winner = $this->bird('PHA-1');
        $placed = $this->bird('PHA-2');
        RaceEntry::create(['race_id' => $race->id, 'pigeon_id' => $winner->id, 'status' => 'flying', 'overall_position' => 4]);
        RaceEntry::create(['race_id' => $race->id, 'pigeon_id' => $placed->id, 'status' => 'flying', 'overall_position' => 11]);

        $overall = $this->suggestion($winner, MeritType::OverallWinner);
        $this->assertSame('4th in the overall standings', $overall['reason']);
        $this->assertSame('4th overall · Derby 2025', $overall['merit']['detail']);
        $this->assertSame([], $this->suggested($placed));
    }

    public function test_the_merit_level_follows_the_race_kind(): void
    {
        $club = $this->race(name: 'Young Bird 2025', kind: RaceKind::Club);
        $derby = $this->race(name: 'Christmas Derby', kind: RaceKind::Derby);
        $clubBird = $this->bird('PHA-1');
        $derbyBird = $this->bird('PHA-2');

        foreach (['Race 1', 'Race 2'] as $name) {
            $this->record($this->flight($club, $name), $clubBird, 'home');
            $this->record($this->flight($derby, $name), $derbyBird, 'home');
        }

        $this->assertSame('club', $this->suggestion($clubBird, MeritType::Superset)['merit']['level']);
        $this->assertSame('derby', $this->suggestion($derbyBird, MeritType::Superset)['merit']['level']);
    }

    public function test_training_logs_suggest_nothing(): void
    {
        $log = $this->race('completed', 'Home trainings', RaceKind::Training);
        $bird = $this->bird('PHA-1');
        $this->record($this->flight($log, 'Toss 1', ['type' => 'training']), $bird, 'home');
        $this->record($this->flight($log, 'Toss 2', ['type' => 'training']), $bird, 'home');

        $this->assertSame([], $this->suggested($bird));
    }

    public function test_cancelled_races_suggest_nothing(): void
    {
        $race = $this->race('cancelled');
        $bird = $this->bird('PHA-1');
        $this->record($this->flight($race, 'Lap 1'), $bird, 1);

        $this->assertSame([], $this->suggested($bird));
    }

    public function test_breeder_of_winners_from_offspring_merits(): void
    {
        $sire = $this->bird('SIRE', ['gender' => 'male']);
        $dam = $this->bird('DAM', ['gender' => 'female']);
        $son = $this->bird('SON', ['sire_id' => $sire->id, 'dam_id' => $dam->id]);
        $grandson = $this->bird('GRANDSON', ['sire_id' => $son->id]);

        $son->merits()->create(['type' => MeritType::RaceWinner]);
        $this->assertSame([], $this->suggested($sire));

        $grandson->merits()->create(['type' => MeritType::OverallWinner]);
        // Superset is a good result, but not a winning one
        $this->bird('DAUGHTER', ['sire_id' => $sire->id])->merits()->create(['type' => MeritType::Superset]);

        $breeder = $this->suggestion($sire, MeritType::BreederOfWinners);
        $this->assertSame('Parent of 1 winner, grandparent of 1 winner', $breeder['reason']);
        $this->assertNull($breeder['merit']['level']);
        // The dam is the winner's mother and the grandson's grandmother too
        $this->assertSame([MeritType::BreederOfWinners->value], $this->suggested($dam));
        // Once a bird holds the merit it isn't suggested again
        $sire->merits()->create(['type' => MeritType::BreederOfWinners, 'year' => 2020]);
        $this->assertSame([], $this->suggested($sire));
    }

    public function test_accepting_a_suggestion_adds_the_merit_once(): void
    {
        $race = $this->race();
        $bird = $this->bird('PHA-1');
        $this->record($this->flight($race, 'Lap 1'), $bird, 'home');
        $this->record($this->flight($race, 'Lap 2'), $bird, 'home');
        $key = $this->suggestion($bird, MeritType::Superset)['key'];

        $this->actingAs($this->user)
            ->post(route('merit-suggestions.accept'), ['keys' => [$key]])
            ->assertRedirect()
            ->assertSessionHas('success', 'Merit added.');

        $merit = $bird->merits()->sole();
        $this->assertSame(MeritType::Superset, $merit->type);
        $this->assertSame("race:{$race->id}", $merit->source);
        $this->assertSame('Clocked 2/2 laps · Derby 2025', $merit->detail);
        $this->assertSame([], $this->suggested($bird));

        // Accepting again does nothing
        $this->actingAs($this->user)->post(route('merit-suggestions.accept'), ['keys' => [$key]]);
        $this->assertSame(1, $bird->merits()->count());
    }

    public function test_dismissed_suggestions_stay_hidden(): void
    {
        $race = $this->race();
        $bird = $this->bird('PHA-1');
        $this->record($this->flight($race, 'Lap 1'), $bird, 'home');
        $this->record($this->flight($race, 'Lap 2'), $bird, 'not_home');
        $key = $this->suggestion($bird, MeritType::Finisher)['key'];

        $this->actingAs($this->user)
            ->post(route('merit-suggestions.dismiss'), ['keys' => [$key]])
            ->assertRedirect();

        $this->assertDatabaseHas('merit_suggestion_dismissals', ['pigeon_id' => $bird->id, 'suggestion' => "finisher:race:{$race->id}"]);
        $this->assertSame([], $this->suggested($bird));
        $this->assertSame(0, $bird->merits()->count());
    }

    public function test_a_merit_entered_by_hand_hides_the_matching_suggestion(): void
    {
        $race = $this->race();
        $bird = $this->bird('PHA-1');
        $this->record($this->flight($race, 'Lap 1'), $bird, 'home');
        $this->record($this->flight($race, 'Lap 2'), $bird, 'home');

        $bird->merits()->create(['type' => MeritType::Superset, 'level' => 'olr', 'year' => 2024]);
        $this->assertSame([MeritType::Superset->value], $this->suggested($bird));

        $bird->merits()->create(['type' => MeritType::Superset, 'level' => 'olr', 'year' => 2025]);
        $this->assertSame([], $this->suggested($bird));
    }

    public function test_merits_copied_from_the_old_race_tables_keep_hiding_their_suggestion(): void
    {
        $race = $this->race();
        $bird = $this->bird('PHA-1');
        $this->record($this->flight($race, 'Lap 1'), $bird, 'home');
        $this->record($this->flight($race, 'Lap 2'), $bird, 'home');

        // The data copy rewrote "olr_season:N" sources to the new race
        $bird->merits()->create(['type' => MeritType::Superset, 'level' => 'olr', 'year' => 2025, 'source' => "race:{$race->id}"]);
        $this->assertSame([], $this->suggested($bird));
    }

    public function test_another_users_bird_in_a_race_suggests_nothing(): void
    {
        $other = User::factory()->create();
        $race = $this->race();
        $theirs = $this->bird('THEIRS', [], $other);
        $this->record($this->flight($race, 'Lap 1'), $theirs, 1);

        $this->assertSame([], app(MeritSuggester::class)->forPigeons($other->id, [$theirs->id]));
    }

    public function test_cannot_accept_suggestions_for_another_users_bird(): void
    {
        $other = User::factory()->create();
        $race = $this->race(owner: $other);
        $bird = $this->bird('THEIRS', [], $other);
        foreach (['Lap 1', 'Lap 2'] as $name) {
            $this->record($this->flight($race, $name), $bird, 'home');
        }

        $this->actingAs($this->user)
            ->post(route('merit-suggestions.accept'), ['keys' => ["{$bird->id}:superset:race:{$race->id}"]]);

        $this->assertSame(0, PigeonMerit::count());
    }

    public function test_suggestion_keys_are_validated(): void
    {
        $this->actingAs($this->user)
            ->post(route('merit-suggestions.accept'), ['keys' => ['drop table']])
            ->assertSessionHasErrors('keys.0');
    }

    public function test_pigeon_page_shows_suggestions(): void
    {
        $race = $this->race();
        $bird = $this->bird('PHA-1');
        $this->record($this->flight($race, 'Lap 1'), $bird, 1);

        $this->actingAs($this->user)
            ->get(route('pigeons.show', $bird))
            ->assertInertia(fn (Assert $page) => $page
                ->has('meritSuggestions', 1)
                ->where('meritSuggestions.0.merit.type', 'race_winner')
                ->where('parentPair', null));
    }

    public function test_race_page_shows_standings(): void
    {
        $race = $this->race();
        $lap1 = $this->flight($race, 'Lap 1');
        $lap2 = $this->flight($race, 'Lap 2');
        $bird = $this->bird('PHA-1');
        $this->record($lap1, $bird, 3);
        $this->record($lap2, $bird, 'home');
        RaceEntry::where('pigeon_id', $bird->id)->update(['overall_position' => 2]);

        $this->actingAs($this->user)
            ->get(route('races.show', $race))
            ->assertInertia(fn (Assert $page) => $page
                ->component('races/Show')
                ->where("standings.{$bird->id}.laps", 2)
                ->where("standings.{$bird->id}.clocked", 2)
                ->where("standings.{$bird->id}.best", 3)
                ->where("standings.{$bird->id}.overall_position", 2)
                ->has("standings.{$bird->id}.suggestions", 2));
    }

    public function test_overall_position_is_saved_without_clearing_notes(): void
    {
        $race = $this->race('active');
        $bird = $this->bird('PHA-1');
        RaceEntry::create(['race_id' => $race->id, 'pigeon_id' => $bird->id, 'status' => 'flying', 'notes' => 'Strong on long laps']);

        $this->actingAs($this->user)
            ->patch(route('races.entries.update', [$race, $bird]), ['overall_position' => 7])
            ->assertRedirect();

        $this->actingAs($this->user)
            ->patch(route('races.entries.update', [$race, $bird]), ['status' => 'withdrawn']);

        $entry = RaceEntry::sole();
        $this->assertSame(7, $entry->overall_position);
        $this->assertSame('Strong on long laps', $entry->notes);
        $this->assertSame('withdrawn', $entry->status->value);
    }

    public function test_flights_store_type_and_birds_released(): void
    {
        $race = $this->race('active');

        $this->actingAs($this->user)
            ->post(route('races.flights.store', $race), [
                'name' => 'Final',
                'type' => 'final',
                'distance_unit' => 'km',
                'birds_released' => 950,
            ])
            ->assertRedirect();

        $flight = $race->flights()->sole();
        $this->assertSame('final', $flight->type->value);
        $this->assertSame(950, $flight->birds_released);

        $this->actingAs($this->user)
            ->patch(route('races.flights.update', [$race, $flight]), [
                'name' => 'Final',
                'type' => 'sprint',
            ])
            ->assertSessionHasErrors('type');
    }
}
