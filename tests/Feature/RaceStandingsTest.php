<?php

namespace Tests\Feature;

use App\Enums\RaceKind;
use App\Models\Pigeon;
use App\Models\Race;
use App\Models\RaceEntry;
use App\Models\RaceFlight;
use App\Models\User;
use App\Services\Races\RaceSheet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * What a race's results say: standings by kind (derbies by speed only, no points), birds offered as missing,
 * "Needs you" on the hub, and a bird's race status moving its loft status.
 */
class RaceStandingsTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->user = User::factory()->create();
        Carbon::setTestNow('2026-12-08 09:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function race(RaceKind $kind, array $attributes = []): Race
    {
        return Race::create(['user_id' => $this->user->id, 'kind' => $kind, 'name' => 'Season', 'year' => 2026, 'status' => 'active', ...$attributes]);
    }

    private function flight(Race $race, string $name, ?string $flownOn = '2026-12-01', string $type = 'regular'): RaceFlight
    {
        return $race->flights()->create([
            'name' => $name,
            'type' => $type,
            'sequence' => $race->flights()->count() + 1,
            'distance_unit' => 'km',
            'flown_on' => $flownOn,
        ]);
    }

    private function bird(Race $race, string $ring, array $entry = []): Pigeon
    {
        $pigeon = Pigeon::create(['user_id' => $this->user->id, 'status' => 'racing', 'ring_number' => $ring, 'name' => ucfirst(strtolower($ring))]);
        RaceEntry::create(['race_id' => $race->id, 'pigeon_id' => $pigeon->id, 'status' => 'flying', ...$entry]);

        return $pigeon;
    }

    private function home(RaceFlight $flight, Pigeon $pigeon, array $result = []): void
    {
        $flight->results()->create(['pigeon_id' => $pigeon->id, 'outcome' => 'home', ...$result]);
    }

    /**
     * @return list<int>
     */
    private function ranking(Race $race): array
    {
        $sheet = app(RaceSheet::class);
        $sheet->load($race);

        return $sheet->ranked($race, $sheet->stats($race));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function offers(Race $race): array
    {
        $sheet = app(RaceSheet::class);

        return $sheet->missingOffers($sheet->load($race->fresh()));
    }

    public function test_derby_birds_rank_by_average_speed_with_no_points(): void
    {
        $race = $this->race(RaceKind::Derby);
        [$lap1, $lap2] = [$this->flight($race, 'Lap 1'), $this->flight($race, 'Lap 2')];
        $steady = $this->bird($race, 'STEADY');
        $fastOnce = $this->bird($race, 'FAST-ONCE');
        $quicker = $this->bird($race, 'QUICKER');
        $clockedOnly = $this->bird($race, 'CLOCKED');

        $this->home($lap1, $steady, ['speed' => 1100, 'home_order' => 2]);
        $this->home($lap2, $steady, ['speed' => 1300]);
        // Timed once: ranks after birds timed twice, however fast
        $this->home($lap1, $fastOnce, ['speed' => 1600, 'home_order' => 1]);
        $lap2->results()->create(['pigeon_id' => $fastOnce->id, 'outcome' => 'late', 'arrived_on' => '2026-12-02']);
        $this->home($lap1, $quicker, ['speed' => 1250]);
        $this->home($lap2, $quicker, ['speed' => 1250]);
        // Home with no speed: no average
        $this->home($lap1, $clockedOnly);

        $this->assertSame([$quicker->id, $steady->id, $fastOnce->id, $clockedOnly->id], $this->ranking($race));

        $this->actingAs($this->user)
            ->get(route('races.show', $race))
            ->assertInertia(fn (Assert $page) => $page
                ->where('ranking', [$quicker->id, $steady->id, $fastOnce->id, $clockedOnly->id])
                ->where('entries.1.stats.timed', 1)
                ->where('entries.1.stats.late', 1)
                ->where('entries.1.stats.avg_speed', 1600)
                ->where('entries.1.stats.best', null)
                ->where('entries.0.stats.avg_speed', 1200));
    }

    public function test_club_birds_tied_on_speed_rank_by_times_first_home(): void
    {
        $race = $this->race(RaceKind::Club);
        $flight = $this->flight($race, 'Race 1');
        $second = $this->bird($race, 'SECOND');
        $first = $this->bird($race, 'FIRST');
        $this->home($flight, $second, ['home_order' => 2]);
        $this->home($flight, $first, ['home_order' => 1]);

        $this->assertSame([$first->id, $second->id], $this->ranking($race));
    }

    public function test_one_loft_birds_rank_by_overall_then_best_place(): void
    {
        $race = $this->race(RaceKind::OneLoft, ['field_size' => 1840]);
        $hotspot = $this->flight($race, 'Hotspot 1', type: 'hot_spot');
        $training = $this->flight($race, 'Training 1', type: 'training');
        $overall = $this->bird($race, 'OVERALL', ['overall_position' => 30]);
        $placed = $this->bird($race, 'PLACED');
        $trainingStar = $this->bird($race, 'TRAINING-STAR');
        $this->home($hotspot, $overall, ['position' => 400]);
        $this->home($hotspot, $placed, ['position' => 12]);
        $this->home($hotspot, $trainingStar, ['position' => 90]);
        $this->home($training, $trainingStar, ['position' => 1]);

        $this->assertSame([$overall->id, $placed->id, $trainingStar->id], $this->ranking($race));

        $sheet = app(RaceSheet::class);
        $stats = $sheet->stats($sheet->load($race->fresh()));
        // A place in a race beats a place in a training toss
        $this->assertSame(['position' => 90, 'of' => 1840, 'flight_id' => $hotspot->id], $stats[$trainingStar->id]['best']);
        $this->assertSame(['pigeon_id' => $placed->id, 'position' => 12, 'of' => 1840, 'flight_id' => $hotspot->id], $sheet->summary($race, $stats)['best']);
    }

    public function test_club_birds_not_home_two_days_after_a_flight_are_offered_as_missing(): void
    {
        $race = $this->race(RaceKind::Club);
        $old = $this->flight($race, 'Race 1', '2026-12-06');
        $yesterday = $this->flight($race, 'Race 2', '2026-12-07');
        $lost = $this->bird($race, 'LOST');
        $notYet = $this->bird($race, 'NOT-YET');
        $cameHome = $this->bird($race, 'CAME-HOME');
        $old->results()->create(['pigeon_id' => $lost->id, 'outcome' => 'not_home']);
        $yesterday->results()->create(['pigeon_id' => $notYet->id, 'outcome' => 'not_home']);
        $old->results()->create(['pigeon_id' => $cameHome->id, 'outcome' => 'not_home']);
        $yesterday->results()->create(['pigeon_id' => $cameHome->id, 'outcome' => 'home']);

        $offers = $this->offers($race);
        $this->assertSame([$lost->id], array_keys($offers));
        $this->assertSame(['flight_id' => $old->id, 'since' => '2026-12-06', 'reason' => 'Not home since Race 1'], $offers[$lost->id]);

        // Turned off, or the race is over: nothing is offered
        $race->update(['suggest_missing' => false]);
        $this->assertSame([], $this->offers($race));
        $race->update(['suggest_missing' => true, 'status' => 'completed']);
        $this->assertSame([], $this->offers($race));
    }

    public function test_one_loft_birds_with_no_result_in_two_flights_are_offered_as_missing(): void
    {
        $race = $this->race(RaceKind::OneLoft);
        $t1 = $this->flight($race, 'Training 1', '2026-11-20', 'training');
        $t2 = $this->flight($race, 'Training 2', '2026-11-27', 'training');
        $this->flight($race, 'Hotspot 1', null, 'hot_spot');
        $skipped = $this->bird($race, 'SKIPPED');
        $regular = $this->bird($race, 'REGULAR');
        $this->home($t1, $regular, ['position' => 5]);
        $this->home($t2, $regular, ['position' => 9]);

        $offers = $this->offers($race);
        $this->assertSame([$skipped->id], array_keys($offers));
        $this->assertSame('No result in T1 or T2', $offers[$skipped->id]['reason']);
        $this->assertSame('2026-11-20', $offers[$skipped->id]['since']);
    }

    public function test_still_waiting_puts_off_the_question_for_two_days(): void
    {
        $race = $this->race(RaceKind::Club);
        $flight = $this->flight($race, 'Race 1', '2026-12-05');
        $bird = $this->bird($race, 'LOST');
        $flight->results()->create(['pigeon_id' => $bird->id, 'outcome' => 'not_home']);

        $this->actingAs($this->user)
            ->post(route('races.entries.snooze', $race), ['pigeon_ids' => [$bird->id]])
            ->assertRedirect();

        $this->assertSame('2026-12-10', $race->entries()->sole()->missing_snoozed_until->toDateString());
        $this->assertSame([], $this->offers($race));

        Carbon::setTestNow('2026-12-10 09:00');
        $this->assertSame([$bird->id], array_keys($this->offers($race)));
    }

    public function test_needs_you_lists_birds_to_confirm_and_flights_with_no_results(): void
    {
        $club = $this->race(RaceKind::Club, ['name' => 'YB']);
        $flown = $this->flight($club, 'Race 1', '2026-12-05');
        $bird = $this->bird($club, 'LOST');
        $flown->results()->create(['pigeon_id' => $bird->id, 'outcome' => 'not_home']);

        $derby = $this->race(RaceKind::Derby, ['name' => 'Derby']);
        $this->bird($derby, 'DERBY-BIRD');
        $lap = $this->flight($derby, 'Lap 1', '2026-12-07');
        // Too long ago, or not flown yet: not asked about
        $this->flight($derby, 'Lap 0', '2026-11-01');
        $this->flight($derby, 'Lap 2', '2026-12-14');

        $this->actingAs($this->user)
            ->get(route('races.index'))
            ->assertInertia(function (Assert $page) use ($club, $flown, $bird, $derby, $lap) {
                $items = collect($page->toArray()['props']['needsYou'])->keyBy('type');
                $this->assertCount(2, $items);

                $this->assertSame($club->id, $items['missing']['race']['id']);
                $this->assertSame($flown->id, $items['missing']['flight']['id']);
                $this->assertSame([['id' => $bird->id, 'label' => 'Lost · LOST', 'reason' => 'Not home since Race 1']], $items['missing']['pigeons']);

                $this->assertSame($derby->id, $items['no_results']['race']['id']);
                $this->assertSame($lap->id, $items['no_results']['flight']['id']);
                $this->assertSame(1, $items['no_results']['birds']);
            });
    }

    public function test_a_birds_race_status_moves_its_loft_status(): void
    {
        $race = $this->race(RaceKind::Derby);
        $bird = $this->bird($race, 'PHA-1');

        $this->actingAs($this->user)
            ->patch(route('races.entries.update', [$race, $bird]), ['status' => 'dead', 'status_note' => 'Hawk'])
            ->assertRedirect();
        $entry = $race->entries()->sole();
        $this->assertSame('dead', $entry->status->value);
        $this->assertSame('2026-12-08', $entry->status_on->toDateString());
        $this->assertSame('Hawk', $entry->status_note);
        $this->assertSame('deceased', $bird->fresh()->status);

        // A mistake put right: back in the race, back to racing
        $this->actingAs($this->user)->patch(route('races.entries.update', [$race, $bird]), ['status' => 'flying']);
        $this->assertSame('racing', $bird->fresh()->status);
        $this->assertNull($race->entries()->sole()->status_note);

        $this->actingAs($this->user)->patch(route('races.entries.update', [$race, $bird]), ['status' => 'lost', 'status_on' => '2026-12-01']);
        $this->assertSame('missing', $bird->fresh()->status);
        $this->assertSame('2026-12-01', $race->entries()->sole()->status_on->toDateString());

        // Withdrawn or finished leaves the loft status alone
        $bird->update(['status' => 'stock']);
        $this->actingAs($this->user)->patch(route('races.entries.update', [$race, $bird]), ['status' => 'withdrawn']);
        $this->assertSame('stock', $bird->fresh()->status);
    }

    public function test_birds_can_be_marked_missing_together(): void
    {
        $race = $this->race(RaceKind::Club);
        $a = $this->bird($race, 'A');
        $b = $this->bird($race, 'B');
        $staying = $this->bird($race, 'STAYING');

        $this->actingAs($this->user)
            ->patch(route('races.entries.status', $race), ['pigeon_ids' => [$a->id, $b->id], 'status' => 'missing', 'status_on' => '2026-12-05'])
            ->assertRedirect();

        $this->assertSame(['missing', 'missing', 'flying'], [
            $race->entries()->where('pigeon_id', $a->id)->sole()->status->value,
            $race->entries()->where('pigeon_id', $b->id)->sole()->status->value,
            $race->entries()->where('pigeon_id', $staying->id)->sole()->status->value,
        ]);
        $this->assertSame('missing', $a->fresh()->status);
        $this->assertSame('2026-12-05', $race->entries()->where('pigeon_id', $a->id)->sole()->status_on->toDateString());
    }

    public function test_taking_a_bird_out_of_a_race_removes_its_results_and_wins_there(): void
    {
        $race = $this->race(RaceKind::Club);
        $other = $this->race(RaceKind::Club, ['name' => 'Other']);
        $flight = $this->flight($race, 'Race 1');
        $otherFlight = $this->flight($other, 'Race 1');
        $bird = $this->bird($race, 'PHA-1');
        RaceEntry::create(['race_id' => $other->id, 'pigeon_id' => $bird->id, 'status' => 'flying']);
        $this->home($flight, $bird);
        $this->home($otherFlight, $bird);
        $race->winnings()->create(['pigeon_id' => $bird->id, 'amount' => 100]);

        $this->actingAs($this->user)->delete(route('races.entries.destroy', [$race, $bird]))->assertRedirect();

        $this->assertSame(0, $race->entries()->count());
        $this->assertSame(0, $flight->results()->count());
        $this->assertSame(0, $race->winnings()->count());
        $this->assertSame(1, $otherFlight->results()->count());
        $this->assertSame('racing', $bird->fresh()->status);
    }

    public function test_entering_birds_skips_the_ones_already_in(): void
    {
        $race = $this->race(RaceKind::Club);
        $in = $this->bird($race, 'IN');
        $new = Pigeon::create(['user_id' => $this->user->id, 'status' => 'racing', 'ring_number' => 'NEW']);

        $this->actingAs($this->user)
            ->post(route('races.entries.store', $race), ['pigeon_ids' => [$in->id, $new->id]])
            ->assertSessionHas('success', 'Bird entered.');

        $this->assertSame(2, $race->entries()->count());
    }
}
