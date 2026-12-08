<?php

namespace Tests\Feature;

use App\Enums\RaceKind;
use App\Models\Pigeon;
use App\Models\Race;
use App\Models\RaceEntry;
use App\Models\RaceFlight;
use App\Models\RaceResult;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Recording a flight's results: the basket, arrival order, arrival times and speed, late birds, published places,
 * and saving so far.
 */
class RaceResultsTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->user = User::factory()->create();
    }

    private function race(RaceKind $kind = RaceKind::Club): Race
    {
        return Race::create(['user_id' => $this->user->id, 'kind' => $kind, 'name' => 'Season', 'year' => 2026, 'status' => 'active']);
    }

    private function flight(Race $race, array $attributes = []): RaceFlight
    {
        return $race->flights()->create([
            'name' => 'Race 1',
            'type' => 'regular',
            'sequence' => $race->flights()->count() + 1,
            'distance_unit' => 'km',
            'flown_on' => '2026-12-06',
            ...$attributes,
        ]);
    }

    private function bird(Race $race, string $ring, string $entryStatus = 'flying', string $status = 'racing'): Pigeon
    {
        $pigeon = Pigeon::create(['user_id' => $this->user->id, 'status' => $status, 'ring_number' => $ring]);
        RaceEntry::create(['race_id' => $race->id, 'pigeon_id' => $pigeon->id, 'status' => $entryStatus]);

        return $pigeon;
    }

    private function save(Race $race, RaceFlight $flight, array $data)
    {
        return $this->actingAs($this->user)->post(route('races.flights.results.store', [$race, $flight]), $data);
    }

    private function resultOf(RaceFlight $flight, Pigeon $pigeon): ?RaceResult
    {
        return $flight->results()->where('pigeon_id', $pigeon->id)->first();
    }

    public function test_arrival_times_give_the_speed_and_the_order_home(): void
    {
        $race = $this->race();
        $flight = $this->flight($race);
        $slow = $this->bird($race, 'SLOW');
        $fast = $this->bird($race, 'FAST');
        $out = $this->bird($race, 'OUT');
        $stayedHome = $this->bird($race, 'STAYED-HOME');

        $this->save($race, $flight, [
            'final' => true,
            'release_point' => 'Tarlac',
            'distance' => 120,
            'distance_unit' => 'km',
            'release_time' => '06:30',
            'birds' => [
                ['pigeon_id' => $slow->id, 'outcome' => 'home', 'arrival_time' => '08:00:00'],
                ['pigeon_id' => $fast->id, 'outcome' => 'home', 'arrival_time' => '07:50'],
                // Basketed, never marked: not home once the results are saved
                ['pigeon_id' => $out->id, 'outcome' => null],
            ],
        ])->assertRedirect(route('races.show', $race));

        $flight->refresh();
        $this->assertSame('Tarlac', $flight->release_point);
        $this->assertSame('06:30:00', substr((string) $flight->release_time, 0, 8));

        // 120 km in 90 and 80 minutes
        $this->assertEqualsWithDelta(1333.33, (float) $this->resultOf($flight, $slow)->speed, 0.01);
        $this->assertEqualsWithDelta(1500.0, (float) $this->resultOf($flight, $fast)->speed, 0.01);
        $this->assertSame(1, $this->resultOf($flight, $fast)->home_order);
        $this->assertSame(2, $this->resultOf($flight, $slow)->home_order);
        $this->assertSame('not_home', $this->resultOf($flight, $out)->outcome->value);
        $this->assertNull($this->resultOf($flight, $out)->home_order);
        $this->assertNull($this->resultOf($flight, $stayedHome));
    }

    public function test_a_tapped_arrival_order_is_kept(): void
    {
        $race = $this->race();
        $flight = $this->flight($race, ['distance' => 100, 'release_time' => '07:00:00']);
        $first = $this->bird($race, 'FIRST');
        $second = $this->bird($race, 'SECOND');

        // Order given: it wins over the clock times
        $this->save($race, $flight, ['final' => true, 'birds' => [
            ['pigeon_id' => $first->id, 'outcome' => 'home', 'home_order' => 1, 'arrival_time' => '09:00'],
            ['pigeon_id' => $second->id, 'outcome' => 'home', 'home_order' => 2, 'arrival_time' => '08:30'],
        ]])->assertSessionHasNoErrors();

        $this->assertSame(1, $this->resultOf($flight, $first)->home_order);
        $this->assertSame(2, $this->resultOf($flight, $second)->home_order);
    }

    public function test_home_without_a_time_or_order_is_clocked(): void
    {
        $race = $this->race();
        $flight = $this->flight($race);
        $bird = $this->bird($race, 'CLOCKED');

        $this->save($race, $flight, ['final' => true, 'birds' => [['pigeon_id' => $bird->id, 'outcome' => 'home']]]);

        $result = $this->resultOf($flight, $bird);
        $this->assertSame('home', $result->outcome->value);
        $this->assertNull($result->home_order);
        $this->assertNull($result->speed);
    }

    public function test_a_speed_typed_in_is_kept(): void
    {
        $race = $this->race(RaceKind::Derby);
        $flight = $this->flight($race, ['distance' => 120, 'release_time' => '06:30:00']);
        $bird = $this->bird($race, 'PUBLISHED');

        $this->save($race, $flight, ['final' => true, 'birds' => [
            ['pigeon_id' => $bird->id, 'outcome' => 'home', 'arrival_time' => '08:00', 'speed' => 1287.5],
        ]]);

        $this->assertSame(1287.5, (float) $this->resultOf($flight, $bird)->speed);
    }

    public function test_late_birds_keep_the_day_they_came_home_and_no_speed(): void
    {
        $race = $this->race();
        $flight = $this->flight($race, ['distance' => 120, 'release_time' => '06:30:00']);
        $bird = $this->bird($race, 'LATE');

        $this->save($race, $flight, ['final' => true, 'birds' => [
            ['pigeon_id' => $bird->id, 'outcome' => 'late', 'arrived_on' => '2026-12-07', 'arrival_time' => '10:00', 'home_order' => 1, 'speed' => 900],
        ]]);

        $result = $this->resultOf($flight, $bird);
        $this->assertSame('late', $result->outcome->value);
        $this->assertSame('2026-12-07', $result->arrived_on->toDateString());
        $this->assertNull($result->speed);
        $this->assertNull($result->home_order);
    }

    public function test_saving_so_far_keeps_birds_basketed_and_the_basket_can_change(): void
    {
        $race = $this->race();
        $flight = $this->flight($race);
        $home = $this->bird($race, 'HOME');
        $waiting = $this->bird($race, 'WAITING');
        $takenOut = $this->bird($race, 'TAKEN-OUT');

        $this->save($race, $flight, ['final' => false, 'birds' => [
            ['pigeon_id' => $home->id],
            ['pigeon_id' => $waiting->id],
            ['pigeon_id' => $takenOut->id],
        ]])->assertRedirect()->assertSessionHas('success');
        $this->assertSame(3, $flight->results()->whereNull('outcome')->count());

        // Taken out of the basket, and one bird home so far
        $this->save($race, $flight, ['final' => false, 'birds' => [
            ['pigeon_id' => $home->id, 'outcome' => 'home', 'home_order' => 1],
            ['pigeon_id' => $waiting->id],
        ]]);

        $this->assertNull($this->resultOf($flight, $takenOut));
        $this->assertNull($this->resultOf($flight, $waiting)->outcome);
        $this->assertSame('home', $this->resultOf($flight, $home)->outcome->value);
    }

    public function test_release_details_sent_replace_the_flights_and_the_rest_stay(): void
    {
        $race = $this->race();
        $flight = $this->flight($race, ['release_point' => 'Tarlac', 'distance' => 120, 'release_time' => '06:30:00', 'distance_unit' => 'mi']);

        $this->save($race, $flight, ['final' => false, 'release_point' => null, 'birds' => []])->assertSessionHasNoErrors();

        $flight->refresh();
        $this->assertNull($flight->release_point);
        $this->assertSame(120.0, (float) $flight->distance);
        $this->assertNotNull($flight->release_time);
        $this->assertSame('mi', $flight->distance_unit);
    }

    public function test_times_must_be_clock_times(): void
    {
        $race = $this->race();
        $flight = $this->flight($race);
        $bird = $this->bird($race, 'PHA-1');

        $this->save($race, $flight, ['release_time' => '25:00', 'birds' => [['pigeon_id' => $bird->id, 'outcome' => 'home', 'arrival_time' => '8am']]])
            ->assertSessionHasErrors(['release_time', 'birds.0.arrival_time']);
    }

    public function test_a_missing_bird_that_comes_home_is_flying_again(): void
    {
        $race = $this->race();
        $flight = $this->flight($race);
        $bird = $this->bird($race, 'BACK', 'missing', 'missing');

        $this->save($race, $flight, ['final' => true, 'birds' => [['pigeon_id' => $bird->id, 'outcome' => 'late', 'arrived_on' => '2026-12-08']]]);

        $entry = $race->entries()->sole();
        $this->assertSame('flying', $entry->status->value);
        $this->assertSame('Came back', $entry->status_note);
        $this->assertSame('racing', $bird->fresh()->status);
    }

    public function test_one_loft_results_are_the_published_places(): void
    {
        $race = $this->race(RaceKind::OneLoft);
        $flight = $this->flight($race, ['type' => 'hot_spot', 'name' => 'Hotspot 1']);
        $placed = $this->bird($race, 'PLACED');
        $noResult = $this->bird($race, 'NO-RESULT');

        $this->save($race, $flight, ['final' => true, 'birds_released' => 1840, 'birds' => [
            ['pigeon_id' => $placed->id, 'outcome' => 'home', 'position' => 12, 'speed' => 1234.56],
            ['pigeon_id' => $noResult->id, 'outcome' => null],
        ]]);

        $this->assertSame(1840, $flight->fresh()->birds_released);
        $this->assertSame(12, $this->resultOf($flight, $placed)->position);
        $this->assertSame(1234.56, (float) $this->resultOf($flight, $placed)->speed);
        $this->assertSame('not_home', $this->resultOf($flight, $noResult)->outcome->value);
    }

    public function test_the_record_page_offers_the_birds_still_in_the_race_and_last_times_basket(): void
    {
        $race = $this->race();
        $last = $this->flight($race, ['name' => 'Toss 1']);
        $next = $this->flight($race, ['name' => 'Toss 2', 'flown_on' => null]);
        $team = $this->bird($race, 'TEAM');
        $spare = $this->bird($race, 'SPARE');
        $this->bird($race, 'DEAD', 'dead', 'deceased');
        $last->results()->create(['pigeon_id' => $team->id, 'outcome' => 'home']);

        $this->actingAs($this->user)
            ->get(route('races.flights.results', [$race, $next]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('races/Record')
                ->where('kind.value', 'club')
                ->where('kind.baskets', true)
                ->where('flight.id', $next->id)
                ->where('lastBasket', [$team->id])
                ->has('birds', 2)
                ->where('birds.0.id', $team->id)
                ->where('birds.0.result', null)
                ->where('birds.1.id', $spare->id)
                ->missing('candidates'));
    }

    public function test_adding_a_club_race_goes_straight_to_basketing(): void
    {
        $club = $this->race();
        $derby = $this->race(RaceKind::Derby);

        $this->actingAs($this->user)
            ->post(route('races.flights.store', $club), ['name' => 'Race 1', 'type' => 'regular'])
            ->assertRedirect(route('races.flights.results', [$club, $club->flights()->sole()]));

        $this->actingAs($this->user)
            ->from(route('races.show', $derby))
            ->post(route('races.flights.store', $derby), ['name' => 'Lap 1', 'type' => 'regular', 'distance' => 150])
            ->assertRedirect(route('races.show', $derby));
        $this->assertSame(1, $derby->flights()->sole()->sequence);
    }

    public function test_deleting_a_flight_deletes_its_results_and_wins(): void
    {
        $race = $this->race();
        $flight = $this->flight($race);
        $bird = $this->bird($race, 'PHA-1');
        $flight->results()->create(['pigeon_id' => $bird->id, 'outcome' => 'home']);
        $race->winnings()->create(['pigeon_id' => $bird->id, 'race_flight_id' => $flight->id, 'amount' => 200]);
        $race->winnings()->create(['pigeon_id' => $bird->id, 'amount' => 1000]);

        $this->actingAs($this->user)
            ->delete(route('races.flights.destroy', [$race, $flight]))
            ->assertRedirect(route('races.show', $race));

        $this->assertSame(0, RaceResult::count());
        // A win for the whole race stays
        $this->assertSame([1000.0], $race->winnings()->pluck('amount')->map(fn ($amount) => (float) $amount)->all());
    }

    public function test_wins_are_added_and_removed(): void
    {
        $race = $this->race(RaceKind::Derby);
        $flight = $this->flight($race);
        $bird = $this->bird($race, 'PHA-1');

        $this->actingAs($this->user)
            ->post(route('races.winnings.store', $race), ['pigeon_id' => $bird->id, 'race_flight_id' => $flight->id, 'label' => '₱100 pool', 'place' => 1, 'amount' => 1500])
            ->assertSessionHasNoErrors();

        $winning = $race->winnings()->sole();
        $this->assertSame('1500.00', (string) $winning->amount);
        $this->assertSame('₱100 pool', $winning->label);

        $this->actingAs($this->user)->delete(route('races.winnings.destroy', [$race, $winning]))->assertRedirect();
        $this->assertSame(0, $race->winnings()->count());
    }
}
