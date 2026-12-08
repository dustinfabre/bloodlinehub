<?php

namespace Tests\Feature;

use App\Models\Clutch;
use App\Models\Pairing;
use App\Models\Pigeon;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BreedingBoardTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
    }

    public function test_the_board_puts_the_nests_that_need_the_user_first(): void
    {
        $today = Carbon::today();

        $this->pair('A empty');
        $this->pair('B sitting', ['eggs_laid_date' => $today->copy()->subDays(9)]);
        $hatch = $this->pair('C hatch due', ['eggs_laid_date' => $today->copy()->subDays(18)]);
        $ring = $this->pair('D ring', ['eggs_laid_date' => $today->copy()->subDays(24), 'hatched_date' => $today->copy()->subDays(6)]);
        $clear = $this->pair('E overdue', ['eggs_laid_date' => $today->copy()->subDays(25)]);
        $this->pair('F feeding', ['eggs_laid_date' => $today->copy()->subDays(20), 'hatched_date' => $today->copy()->subDays(2)]);
        $this->pair('G ended', [], 'inactive');

        $this->actingAs($this->user)
            ->get(route('pairings.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('pairings/Index')
                ->where('today', $today->toDateString())
                ->has('pairings.data', 6)
                ->where('pairings.data.0.id', $hatch->id)
                ->where('pairings.data.0.nest.task', 'hatch')
                ->where('pairings.data.0.nest.day', 18)
                ->where('pairings.data.1.id', $ring->id)
                ->where('pairings.data.1.nest.task', 'ring')
                ->where('pairings.data.2.id', $clear->id)
                ->where('pairings.data.2.nest.task', 'clear')
                ->where('pairings.data.3.pair_name', 'F feeding')
                ->where('pairings.data.3.nest.stage', 'feeding')
                ->where('pairings.data.3.nest.task', null)
                ->where('pairings.data.4.pair_name', 'B sitting')
                ->where('pairings.data.5.pair_name', 'A empty')
                ->where('pairings.data.5.nest.stage', 'empty')
                ->where('pairings.data.5.rounds', 0)
                ->where('stageCounts', [
                    'together' => 6,
                    'needs' => 3,
                    'sitting' => 3,
                    'feeding' => 2,
                    'empty' => 1,
                    'ended' => 1,
                ]));
    }

    public function test_a_stage_chip_narrows_the_board(): void
    {
        $today = Carbon::today();
        $this->pair('Empty one');
        $this->pair('Sitting one', ['eggs_laid_date' => $today->copy()->subDays(3)]);
        $this->pair('Due one', ['eggs_laid_date' => $today->copy()->subDays(17)]);

        $this->actingAs($this->user)
            ->get(route('pairings.index', ['stage' => 'sitting']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('pairings.data', 2)
                ->where('pairings.data.0.pair_name', 'Due one')
                ->where('filters.stage', 'sitting')
                ->where('stageCounts.together', 3));

        $this->actingAs($this->user)
            ->get(route('pairings.index', ['stage' => 'empty']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('pairings.data', 1)
                ->where('pairings.data.0.pair_name', 'Empty one'));

        $this->actingAs($this->user)
            ->get(route('pairings.index', ['stage' => 'needs']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('pairings.data', 1)
                ->where('pairings.data.0.pair_name', 'Due one'));

        // An unknown stage shows the whole board
        $this->actingAs($this->user)
            ->get(route('pairings.index', ['stage' => 'nonsense']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('pairings.data', 3)
                ->where('filters.stage', null));
    }

    public function test_search_finds_a_pair_by_its_name_or_its_birds(): void
    {
        $box = $this->pair('Box 12');
        $other = $this->pair('Box 3');
        $other->sire->update(['ring_number' => '22-03309']);

        $this->actingAs($this->user)
            ->get(route('pairings.index', ['search' => 'box 12']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('pairings.data', 1)
                ->where('pairings.data.0.id', $box->id));

        $this->actingAs($this->user)
            ->get(route('pairings.index', ['search' => '03309']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('pairings.data', 1)
                ->where('pairings.data.0.id', $other->id));
    }

    public function test_eggs_laid_from_the_board_can_be_undone_and_stays_on_the_board(): void
    {
        $pairing = $this->pair('Box 1');
        $board = route('pairings.index');

        $this->actingAs($this->user)
            ->from($board)
            ->post(route('pairings.clutches.store', $pairing), [
                'eggs_laid_date' => Carbon::today()->toDateString(),
                'return_to' => 'back',
            ])
            ->assertRedirect($board);

        $clutch = $pairing->clutches()->sole();

        // Under "Empty" the pair is off the board now, but Undo can still find its new clutch
        $this->actingAs($this->user)
            ->get(route('pairings.index', ['stage' => 'empty']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('pairings.data', 0)
                ->where("latestClutches.{$pairing->id}", $clutch->id));

        $this->actingAs($this->user)
            ->from($board)
            ->delete(route('pairings.clutches.destroy', [$pairing, $clutch]), ['return_to' => 'back'])
            ->assertRedirect($board);

        $this->assertSame(0, $pairing->clutches()->count());

        // Without return_to, deleting still goes to the pair
        $again = Clutch::create(['pairing_id' => $pairing->id, 'clutch_number' => 1, 'status' => 'pending']);
        $this->actingAs($this->user)
            ->delete(route('pairings.clutches.destroy', [$pairing, $again]))
            ->assertRedirect(route('pairings.show', $pairing));
    }

    public function test_the_pair_page_shows_its_nest_while_the_pair_is_together(): void
    {
        $today = Carbon::today();
        $pairing = $this->pair('Box 4', ['eggs_laid_date' => $today->copy()->subDays(24), 'hatched_date' => $today->copy()->subDays(6)]);

        $this->actingAs($this->user)
            ->get(route('pairings.show', $pairing))
            ->assertInertia(fn (Assert $page) => $page
                ->component('pairings/Show')
                ->where('today', $today->toDateString())
                ->where('nest.stage', 'feeding')
                ->where('nest.day', 6)
                ->where('nest.task', 'ring')
                ->where('nest.clutch.id', $pairing->clutches()->sole()->id));

        $ended = $this->pair('Old pair', ['eggs_laid_date' => $today->copy()->subDays(5)], 'inactive');

        $this->actingAs($this->user)
            ->get(route('pairings.show', $ended))
            ->assertInertia(fn (Assert $page) => $page->where('nest', null));
    }

    private function pair(string $name, ?array $clutch = [], string $status = 'active'): Pairing
    {
        $pairing = Pairing::create([
            'user_id' => $this->user->id,
            'sire_id' => Pigeon::create(['user_id' => $this->user->id, 'gender' => 'male', 'status' => 'breeding'])->id,
            'dam_id' => Pigeon::create(['user_id' => $this->user->id, 'gender' => 'female', 'status' => 'breeding'])->id,
            'pair_name' => $name,
            'status' => $status,
            'started_at' => now(),
            'ended_at' => $status === 'inactive' ? now() : null,
        ]);

        if ($clutch) {
            Clutch::create(['pairing_id' => $pairing->id, 'clutch_number' => 1, 'status' => 'pending', ...$clutch]);
        }

        return $pairing->load('sire', 'dam');
    }
}
