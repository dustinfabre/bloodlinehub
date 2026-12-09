<?php

namespace Tests\Feature;

use App\Enums\RaceKind;
use App\Models\Location;
use App\Models\Pigeon;
use App\Models\Race;
use App\Models\RaceEntry;
use App\Models\RaceOrganizer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * The Races section: the hub, setting up a race of each kind, editing and deleting it, the training log, clubs and
 * organizers, and the old OLR Races and Clubs addresses.
 */
class RaceTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->user = User::factory()->create();
    }

    private function pigeon(string $ring, array $attributes = [], ?User $owner = null): Pigeon
    {
        return Pigeon::create(['user_id' => ($owner ?? $this->user)->id, 'status' => 'racing', 'ring_number' => $ring, ...$attributes]);
    }

    private function race(RaceKind $kind = RaceKind::Club, array $attributes = [], ?User $owner = null): Race
    {
        return Race::create([
            'user_id' => ($owner ?? $this->user)->id,
            'kind' => $kind,
            'name' => 'Young Bird Season',
            'year' => 2026,
            'status' => 'active',
            ...$attributes,
        ]);
    }

    public function test_the_hub_lists_only_my_races(): void
    {
        $mine = $this->race(RaceKind::Derby, ['name' => 'Christmas Derby']);
        $this->race(RaceKind::Club, ['name' => 'Their season'], User::factory()->create());

        $this->actingAs($this->user)
            ->get(route('races.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('races/Index')
                ->has('races', 1)
                ->where('races.0.id', $mine->id)
                ->where('races.0.kind', 'derby')
                ->where('needsYou', [])
                ->where('kind', 'all'));
    }

    public function test_the_hub_opens_on_the_kind_asked_for(): void
    {
        $this->actingAs($this->user)
            ->get(route('races.index', ['kind' => 'one_loft']))
            ->assertInertia(fn (Assert $page) => $page->where('kind', 'one_loft'));

        $this->actingAs($this->user)
            ->get(route('races.index', ['kind' => 'nonsense']))
            ->assertInertia(fn (Assert $page) => $page->where('kind', 'all'));
    }

    public function test_creating_a_one_loft_race_sets_up_its_flights_and_moves_the_birds_to_the_organizers_loft(): void
    {
        $home = Location::create(['user_id' => $this->user->id, 'name' => 'Home loft', 'type' => 'manual']);
        $atHome = $this->pigeon('PHA-1', ['location_id' => $home->id]);
        $nowhere = $this->pigeon('PHA-2');
        $otherOlr = Location::create(['user_id' => $this->user->id, 'name' => 'Another OLR', 'type' => 'olr']);
        $atAnotherOlr = $this->pigeon('PHA-3', ['location_id' => $otherOlr->id]);

        $this->actingAs($this->user)
            ->post(route('races.store'), [
                'kind' => 'one_loft',
                'name' => 'Summer One-Loft 2026',
                'organizer_name' => 'Rockdove',
                'starts_on' => '2026-03-01',
                'hotspots' => 2,
                'final' => true,
                'field_size' => 1840,
                'entry_fee' => 1500,
                'pigeon_ids' => [$atHome->id, $nowhere->id, $atAnotherOlr->id],
                'suggest_missing' => true,
            ])
            ->assertRedirect();

        $race = Race::sole();
        $this->assertSame(RaceKind::OneLoft, $race->kind);
        $this->assertSame(2026, $race->year);
        $this->assertSame(1840, $race->field_size);
        $this->assertSame(['Hotspot 1', 'Hotspot 2', 'Final'], $race->flights()->orderBy('sequence')->pluck('name')->all());
        $this->assertSame(['hot_spot', 'hot_spot', 'final'], $race->flights()->orderBy('sequence')->get()->map(fn ($flight) => $flight->type->value)->all());
        $this->assertSame(3, $race->entries()->count());

        $organizer = $race->organizer;
        $this->assertSame('one_loft', $organizer->kind->value);
        $loft = $organizer->loft;
        $this->assertSame('Rockdove', $loft->name);
        $this->assertSame('olr', $loft->type);
        $this->assertSame($loft->id, $atHome->fresh()->location_id);
        $this->assertSame($loft->id, $nowhere->fresh()->location_id);
        // Already at a one-loft race's loft: it stays there
        $this->assertSame($otherOlr->id, $atAnotherOlr->fresh()->location_id);
    }

    public function test_creating_a_derby_adds_one_flight_per_lap(): void
    {
        $this->actingAs($this->user)
            ->post(route('races.store'), [
                'kind' => 'derby',
                'name' => 'Christmas Derby',
                'organizer_name' => 'Manila RPC',
                'laps' => [['release_point' => 'Tarlac', 'distance' => 120], ['release_point' => null, 'distance' => null], ['release_point' => 'Aparri', 'distance' => 450]],
                'distance_unit' => 'km',
                // Only one-loft races get hotspots and a final
                'hotspots' => 3,
                'final' => true,
            ])
            ->assertRedirect();

        $race = Race::sole();
        $flights = $race->flights()->orderBy('sequence')->get();
        $this->assertSame(['Lap 1', 'Lap 2', 'Lap 3'], $flights->pluck('name')->all());
        $this->assertSame(['Tarlac', null, 'Aparri'], $flights->pluck('release_point')->all());
        $this->assertSame(120.0, (float) $flights[0]->distance);
        $this->assertSame('club', $race->organizer->kind->value);
        $this->assertNull($race->organizer->loft);
    }

    public function test_a_club_season_starts_with_no_flights(): void
    {
        $club = RaceOrganizer::create(['user_id' => $this->user->id, 'kind' => 'club', 'name' => 'Manila RPC']);
        $bird = $this->pigeon('PHA-1');

        $this->actingAs($this->user)
            ->post(route('races.store'), ['kind' => 'club', 'name' => 'YB 2026', 'race_organizer_id' => $club->id, 'pigeon_ids' => [$bird->id]])
            ->assertRedirect(route('races.show', Race::sole()));

        $race = Race::sole();
        $this->assertSame(0, $race->flights()->count());
        $this->assertSame($club->id, $race->race_organizer_id);
        $this->assertNull($bird->fresh()->location_id);
    }

    public function test_a_race_keeps_its_links(): void
    {
        $results = 'https://oneloftrace.live/lofts/336?season=2990&tab=flights';

        $this->actingAs($this->user)
            ->post(route('races.store'), [
                'kind' => 'one_loft',
                'name' => 'Summer One-Loft 2026',
                'links' => [
                    // A bare address gets https://
                    ['label' => ' Facebook group ', 'url' => 'facebook.com/groups/rockdove'],
                    ['label' => '', 'url' => $results],
                    // A row left empty is dropped
                    ['label' => '', 'url' => ''],
                ],
            ])
            ->assertSessionHasNoErrors();

        $race = Race::sole();
        $this->assertSame([
            ['label' => 'Facebook group', 'url' => 'https://facebook.com/groups/rockdove'],
            ['label' => null, 'url' => $results],
        ], $race->links);

        $this->actingAs($this->user)
            ->get(route('races.show', $race))
            ->assertInertia(fn (Assert $page) => $page
                ->where('race.links.0.label', 'Facebook group')
                ->where('race.links.1.url', $results));

        // Editing replaces them; none left clears them
        $this->actingAs($this->user)
            ->patch(route('races.update', $race), ['name' => 'Summer One-Loft 2026', 'status' => 'active', 'links' => [['label' => 'My loft', 'url' => $results]]])
            ->assertSessionHasNoErrors();
        $this->assertSame([['label' => 'My loft', 'url' => $results]], $race->fresh()->links);

        $this->actingAs($this->user)
            ->patch(route('races.update', $race), ['name' => 'Summer One-Loft 2026', 'status' => 'active', 'links' => [['label' => '', 'url' => '']]])
            ->assertSessionHasNoErrors();
        $this->assertNull($race->fresh()->links);

        $this->actingAs($this->user)
            ->get(route('races.edit', $race))
            ->assertInertia(fn (Assert $page) => $page->where('race.links', []));
    }

    public function test_race_links_must_be_web_addresses(): void
    {
        $race = $this->race(RaceKind::OneLoft);

        $this->actingAs($this->user)
            ->patch(route('races.update', $race), ['name' => 'X', 'status' => 'active', 'links' => [
                ['label' => 'Bad', 'url' => 'javascript:alert(1)'],
                ['label' => 'No address', 'url' => ''],
            ]])
            ->assertSessionHasErrors(['links.0.url', 'links.1.url']);

        $this->actingAs($this->user)
            ->patch(route('races.update', $race), ['name' => 'X', 'status' => 'active', 'links' => array_fill(0, 11, ['label' => null, 'url' => 'https://example.com'])])
            ->assertSessionHasErrors('links');

        $this->assertNull($race->fresh()->links);
    }

    public function test_a_race_is_run_by_an_organizer_of_its_kind(): void
    {
        $club = RaceOrganizer::create(['user_id' => $this->user->id, 'kind' => 'club', 'name' => 'Manila RPC']);

        $this->actingAs($this->user)
            ->post(route('races.store'), ['kind' => 'one_loft', 'name' => 'OLR', 'race_organizer_id' => $club->id])
            ->assertSessionHasErrors('race_organizer_id');

        $this->assertSame(0, Race::count());
    }

    public function test_the_race_page_shows_the_sheet(): void
    {
        $race = $this->race(RaceKind::Derby);
        $bird = $this->pigeon('PHA-1', ['name' => 'Blue Bar Hen']);
        RaceEntry::create(['race_id' => $race->id, 'pigeon_id' => $bird->id, 'status' => 'flying']);
        $lap = $race->flights()->create(['name' => 'Lap 1', 'type' => 'regular', 'sequence' => 1, 'distance' => 120, 'distance_unit' => 'km', 'flown_on' => '2026-12-01']);
        $lap->results()->create(['pigeon_id' => $bird->id, 'outcome' => 'home', 'speed' => 1250]);
        $race->flights()->create(['name' => 'Lap 2', 'type' => 'regular', 'sequence' => 2, 'distance_unit' => 'km']);

        $this->actingAs($this->user)
            ->get(route('races.show', $race))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('races/Show')
                ->where('race.kind', 'derby')
                ->has('flights', 2)
                ->where('flights.0.short', 'Lap 1')
                ->where('flights.0.state', 'recorded')
                ->where('flights.1.state', 'planned')
                ->where('nextFlightId', $race->flights()->where('name', 'Lap 2')->value('id'))
                ->where('entries.0.name', 'Blue Bar Hen')
                ->where("entries.0.results.{$lap->id}.outcome", 'home')
                ->where('entries.0.stats.avg_speed', 1250)
                ->where('entries.0.stats.furthest_km', 120)
                ->where('summary.entered', 1)
                ->where('ranking', [$bird->id]));
    }

    public function test_editing_a_race(): void
    {
        $race = $this->race(RaceKind::Club, ['starts_on' => '2026-03-01']);

        $this->actingAs($this->user)
            ->get(route('races.edit', $race))
            ->assertInertia(fn (Assert $page) => $page->component('races/Edit')->where('race.id', $race->id));

        $this->actingAs($this->user)
            ->patch(route('races.update', $race), [
                'kind' => 'derby',
                'name' => 'Christmas Derby',
                'organizer_name' => 'Manila RPC',
                'starts_on' => '2026-03-01',
                'ends_on' => '2026-12-20',
                'status' => 'completed',
                'entry_fee' => 500,
                'suggest_missing' => false,
            ])
            ->assertRedirect(route('races.show', $race));

        $race->refresh();
        $this->assertSame(RaceKind::Derby, $race->kind);
        $this->assertSame('Christmas Derby', $race->name);
        $this->assertSame('completed', $race->status);
        $this->assertSame('2026-12-20', $race->ends_on->toDateString());
        $this->assertFalse($race->suggest_missing);
        $this->assertSame('Manila RPC', $race->organizer->name);
    }

    public function test_a_one_loft_race_stays_one_and_a_club_season_cannot_become_one(): void
    {
        $oneLoft = $this->race(RaceKind::OneLoft);
        $club = $this->race(RaceKind::Club);

        $this->actingAs($this->user)
            ->patch(route('races.update', $oneLoft), ['kind' => 'club', 'name' => 'X', 'status' => 'active'])
            ->assertSessionHasErrors('kind');
        $this->actingAs($this->user)
            ->patch(route('races.update', $club), ['kind' => 'one_loft', 'name' => 'X', 'status' => 'active'])
            ->assertSessionHasErrors('kind');

        // Leaving the kind out keeps it
        $this->actingAs($this->user)
            ->patch(route('races.update', $oneLoft), ['name' => 'Renamed', 'status' => 'active'])
            ->assertSessionHasNoErrors();

        $this->assertSame(RaceKind::OneLoft, $oneLoft->fresh()->kind);
        $this->assertSame('Renamed', $oneLoft->fresh()->name);
        $this->assertSame(RaceKind::Club, $club->fresh()->kind);
    }

    public function test_deleting_a_race_deletes_its_flights_results_and_wins_but_not_the_birds(): void
    {
        $race = $this->race();
        $bird = $this->pigeon('PHA-1');
        RaceEntry::create(['race_id' => $race->id, 'pigeon_id' => $bird->id, 'status' => 'flying']);
        $flight = $race->flights()->create(['name' => 'Race 1', 'type' => 'regular', 'sequence' => 1, 'distance_unit' => 'km']);
        $flight->results()->create(['pigeon_id' => $bird->id, 'outcome' => 'home']);
        $race->winnings()->create(['pigeon_id' => $bird->id, 'race_flight_id' => $flight->id, 'amount' => 500]);

        $this->actingAs($this->user)
            ->delete(route('races.destroy', $race))
            ->assertRedirect(route('races.index'));

        $this->assertSame(0, Race::count());
        foreach (['race_flights', 'race_entries', 'race_results', 'race_winnings'] as $table) {
            $this->assertSame(0, DB::table($table)->count(), $table);
        }
        $this->assertNotNull($bird->fresh());
    }

    public function test_record_a_training_adds_a_toss_today_to_the_training_log(): void
    {
        Carbon::setTestNow('2026-12-08 07:00');

        $this->actingAs($this->user)->post(route('races.training'))->assertRedirect();

        $log = Race::sole();
        $this->assertSame(RaceKind::Training, $log->kind);
        $this->assertSame('Home trainings', $log->name);
        $toss = $log->flights()->sole();
        $this->assertSame('Training Dec 8', $toss->name);
        $this->assertSame('training', $toss->type->value);
        $this->assertSame('2026-12-08', $toss->flown_on->toDateString());

        // The next one goes in the same log
        $this->actingAs($this->user)
            ->post(route('races.training'))
            ->assertRedirect(route('races.flights.results', [$log, $log->flights()->get()->last()]));
        $this->assertSame(1, Race::count());
        $this->assertSame([1, 2], $log->flights()->orderBy('sequence')->pluck('sequence')->all());

        // A log can be picked; a finished one is not used
        $other = $this->race(RaceKind::Training, ['name' => 'Young birds']);
        $this->actingAs($this->user)->post(route('races.training'), ['race_id' => $other->id]);
        $this->assertSame(1, $other->flights()->count());

        $other->update(['status' => 'completed']);
        $this->actingAs($this->user)->post(route('races.training'), ['race_id' => $other->id]);
        $this->assertSame(1, $other->flights()->count());

        Carbon::setTestNow();
    }

    public function test_old_olr_and_club_addresses_open_the_new_pages(): void
    {
        $season = $this->race(RaceKind::OneLoft);
        $clubSeason = $this->race(RaceKind::Club);
        DB::table('races')->where('id', $season->id)->update(['legacy_key' => 'olr_season:5']);
        DB::table('races')->where('id', $clubSeason->id)->update(['legacy_key' => 'club_season:7']);
        // Another user's race copied from season 9
        $theirs = $this->race(RaceKind::OneLoft, [], User::factory()->create());
        DB::table('races')->where('id', $theirs->id)->update(['legacy_key' => 'olr_season:9']);

        $this->actingAs($this->user);

        $this->get('/olr-races/3/seasons/5')->assertRedirect(route('races.show', $season));
        $this->get('/olr-races/3/seasons/5/races/12')->assertRedirect(route('races.show', $season));
        $this->get('/clubs/2/seasons/7/events/1')->assertRedirect(route('races.show', $clubSeason));
        $this->get('/olr-races/3/seasons/9')->assertRedirect(route('races.index', ['kind' => 'one_loft']));
        $this->get('/olr-races/3/seasons/create')->assertRedirect(route('races.create', ['kind' => 'one_loft']));
        $this->get('/clubs/2/seasons/create')->assertRedirect(route('races.create', ['kind' => 'club']));
        $this->get('/olr-races/3')->assertRedirect(route('races.organizers.index'));
        $this->get('/clubs/create')->assertRedirect(route('races.organizers.index'));
        $this->get('/olr-races')->assertRedirect(route('races.index', ['kind' => 'one_loft']));
        $this->get('/clubs')->assertRedirect(route('races.index', ['kind' => 'club']));
    }

    public function test_old_addresses_need_a_login(): void
    {
        $this->get('/olr-races/3/seasons/5')->assertRedirect(route('login'));
    }

    public function test_a_one_loft_organizer_gets_a_loft_location_with_a_free_name(): void
    {
        Location::create(['user_id' => $this->user->id, 'name' => 'Rockdove', 'type' => 'manual']);

        $this->actingAs($this->user)
            ->post(route('races.organizers.store'), ['kind' => 'one_loft', 'name' => 'Rockdove', 'location' => 'Pampanga'])
            ->assertSessionHasNoErrors();

        $organizer = RaceOrganizer::sole();
        $this->assertSame('Rockdove (OLR)', $organizer->loft->name);

        // Renaming the organizer renames its loft
        $this->actingAs($this->user)
            ->patch(route('races.organizers.update', $organizer), ['name' => 'Rockdove Derby'])
            ->assertSessionHasNoErrors();
        $this->assertSame('Rockdove Derby', $organizer->loft()->first()->name);

        // A club has no loft
        $this->actingAs($this->user)->post(route('races.organizers.store'), ['kind' => 'club', 'name' => 'Manila RPC']);
        $this->assertSame(1, Location::where('type', 'olr')->count());
    }

    public function test_deleting_an_organizer_keeps_its_races_and_loft(): void
    {
        $organizer = RaceOrganizer::create(['user_id' => $this->user->id, 'kind' => 'one_loft', 'name' => 'Rockdove']);
        $loft = $organizer->loftLocation();
        $race = $this->race(RaceKind::OneLoft, ['race_organizer_id' => $organizer->id]);

        $this->actingAs($this->user)
            ->get(route('races.organizers.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('races/Organizers')
                ->where('organizers.0.races_count', 1)
                ->where('organizers.0.races.0.id', $race->id));

        $this->actingAs($this->user)->delete(route('races.organizers.destroy', $organizer))->assertRedirect();

        $this->assertNull($race->fresh()->race_organizer_id);
        $this->assertNotNull($loft->fresh());
        $this->assertNull($loft->fresh()->race_organizer_id);
    }
}
