<?php

namespace App\Http\Controllers;

use App\Enums\OrganizerKind;
use App\Models\Race;
use App\Models\RaceOrganizer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Clubs and one-loft race organizers.
 */
class RaceOrganizerController extends Controller
{
    public function index(Request $request): Response
    {
        $organizers = RaceOrganizer::where('user_id', $request->user()->id)
            ->withCount('races')
            ->with(['races' => fn ($query) => $query->orderByDesc('starts_on')->orderByDesc('id')->select('id', 'race_organizer_id', 'kind', 'name', 'status')])
            ->orderBy('name')
            ->get();

        return Inertia::render('races/Organizers', [
            'organizers' => $organizers->map(fn (RaceOrganizer $organizer) => [
                ...$organizer->only(['id', 'name', 'location', 'country', 'website', 'description', 'races_count']),
                'kind' => $organizer->kind->value,
                'races' => $organizer->races->map(fn (Race $race) => $race->only(['id', 'kind', 'name', 'status'])),
            ]),
            'kinds' => OrganizerKind::options(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->normalizeWebsite($request);

        $organizer = RaceOrganizer::create([
            ...$request->validate($this->rules(true)),
            'user_id' => $request->user()->id,
        ]);

        // A one-loft organizer's loft, where entered birds are placed
        $organizer->loftLocation();

        return back()->with('success', "{$organizer->kind->label()} added.");
    }

    public function update(Request $request, RaceOrganizer $organizer): RedirectResponse
    {
        abort_if($organizer->user_id !== $request->user()->id, 403);

        $this->normalizeWebsite($request);

        $organizer->update($request->validate($this->rules(false)));
        $organizer->renameLoft();

        return back()->with('success', "{$organizer->kind->label()} updated.");
    }

    /**
     * Its races stay, without an organizer. Its loft location stays too, for the birds still there.
     */
    public function destroy(Request $request, RaceOrganizer $organizer): RedirectResponse
    {
        abort_if($organizer->user_id !== $request->user()->id, 403);

        $organizer->delete();

        return back()->with('success', "{$organizer->kind->label()} deleted.");
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(bool $creating): array
    {
        return [
            ...$creating ? ['kind' => ['required', Rule::enum(OrganizerKind::class)]] : [],
            'name' => ['required', 'string', 'max:255'],
            'location' => ['nullable', 'string', 'max:255'],
            'country' => ['nullable', 'string', 'max:255'],
            'website' => ['nullable', 'string', 'max:255', 'url:http,https'],
            'description' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
