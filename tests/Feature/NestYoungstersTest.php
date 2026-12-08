<?php

namespace Tests\Feature;

use App\Http\Controllers\NestYoungstersController;
use App\Models\Bloodline;
use App\Models\Clutch;
use App\Models\Location;
use App\Models\Pairing;
use App\Models\Pigeon;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class NestYoungstersTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
    }

    public function test_youngsters_of_a_nest_get_its_parents_hatch_date_and_bloodlines(): void
    {
        $janssen = Bloodline::create(['user_id' => $this->user->id, 'name' => 'Janssen']);
        $vandenabeele = Bloodline::create(['user_id' => $this->user->id, 'name' => 'Vandenabeele']);
        $sion = Bloodline::create(['user_id' => $this->user->id, 'name' => 'Sion']);

        $pairing = $this->pair('Box 4');
        $pairing->sire->bloodlines()->sync([$vandenabeele->id => ['is_primary' => false], $janssen->id => ['is_primary' => true]]);
        $pairing->dam->bloodlines()->sync([$janssen->id => ['is_primary' => true], $sion->id => ['is_primary' => false]]);
        $clutch = $this->clutch($pairing, ['hatched_date' => '2026-11-20']);
        $loft = Location::create(['user_id' => $this->user->id, 'name' => 'Young bird loft', 'type' => 'manual']);

        $this->actingAs($this->user)
            ->post(route('pigeons.nest.store'), [
                'clutch_id' => $clutch->id,
                'youngsters' => [
                    ['ring_number' => '26-06561', 'gender' => 'male'],
                    ['ring_number' => '26-06562', 'gender' => null],
                ],
                'location_id' => $loft->id,
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('pairings.show', $pairing))
            ->assertSessionHas('success', '2 youngsters of Box 4 ringed.');

        $youngsters = Pigeon::where('clutch_id', $clutch->id)->orderBy('ring_number')->with('bloodlines')->get();

        $this->assertSame(['26-06561', '26-06562'], $youngsters->pluck('ring_number')->all());
        $this->assertSame(['male', null], $youngsters->pluck('gender')->all());

        foreach ($youngsters as $youngster) {
            $this->assertSame($this->user->id, $youngster->user_id);
            $this->assertSame($pairing->sire_id, $youngster->sire_id);
            $this->assertSame($pairing->dam_id, $youngster->dam_id);
            $this->assertSame('2026-11-20', $youngster->hatch_date->toDateString());
            $this->assertSame($loft->id, $youngster->location_id);
            $this->assertSame('stock', $youngster->status);
            // The sire's main line first, each line once
            $this->assertSame('Janssen', $youngster->bloodline);
            $this->assertSame(['Janssen', 'Vandenabeele', 'Sion'], $youngster->bloodlines->sortByDesc('pivot.is_primary')->pluck('name')->values()->all());
            $this->assertSame(['Janssen'], $youngster->bloodlines->where('pivot.is_primary', true)->pluck('name')->values()->all());
        }
    }

    public function test_fostered_eggs_get_their_biological_parents(): void
    {
        $fosters = $this->pair('Fosters');
        $real = $this->pair('Real parents');
        $clutch = $this->clutch($fosters, [
            'is_fostered' => true,
            'biological_pairing_id' => $real->id,
        ]);

        $this->actingAs($this->user)
            ->post(route('pigeons.nest.store'), [
                'clutch_id' => $clutch->id,
                'youngsters' => [['ring_number' => 'be-26-100']],
                'next' => true,
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('pigeons.create', ['mode' => 'nest']));

        $youngster = Pigeon::where('ring_number', 'BE-26-100')->sole();
        $this->assertSame($real->sire_id, $youngster->sire_id);
        $this->assertSame($real->dam_id, $youngster->dam_id);
        $this->assertSame($clutch->id, $youngster->clutch_id);
    }

    public function test_rings_must_be_given_and_differ(): void
    {
        $clutch = $this->clutch($this->pair('Box 1'));

        $this->actingAs($this->user)
            ->post(route('pigeons.nest.store'), [
                'clutch_id' => $clutch->id,
                'youngsters' => [
                    ['ring_number' => '26-1'],
                    ['ring_number' => '26-1'],
                    ['ring_number' => ''],
                ],
            ])
            ->assertSessionHasErrors(['youngsters.0.ring_number', 'youngsters.1.ring_number', 'youngsters.2.ring_number']);

        $this->assertSame(0, Pigeon::whereNotNull('clutch_id')->count());
    }

    public function test_another_users_nest_or_section_cannot_be_used(): void
    {
        $other = User::factory()->create();
        $theirs = Pairing::create([
            'user_id' => $other->id,
            'sire_id' => Pigeon::create(['user_id' => $other->id, 'gender' => 'male', 'status' => 'breeding'])->id,
            'dam_id' => Pigeon::create(['user_id' => $other->id, 'gender' => 'female', 'status' => 'breeding'])->id,
            'status' => 'active',
        ]);

        $this->actingAs($this->user)
            ->post(route('pigeons.nest.store'), [
                'clutch_id' => $this->clutch($theirs)->id,
                'youngsters' => [['ring_number' => '26-9']],
            ])
            ->assertNotFound();

        $theirLoft = Location::create(['user_id' => $other->id, 'name' => 'Theirs', 'type' => 'manual']);

        $this->actingAs($this->user)
            ->post(route('pigeons.nest.store'), [
                'clutch_id' => $this->clutch($this->pair('Mine'))->id,
                'youngsters' => [['ring_number' => '26-9']],
                'location_id' => $theirLoft->id,
            ])
            ->assertSessionHasErrors('location_id');

        $this->assertSame(0, Pigeon::where('ring_number', '26-9')->count());
    }

    public function test_the_add_page_offers_hatched_nests_and_the_next_ring(): void
    {
        $open = $this->clutch($this->pair('Open'), ['hatched_date' => now()->subDays(6)->toDateString()]);
        $this->clutch($this->pair('Still sitting'));
        $this->clutch($this->pair('Weaned'), ['hatched_date' => now()->subDays(40)->toDateString(), 'status' => 'successful']);
        Pigeon::create(['user_id' => $this->user->id, 'ring_number' => '26-06560', 'status' => 'stock']);

        $this->actingAs($this->user)
            ->get(route('pigeons.create', ['mode' => 'nest']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('pigeons/Create')
                ->where('mode', 'nest')
                ->where('nextRing', '26-06561')
                ->has('nests', 1)
                ->where('nests.0.clutch_id', $open->id)
                ->where('nests.0.name', 'Open')
                ->where('nests.0.ringed', 0));
    }

    public function test_save_and_add_next_returns_to_a_fresh_form_with_the_next_ring(): void
    {
        $this->actingAs($this->user)
            ->post(route('pigeons.store'), [
                'ring_number' => '26-06509',
                'status' => 'stock',
                'add_next' => 1,
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('pigeons.create', ['ring_number' => '26-06510']));

        $this->actingAs($this->user)
            ->get(route('pigeons.create', ['ring_number' => '26-06510']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('mode', 'one')
                ->where('prefill.ring_number', '26-06510'));
    }

    public function test_rings_count_up_keeping_their_zeros(): void
    {
        $this->assertSame('26-06561', NestYoungstersController::increment('26-06560'));
        $this->assertSame('BE-2026-0100', NestYoungstersController::increment('BE-2026-0099'));
        $this->assertSame('26-100A', NestYoungstersController::increment('26-099A'));
        $this->assertNull(NestYoungstersController::increment('PERSO'));
        $this->assertNull(NestYoungstersController::increment(null));
    }

    private function pair(string $name): Pairing
    {
        return Pairing::create([
            'user_id' => $this->user->id,
            'sire_id' => Pigeon::create(['user_id' => $this->user->id, 'gender' => 'male', 'status' => 'breeding'])->id,
            'dam_id' => Pigeon::create(['user_id' => $this->user->id, 'gender' => 'female', 'status' => 'breeding'])->id,
            'pair_name' => $name,
            'status' => 'active',
        ])->load('sire', 'dam');
    }

    private function clutch(Pairing $pairing, array $attributes = []): Clutch
    {
        return Clutch::create([
            'pairing_id' => $pairing->id,
            'clutch_number' => 1,
            'status' => 'pending',
            'eggs_laid_date' => now()->subDays(25)->toDateString(),
            ...$attributes,
        ]);
    }
}
