<?php

namespace Tests\Feature;

use App\Models\Location;
use App\Models\Pairing;
use App\Models\Pigeon;
use App\Models\Race;
use App\Models\RaceEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PigeonProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_profile_lists_races_the_current_pair_and_sections(): void
    {
        $user = User::factory()->create();
        $bird = Pigeon::create(['user_id' => $user->id, 'name' => 'Storm', 'ring_number' => '24-02215', 'gender' => 'male', 'status' => 'breeding']);
        $hen = Pigeon::create(['user_id' => $user->id, 'name' => 'Bella', 'ring_number' => '24-02210', 'gender' => 'female', 'status' => 'breeding']);
        $pairing = Pairing::create(['user_id' => $user->id, 'sire_id' => $bird->id, 'dam_id' => $hen->id, 'pair_name' => 'Pair 3', 'status' => 'active']);
        Location::create(['user_id' => $user->id, 'name' => 'Race loft', 'type' => 'loft']);

        $race = Race::create(['user_id' => $user->id, 'kind' => 'club', 'name' => 'Club season', 'year' => 2026, 'status' => 'active', 'starts_on' => '2026-04-01']);
        RaceEntry::create(['race_id' => $race->id, 'pigeon_id' => $bird->id, 'status' => 'flying']);
        $first = $race->flights()->create(['name' => 'Race 1', 'type' => 'regular', 'sequence' => 1, 'distance_unit' => 'km', 'flown_on' => '2026-04-05']);
        $first->results()->create(['pigeon_id' => $bird->id, 'outcome' => 'home', 'position' => 3, 'speed' => 1284]);
        $second = $race->flights()->create(['name' => 'Race 2', 'type' => 'regular', 'sequence' => 2, 'distance_unit' => 'km', 'flown_on' => '2026-04-12']);
        $second->results()->create(['pigeon_id' => $bird->id, 'outcome' => 'not_home']);
        $race->flights()->create(['name' => 'Race 3', 'type' => 'regular', 'sequence' => 3, 'distance_unit' => 'km']);

        // Another user's race with the same bird id never shows
        $other = User::factory()->create();
        Race::create(['user_id' => $other->id, 'kind' => 'club', 'name' => 'Not mine', 'year' => 2026, 'status' => 'active']);

        $this->actingAs($user)
            ->get(route('pigeons.show', $bird))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('pigeons/Show')
                ->has('races', 1)
                ->where('races.0.name', 'Club season')
                ->where('races.0.kind', 'club')
                ->where('races.0.flown', 2)
                ->where('races.0.clocked', 1)
                ->where('races.0.best', 3)
                ->where('races.0.best_speed', fn ($speed) => (float) $speed === 1284.0)
                ->where('pair.id', $pairing->id)
                ->where('pair.name', 'Pair 3')
                ->where('pair.mate.label', 'Bella')
                ->has('locations', 1)
                ->where('locations.0.name', 'Race loft'));
    }
}
