<?php

namespace Tests\Feature;

use App\Models\Location;
use App\Models\Pigeon;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LocationSectionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_section_shows_its_cocks_hens_and_unsexed_birds_in_the_loft(): void
    {
        $user = User::factory()->create();
        $race = Location::create(['user_id' => $user->id, 'name' => 'Race loft', 'type' => 'manual']);
        Location::create(['user_id' => $user->id, 'name' => 'Empty loft', 'type' => 'manual']);

        $bird = fn (array $attributes) => Pigeon::create(['user_id' => $user->id, 'status' => 'racing', ...$attributes]);
        $bird(['ring_number' => '26-1', 'gender' => 'male', 'location_id' => $race->id]);
        $bird(['ring_number' => '26-2', 'gender' => 'male', 'location_id' => $race->id]);
        $bird(['ring_number' => '26-3', 'gender' => 'female', 'location_id' => $race->id, 'status' => 'stock']);
        $bird(['ring_number' => '26-4', 'gender' => '', 'location_id' => $race->id]);
        // Gone birds don't count; birds in no section are their own group
        $bird(['ring_number' => '26-5', 'gender' => 'male', 'location_id' => $race->id, 'status' => 'deceased']);
        $bird(['ring_number' => '26-6', 'gender' => 'female']);

        // Someone else's birds never show
        Pigeon::create(['user_id' => User::factory()->create()->id, 'ring_number' => 'X', 'status' => 'racing', 'location_id' => $race->id]);

        $this->actingAs($user)
            ->get(route('locations.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('locations/Index')
                ->has('locations', 2)
                ->where("counts.{$race->id}.in_loft", 4)
                ->where("counts.{$race->id}.cocks", 2)
                ->where("counts.{$race->id}.hens", 1)
                ->where("counts.{$race->id}.unsexed", 1)
                ->where("counts.{$race->id}.statuses", ['racing' => 3, 'stock' => 1])
                ->where('counts.none.in_loft', 1)
                // The birds load only when a section is opened
                ->missing('birds')
                ->reloadOnly('birds', fn (Assert $reload) => $reload
                    ->has("birds.{$race->id}", 4)
                    ->where("birds.{$race->id}.0.ring_number", '26-1')
                    ->where('birds.none.0.ring_number', '26-6')));
    }
}
