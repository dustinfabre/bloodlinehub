<?php

namespace Tests\Feature;

use App\Enums\RaceKind;
use App\Models\Pigeon;
use App\Models\Race;
use App\Models\RaceEntry;
use App\Models\RaceFlight;
use App\Models\RaceOrganizer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Race routes: a race must be the user's own, and a flight, bird or win in the URL must belong to the race before
 * it. Using your own race with another race's flight (or another user's bird) must not reach it.
 */
class NestedRouteScopingTest extends TestCase
{
    use RefreshDatabase;

    protected User $me;

    protected User $victim;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->me = User::factory()->create();
        $this->victim = User::factory()->create();
    }

    private function pigeon(User $owner, string $ring): Pigeon
    {
        return Pigeon::create(['user_id' => $owner->id, 'status' => 'racing', 'ring_number' => $ring]);
    }

    private function race(User $owner, RaceKind $kind = RaceKind::Club, string $name = 'Season'): Race
    {
        return Race::create(['user_id' => $owner->id, 'kind' => $kind, 'name' => $name, 'year' => 2026, 'status' => 'active']);
    }

    private function flight(Race $race, string $name = 'Race 1'): RaceFlight
    {
        return $race->flights()->create(['name' => $name, 'type' => 'regular', 'distance_unit' => 'km', 'sequence' => 1]);
    }

    private function enter(Race $race, Pigeon $pigeon, array $attributes = []): RaceEntry
    {
        return RaceEntry::create(['race_id' => $race->id, 'pigeon_id' => $pigeon->id, 'status' => 'flying', ...$attributes]);
    }

    public function test_another_users_race_cannot_be_reached(): void
    {
        $theirs = $this->race($this->victim);
        $flight = $this->flight($theirs);
        $theirBird = $this->pigeon($this->victim, 'THEIRS');
        $this->enter($theirs, $theirBird, ['notes' => 'private']);
        $winning = $theirs->winnings()->create(['pigeon_id' => $theirBird->id, 'amount' => 500]);

        $this->actingAs($this->me);

        $this->get(route('races.show', $theirs))->assertForbidden();
        $this->get(route('races.edit', $theirs))->assertForbidden();
        $this->patch(route('races.update', $theirs), ['name' => 'Hacked', 'status' => 'cancelled'])->assertForbidden();
        $this->get(route('races.flights.results', [$theirs, $flight]))->assertForbidden();
        $this->post(route('races.flights.results.store', [$theirs, $flight]), ['birds' => [], 'final' => true])->assertForbidden();
        $this->post(route('races.flights.store', $theirs), ['name' => 'X', 'type' => 'regular'])->assertForbidden();
        $this->patch(route('races.flights.update', [$theirs, $flight]), ['name' => 'X', 'type' => 'regular'])->assertForbidden();
        $this->delete(route('races.flights.destroy', [$theirs, $flight]))->assertForbidden();
        $this->patch(route('races.entries.update', [$theirs, $theirBird]), ['status' => 'dead'])->assertForbidden();
        $this->patch(route('races.entries.status', $theirs), ['pigeon_ids' => [$theirBird->id], 'status' => 'lost'])->assertForbidden();
        $this->post(route('races.entries.snooze', $theirs), ['pigeon_ids' => [$theirBird->id]])->assertForbidden();
        $this->delete(route('races.entries.destroy', [$theirs, $theirBird]))->assertForbidden();
        $this->post(route('races.winnings.store', $theirs), ['pigeon_id' => $theirBird->id, 'amount' => 1])->assertForbidden();
        $this->delete(route('races.winnings.destroy', [$theirs, $winning]))->assertForbidden();
        $this->delete(route('races.destroy', $theirs))->assertForbidden();

        $this->assertSame('Season', $theirs->fresh()->name);
        $this->assertSame('Race 1', $flight->fresh()->name);
        $this->assertSame('flying', RaceEntry::sole()->status->value);
        $this->assertSame('racing', $theirBird->fresh()->status);
        $this->assertSame(1, $theirs->winnings()->count());
        $this->assertSame(1, $theirs->flights()->count());
    }

    public function test_recording_a_training_never_uses_another_users_log(): void
    {
        $theirLog = $this->race($this->victim, RaceKind::Training, 'Their tosses');

        $this->actingAs($this->me)->post(route('races.training'), ['race_id' => $theirLog->id])->assertRedirect();

        $this->assertSame(0, $theirLog->flights()->count());
        $mine = Race::where('user_id', $this->me->id)->sole();
        $this->assertSame(RaceKind::Training, $mine->kind);
        $this->assertSame(1, $mine->flights()->count());
    }

    public function test_a_flight_from_another_race_cannot_be_reached(): void
    {
        $mine = $this->race($this->me);
        $myOtherRace = $this->race($this->me, name: 'Other');
        $myOtherFlight = $this->flight($myOtherRace, 'Elsewhere');
        $theirFlight = $this->flight($this->race($this->victim), 'Theirs');

        $this->actingAs($this->me);

        foreach ([$myOtherFlight, $theirFlight] as $flight) {
            $this->get(route('races.flights.results', [$mine, $flight]))->assertNotFound();
            $this->post(route('races.flights.results.store', [$mine, $flight]), ['birds' => [], 'final' => true])->assertNotFound();
            $this->patch(route('races.flights.update', [$mine, $flight]), ['name' => 'Moved', 'type' => 'regular'])->assertNotFound();
            $this->delete(route('races.flights.destroy', [$mine, $flight]))->assertNotFound();
        }

        $this->assertSame('Elsewhere', $myOtherFlight->fresh()->name);
        $this->assertSame('Theirs', $theirFlight->fresh()->name);
        $this->get(route('races.flights.results', [$myOtherRace, $myOtherFlight]))->assertOk();
    }

    public function test_another_users_bird_cannot_be_changed_or_entered_through_my_race(): void
    {
        $mine = $this->race($this->me);
        $flight = $this->flight($mine);
        $theirBird = $this->pigeon($this->victim, 'THEIRS');

        $this->actingAs($this->me);

        $this->patch(route('races.entries.update', [$mine, $theirBird]), ['status' => 'dead'])->assertNotFound();
        $this->delete(route('races.entries.destroy', [$mine, $theirBird]))->assertNotFound();
        $this->post(route('races.entries.store', $mine), ['pigeon_ids' => [$theirBird->id]])->assertSessionHasErrors('pigeon_ids.0');
        $this->post(route('races.flights.results.store', [$mine, $flight]), [
            'final' => true,
            'birds' => [['pigeon_id' => $theirBird->id, 'outcome' => 'home', 'position' => 1]],
        ])->assertSessionHasErrors('birds');
        $this->post(route('races.winnings.store', $mine), ['pigeon_id' => $theirBird->id, 'amount' => 100])
            ->assertSessionHasErrors('pigeon_id');

        $this->assertSame('racing', $theirBird->fresh()->status);
        $this->assertSame(0, RaceEntry::count());
        $this->assertSame(0, $flight->results()->count());
    }

    public function test_bulk_changes_only_touch_birds_entered_in_that_race(): void
    {
        $mine = $this->race($this->me);
        $myOther = $this->race($this->me, name: 'Other');
        $entered = $this->pigeon($this->me, 'ENTERED');
        $elsewhere = $this->pigeon($this->me, 'ELSEWHERE');
        $this->enter($mine, $entered);
        $this->enter($myOther, $elsewhere);

        $this->actingAs($this->me)
            ->patch(route('races.entries.status', $mine), ['pigeon_ids' => [$entered->id, $elsewhere->id], 'status' => 'lost'])
            ->assertRedirect();

        $this->assertSame('lost', $mine->entries()->sole()->status->value);
        $this->assertSame('flying', $myOther->entries()->sole()->status->value);
        $this->assertSame('missing', $entered->fresh()->status);
        $this->assertSame('racing', $elsewhere->fresh()->status);
    }

    public function test_a_win_or_flight_from_another_race_cannot_be_used(): void
    {
        $mine = $this->race($this->me);
        $myOther = $this->race($this->me, name: 'Other');
        $bird = $this->pigeon($this->me, 'MINE');
        $this->enter($mine, $bird);
        $this->enter($myOther, $bird);
        $otherFlight = $this->flight($myOther);
        $otherWin = $myOther->winnings()->create(['pigeon_id' => $bird->id, 'amount' => 300]);

        $this->actingAs($this->me);

        $this->delete(route('races.winnings.destroy', [$mine, $otherWin]))->assertNotFound();
        $this->post(route('races.winnings.store', $mine), ['pigeon_id' => $bird->id, 'race_flight_id' => $otherFlight->id, 'amount' => 50])
            ->assertSessionHasErrors('race_flight_id');

        $this->assertNotNull($otherWin->fresh());
        $this->assertSame(0, $mine->winnings()->count());
    }

    public function test_only_birds_entered_in_the_race_can_be_reached(): void
    {
        $mine = $this->race($this->me);
        $notEntered = $this->pigeon($this->me, 'NOT-ENTERED');

        $this->actingAs($this->me)
            ->patch(route('races.entries.update', [$mine, $notEntered]), ['overall_position' => 1])
            ->assertNotFound();
    }

    public function test_entries_still_work_for_my_own_birds(): void
    {
        $mine = $this->race($this->me);
        $bird = $this->pigeon($this->me, 'MINE');
        $this->enter($mine, $bird);

        $this->actingAs($this->me)
            ->patch(route('races.entries.update', [$mine, $bird]), ['overall_position' => 4])
            ->assertRedirect();
        $this->assertSame(4, $mine->entries()->sole()->overall_position);

        $this->actingAs($this->me)
            ->delete(route('races.entries.destroy', [$mine, $bird]))
            ->assertRedirect();

        $this->assertSame(0, $mine->entries()->count());
    }

    public function test_another_users_organizer_cannot_be_changed_or_used(): void
    {
        $theirs = RaceOrganizer::create(['user_id' => $this->victim->id, 'kind' => 'club', 'name' => 'Their club']);

        $this->actingAs($this->me);

        $this->patch(route('races.organizers.update', $theirs), ['name' => 'Hacked'])->assertForbidden();
        $this->delete(route('races.organizers.destroy', $theirs))->assertForbidden();
        $this->post(route('races.store'), ['kind' => 'club', 'name' => 'Mine', 'race_organizer_id' => $theirs->id])
            ->assertSessionHasErrors('race_organizer_id');

        $this->assertSame('Their club', $theirs->fresh()->name);
        $this->assertSame(0, Race::count());
    }

    public function test_my_own_race_pages_still_open(): void
    {
        $mine = $this->race($this->me);
        $flight = $this->flight($mine);

        $this->actingAs($this->me);

        $this->get(route('races.index'))->assertOk();
        $this->get(route('races.show', $mine))->assertOk();
        $this->get(route('races.edit', $mine))->assertOk();
        $this->get(route('races.flights.results', [$mine, $flight]))->assertOk();
        $this->get(route('races.organizers.index'))->assertOk();
    }
}
