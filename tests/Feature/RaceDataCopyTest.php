<?php

namespace Tests\Feature;

use App\Models\Pigeon;
use App\Models\Race;
use App\Models\RaceEntry;
use App\Models\RaceFlight;
use App\Models\RaceOrganizer;
use App\Models\RaceResult;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Migration 2026_12_08_000002: OLR races, clubs and their seasons copied into the race tables.
 */
class RaceDataCopyTest extends TestCase
{
    use RefreshDatabase;

    private function copy(): void
    {
        (require base_path('database/migrations/2026_12_08_000002_copy_olr_and_club_races_into_races.php'))->up();
    }

    private function pigeon(User $owner, string $ring, string $status = 'racing'): Pigeon
    {
        return Pigeon::create(['user_id' => $owner->id, 'status' => $status, 'ring_number' => $ring]);
    }

    private function insert(string $table, array $row): int
    {
        return DB::table($table)->insertGetId([...$row, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function resultOf(int $flightId, Pigeon $pigeon): ?RaceResult
    {
        return RaceResult::where('race_flight_id', $flightId)->where('pigeon_id', $pigeon->id)->first();
    }

    public function test_olr_seasons_become_one_loft_races(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $ace = $this->pigeon($user, 'ACE');
        $dead = $this->pigeon($user, 'DEAD', 'deceased');
        DB::table('pigeon_status_changes')->insert(['pigeon_id' => $dead->id, 'from_status' => 'racing', 'to_status' => 'deceased', 'changed_at' => '2025-04-02 10:00:00']);
        $theirs = $this->pigeon($other, 'THEIRS');

        $olr = $this->insert('olr_races', ['user_id' => $user->id, 'name' => 'Rockdove', 'organizer' => 'Mr Cruz', 'description' => 'Big race', 'website' => 'https://rockdove.ph']);
        $loft = $this->insert('locations', ['user_id' => $user->id, 'name' => 'Rockdove', 'type' => 'olr', 'olr_race_id' => $olr]);
        $season = $this->insert('olr_seasons', ['olr_race_id' => $olr, 'name' => 'Summer 2025', 'year' => 2025, 'start_date' => '2025-03-01', 'status' => 'completed']);
        $this->insert('olr_season_entries', ['olr_season_id' => $season, 'pigeon_id' => $ace->id, 'overall_position' => 3, 'notes' => 'Strong']);
        $this->insert('olr_season_entries', ['olr_season_id' => $season, 'pigeon_id' => $dead->id]);
        // Another user's bird planted in this season: not copied
        $this->insert('olr_season_entries', ['olr_season_id' => $season, 'pigeon_id' => $theirs->id]);

        // Out of date order on purpose: flights are numbered by date
        $final = $this->insert('olr_season_races', ['olr_season_id' => $season, 'name' => 'Final', 'race_type' => 'final', 'race_date' => '2025-05-01', 'distance_unit' => 'km']);
        $hotspot = $this->insert('olr_season_races', ['olr_season_id' => $season, 'name' => 'Hotspot 1', 'race_type' => 'hot_spot', 'race_date' => '2025-04-01', 'birds_released' => 1000, 'distance' => 300, 'distance_unit' => 'km', 'release_time' => '06:00:00', 'weather_conditions' => 'Clear']);
        $this->insert('olr_race_results', ['olr_season_race_id' => $hotspot, 'pigeon_id' => $ace->id, 'position' => 12, 'arrival_time' => '10:00:00', 'speed' => 1250, 'did_not_arrive' => false]);
        $this->insert('olr_race_results', ['olr_season_race_id' => $hotspot, 'pigeon_id' => $dead->id, 'did_not_arrive' => true]);
        $this->insert('olr_race_results', ['olr_season_race_id' => $hotspot, 'pigeon_id' => $theirs->id, 'position' => 1, 'did_not_arrive' => false]);
        $this->insert('olr_race_results', ['olr_season_race_id' => $final, 'pigeon_id' => $ace->id, 'position' => 5, 'did_not_arrive' => false]);
        // Added before the final was flown: basketed, no result
        $this->insert('olr_race_results', ['olr_season_race_id' => $final, 'pigeon_id' => $dead->id, 'did_not_arrive' => false]);

        // Merits and dismissals from the old suggestions
        $ace->merits()->create(['type' => 'superset', 'level' => 'olr', 'year' => 2025, 'source' => "olr_season:{$season}"]);
        $ace->merits()->create(['type' => 'hot_spot_winner', 'level' => 'olr', 'year' => 2025, 'source' => "olr_race:{$hotspot}"]);
        $ace->merits()->create(['type' => 'race_winner', 'level' => 'club', 'year' => 2020, 'source' => 'club_race:999']);
        DB::table('merit_suggestion_dismissals')->insert(['pigeon_id' => $ace->id, 'suggestion' => "finisher:olr_season:{$season}", 'created_at' => now(), 'updated_at' => now()]);

        $this->copy();

        $organizer = RaceOrganizer::sole();
        $this->assertSame('one_loft', $organizer->kind->value);
        $this->assertSame("Organizer: Mr Cruz\n\nBig race", $organizer->description);
        $this->assertSame('https://rockdove.ph', $organizer->website);
        $this->assertSame($organizer->id, DB::table('locations')->where('id', $loft)->value('race_organizer_id'));

        $race = Race::sole();
        $this->assertSame('one_loft', $race->kind->value);
        $this->assertSame("olr_season:{$season}", $race->legacy_key);
        $this->assertSame($organizer->id, $race->race_organizer_id);
        $this->assertSame('completed', $race->status);
        $this->assertSame('2025-03-01', $race->starts_on->toDateString());

        $this->assertEqualsCanonicalizing([$ace->id, $dead->id], $race->entries()->pluck('pigeon_id')->all());
        $aceEntry = RaceEntry::where('pigeon_id', $ace->id)->sole();
        $this->assertSame(3, $aceEntry->overall_position);
        $this->assertSame('Strong', $aceEntry->notes);
        // Clocked in the last flight of a completed race
        $this->assertSame('finished', $aceEntry->status->value);
        $deadEntry = RaceEntry::where('pigeon_id', $dead->id)->sole();
        $this->assertSame('dead', $deadEntry->status->value);
        $this->assertSame('2025-04-02', $deadEntry->status_on->toDateString());

        $flights = $race->flights()->get();
        $this->assertSame(['Hotspot 1', 'Final'], $flights->pluck('name')->all());
        $this->assertSame(['hot_spot', 'final'], $flights->map(fn (RaceFlight $flight) => $flight->type->value)->all());
        $this->assertSame(1000, $flights[0]->birds_released);
        $this->assertSame('Clear', $flights[0]->weather);

        $this->assertSame('home', $this->resultOf($flights[0]->id, $ace)->outcome->value);
        $this->assertSame(12, $this->resultOf($flights[0]->id, $ace)->position);
        $this->assertSame(1250.0, (float) $this->resultOf($flights[0]->id, $ace)->speed);
        $this->assertSame('not_home', $this->resultOf($flights[0]->id, $dead)->outcome->value);
        $this->assertNull($this->resultOf($flights[0]->id, $theirs));
        $this->assertSame(5, $this->resultOf($flights[1]->id, $ace)->position);
        $this->assertNull($this->resultOf($flights[1]->id, $dead)->outcome);

        $this->assertEqualsCanonicalizing(
            ["race:{$race->id}", "flight:{$flights[0]->id}", 'club_race:999'],
            $ace->merits()->pluck('source')->all(),
        );
        $this->assertSame("finisher:race:{$race->id}", DB::table('merit_suggestion_dismissals')->value('suggestion'));

        // The old address opens the copied race
        $this->actingAs($user)->get("/olr-races/{$olr}/seasons/{$season}/races/{$hotspot}")->assertRedirect(route('races.show', $race));
    }

    public function test_club_seasons_become_club_races_or_derbies_with_their_events_basketed(): void
    {
        $user = User::factory()->create();
        $first = $this->pigeon($user, 'FIRST');
        $second = $this->pigeon($user, 'SECOND');
        $missing = $this->pigeon($user, 'MISSING', 'missing');

        $club = $this->insert('clubs', ['user_id' => $user->id, 'name' => 'Manila RPC']);
        $derbySeason = $this->insert('club_seasons', ['club_id' => $club, 'name' => 'Christmas Derby 2025', 'year' => 2025, 'status' => 'active', 'start_date' => '2025-11-01']);
        $season = $this->insert('club_seasons', ['club_id' => $club, 'name' => 'YB 2025', 'year' => 2025, 'status' => 'active', 'start_date' => '2025-06-01']);
        foreach ([$first, $second, $missing] as $bird) {
            $this->insert('club_season_entries', ['club_season_id' => $season, 'pigeon_id' => $bird->id]);
        }
        $this->insert('club_season_entries', ['club_season_id' => $derbySeason, 'pigeon_id' => $missing->id]);

        $race1 = $this->insert('club_season_races', ['club_season_id' => $season, 'name' => 'Race 1', 'race_date' => '2025-06-01', 'distance_unit' => 'km']);
        $this->insert('club_race_results', ['club_season_race_id' => $race1, 'pigeon_id' => $second->id, 'arrival_time' => '08:10:00', 'did_not_arrive' => false]);
        $this->insert('club_race_results', ['club_season_race_id' => $race1, 'pigeon_id' => $first->id, 'arrival_time' => '08:05:00', 'did_not_arrive' => false]);
        $event = $this->insert('club_season_events', ['club_season_id' => $season, 'name' => 'Basketing 2', 'event_date' => '2025-06-07']);
        $this->insert('club_season_event_entries', ['club_season_event_id' => $event, 'pigeon_id' => $first->id, 'notes' => 'Light']);
        $this->insert('club_season_event_entries', ['club_season_event_id' => $event, 'pigeon_id' => $second->id]);

        $this->copy();

        $organizer = RaceOrganizer::sole();
        $this->assertSame('club', $organizer->kind->value);
        $this->assertNull($organizer->loft);

        $derby = Race::where('legacy_key', "club_season:{$derbySeason}")->sole();
        $this->assertSame('derby', $derby->kind->value);
        $yb = Race::where('legacy_key', "club_season:{$season}")->sole();
        $this->assertSame('club', $yb->kind->value);

        $flights = $yb->flights()->get();
        $this->assertSame(['Race 1', 'Basketing 2'], $flights->pluck('name')->all());
        $this->assertSame([1, 2], $flights->pluck('sequence')->all());
        // Numbered in the order they came home
        $this->assertSame(1, $this->resultOf($flights[0]->id, $first)->home_order);
        $this->assertSame(2, $this->resultOf($flights[0]->id, $second)->home_order);
        // The event's birds are basketed for it
        $this->assertNull($this->resultOf($flights[1]->id, $first)->outcome);
        $this->assertSame('Light', $this->resultOf($flights[1]->id, $first)->notes);
        $this->assertNotNull($this->resultOf($flights[1]->id, $second));

        // Missing in its latest race only (the derby starts later)
        $this->assertSame('missing', RaceEntry::where('race_id', $derby->id)->sole()->status->value);
        $this->assertSame('flying', RaceEntry::where('race_id', $yb->id)->where('pigeon_id', $missing->id)->sole()->status->value);
    }
}
