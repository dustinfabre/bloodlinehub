<?php

namespace Tests\Feature;

use App\Models\Clutch;
use App\Models\LoftCheck;
use App\Models\Pairing;
use App\Models\Pigeon;
use App\Models\PigeonStatusChange;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page()
    {
        $response = $this->get(route('dashboard'));
        $response->assertRedirect(route('login'));
    }

    public function test_authenticated_users_can_visit_the_dashboard()
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard')
                ->where('needsYou', [])
                ->where('loft.total', 0)
                ->where('season.pairs', 0)
                ->where('lastCheck', null)
                ->where('recentPigeons', []));
    }

    public function test_home_lists_the_nests_that_need_the_user_in_order(): void
    {
        $user = User::factory()->create();
        $today = Carbon::today();

        $this->pairWithClutch($user, 'Pair 1', ['eggs_laid_date' => $today->copy()->subDays(5)]);
        $hatch = $this->pairWithClutch($user, 'Pair 2', ['eggs_laid_date' => $today->copy()->subDays(18)]);
        $clear = $this->pairWithClutch($user, 'Pair 3', ['eggs_laid_date' => $today->copy()->subDays(23)]);
        $ring = $this->pairWithClutch($user, 'Pair 4', [
            'eggs_laid_date' => $today->copy()->subDays(24),
            'hatched_date' => $today->copy()->subDays(6),
        ]);
        $wean = $this->pairWithClutch($user, 'Pair 5', [
            'eggs_laid_date' => $today->copy()->subDays(48),
            'hatched_date' => $today->copy()->subDays(30),
        ]);
        Pigeon::create(['user_id' => $user->id, 'name' => 'Youngster', 'status' => 'stock', 'clutch_id' => $wean->latestClutch->id]);
        $this->pairWithClutch($user, 'Pair 6', [
            'eggs_laid_date' => $today->copy()->subDays(60),
            'hatched_date' => $today->copy()->subDays(42),
            'status' => 'successful',
        ]);

        // Someone else's nest never shows
        $this->pairWithClutch(User::factory()->create(), 'Not mine', ['eggs_laid_date' => $today->copy()->subDays(18)]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard')
                ->has('needsYou', 4)
                ->where('needsYou.0.type', 'hatch')
                ->where('needsYou.0.pairing.id', $hatch->id)
                ->where('needsYou.0.pairing.name', 'Pair 2')
                ->where('needsYou.0.day', 18)
                ->where('needsYou.0.clutch.id', $hatch->latestClutch->id)
                ->where('needsYou.1.type', 'ring')
                ->where('needsYou.1.pairing.id', $ring->id)
                ->where('needsYou.1.ringed', 0)
                ->where('needsYou.2.type', 'clear')
                ->where('needsYou.2.pairing.id', $clear->id)
                ->where('needsYou.3.type', 'wean')
                ->where('needsYou.3.pairing.id', $wean->id)
                ->where('needsYou.3.ringed', 1)
                ->where('season.pairs', 6)
                ->where('season.sitting', 3)
                ->where('season.feeding', 2)
                ->where('season.empty', 1)
                ->where('season.youngsters', 1));
    }

    public function test_home_counts_the_loft_and_flags_birds_gone_missing_lately(): void
    {
        $user = User::factory()->create();
        $bird = fn (array $attributes) => Pigeon::create(['user_id' => $user->id, 'status' => 'stock', ...$attributes]);

        $bird(['gender' => 'male', 'status' => 'racing']);
        $bird(['gender' => 'male', 'status' => 'racing']);
        $bird(['gender' => 'female', 'status' => 'breeding']);
        $bird(['gender' => null]);
        $bird(['gender' => 'female', 'status' => 'deceased']);

        $lately = $bird(['ring_number' => '26-06530', 'gender' => 'male', 'status' => 'missing']);
        PigeonStatusChange::create(['pigeon_id' => $lately->id, 'from_status' => 'racing', 'to_status' => 'missing', 'changed_at' => now()->subDays(3)]);
        $longAgo = $bird(['ring_number' => '24-01111', 'status' => 'missing']);
        PigeonStatusChange::create(['pigeon_id' => $longAgo->id, 'from_status' => 'racing', 'to_status' => 'missing', 'changed_at' => now()->subDays(40)]);

        LoftCheck::create([
            'user_id' => $user->id, 'label' => 'Young bird section', 'scope' => [],
            'expected_count' => 44, 'present_count' => 41, 'missing_count' => 3, 'unchecked_count' => 0, 'returned_count' => 0,
        ]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('loft.total', 4)
                ->where('loft.statuses.racing', 2)
                ->where('loft.statuses.breeding', 1)
                ->where('loft.statuses.stock', 1)
                ->where('loft.statuses.injured', 0)
                ->where('loft.missing', 2)
                ->where('loft.cocks', 2)
                ->where('loft.hens', 1)
                ->where('loft.unsexed', 1)
                ->has('needsYou', 1)
                ->where('needsYou.0.type', 'birds_missing')
                ->where('needsYou.0.count', 1)
                ->where('needsYou.0.pigeons.0.label', '26-06530')
                ->where('lastCheck.label', 'Young bird section')
                ->where('lastCheck.present_count', 41)
                ->has('recentPigeons', 5)
                ->has('recentPigeons.0', fn (Assert $pigeon) => $pigeon
                    ->where('id', $longAgo->id)
                    ->hasAll(['name', 'ring_number', 'bloodline', 'color', 'sire', 'dam', 'notes', 'status', 'created_at'])
                    ->etc()));
    }

    public function test_a_clutch_change_from_home_returns_to_home(): void
    {
        $user = User::factory()->create();
        $pairing = $this->pairWithClutch($user, 'Pair 2', ['eggs_laid_date' => Carbon::today()->subDays(18)]);
        $clutch = $pairing->latestClutch;

        $this->actingAs($user)
            ->from(route('dashboard'))
            ->patch(route('pairings.clutches.update', [$pairing, $clutch]), [
                'eggs_laid_date' => $clutch->eggs_laid_date->toDateString(),
                'hatched_date' => Carbon::today()->toDateString(),
                'status' => 'pending',
                'return_to' => 'back',
            ])
            ->assertRedirect(route('dashboard'));

        $this->assertSame(Carbon::today()->toDateString(), $clutch->fresh()->hatched_date->toDateString());

        // Without return_to it still goes to the pair
        $this->actingAs($user)
            ->from(route('dashboard'))
            ->patch(route('pairings.clutches.update', [$pairing, $clutch]), [
                'eggs_laid_date' => $clutch->eggs_laid_date->toDateString(),
                'status' => 'unsuccessful',
            ])
            ->assertRedirect(route('pairings.show', $pairing));
    }

    private function pairWithClutch(User $user, string $name, array $clutch): Pairing
    {
        $pairing = Pairing::create([
            'user_id' => $user->id,
            'sire_id' => Pigeon::create(['user_id' => $user->id, 'gender' => 'male', 'status' => 'breeding'])->id,
            'dam_id' => Pigeon::create(['user_id' => $user->id, 'gender' => 'female', 'status' => 'breeding'])->id,
            'pair_name' => $name,
            'status' => 'active',
        ]);

        Clutch::create(['pairing_id' => $pairing->id, 'clutch_number' => 1, 'status' => 'pending', ...$clutch]);

        return $pairing->load('latestClutch');
    }
}
