<?php

namespace App\Http\Controllers;

use App\Models\Race;
use App\Models\RaceWinning;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Prize money and pools won by a race's birds.
 */
class RaceWinningController extends Controller
{
    public function store(Request $request, Race $race): RedirectResponse
    {
        abort_if($race->user_id !== $request->user()->id, 403);

        $validated = $request->validate([
            'pigeon_id' => ['required', 'integer', Rule::exists('race_entries', 'pigeon_id')->where('race_id', $race->id)],
            'race_flight_id' => ['nullable', 'integer', Rule::exists('race_flights', 'id')->where('race_id', $race->id)],
            'label' => ['nullable', 'string', 'max:255'],
            'place' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'amount' => ['required', 'numeric', 'min:0', 'max:100000000'],
        ], [
            'pigeon_id.exists' => 'Pick a bird entered in this race.',
        ]);

        $race->winnings()->create($validated);

        return back()->with('success', 'Win added.');
    }

    public function destroy(Request $request, Race $race, RaceWinning $winning): RedirectResponse
    {
        abort_if($race->user_id !== $request->user()->id, 403);

        $winning->delete();

        return back()->with('success', 'Win removed.');
    }
}
