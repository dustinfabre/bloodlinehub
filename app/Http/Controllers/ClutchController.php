<?php

namespace App\Http\Controllers;

use App\Models\Clutch;
use App\Models\Pairing;
use App\Models\Pigeon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ClutchController extends Controller
{
    /**
     * Store a newly created clutch in storage.
     */
    public function store(Request $request, Pairing $pairing)
    {
        $this->ensureOwner($request, $pairing);

        $validated = $request->validate([
            'eggs_laid_date' => ['nullable', 'date'],
            'hatched_date' => ['nullable', 'date', 'after_or_equal:eggs_laid_date'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'is_fostered' => ['boolean'],
            'biological_pairing_id' => ['nullable', Rule::exists('pairings', 'id')->where('user_id', $request->user()->id)],
        ]);

        // Calculate next clutch number
        $nextClutchNumber = $pairing->clutches()->max('clutch_number') + 1;

        $clutch = $pairing->clutches()->create([
            'clutch_number' => $nextClutchNumber,
            'eggs_laid_date' => $validated['eggs_laid_date'] ?? null,
            'hatched_date' => $validated['hatched_date'] ?? null,
            'status' => 'pending',
            'notes' => $validated['notes'] ?? null,
            'is_fostered' => $validated['is_fostered'] ?? false,
            'biological_pairing_id' => !empty($validated['biological_pairing_id']) ? $validated['biological_pairing_id'] : null,
        ]);

        // Update pairing's current clutch number
        $pairing->update(['current_clutch_number' => $nextClutchNumber]);

        return $this->redirectAfterSave($request, $pairing)
            ->with('success', 'Clutch added successfully.');
    }

    /**
     * Update the specified clutch in storage.
     */
    public function update(Request $request, Pairing $pairing, Clutch $clutch)
    {
        $this->ensureOwner($request, $pairing);

        // Ensure clutch belongs to this pairing
        if ($clutch->pairing_id !== $pairing->id) {
            abort(404);
        }

        $validated = $request->validate([
            'eggs_laid_date' => ['nullable', 'date'],
            'hatched_date' => ['nullable', 'date', 'after_or_equal:eggs_laid_date'],
            'status' => ['required', 'in:pending,successful,unsuccessful'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'is_fostered' => ['boolean'],
            'biological_pairing_id' => ['nullable', Rule::exists('pairings', 'id')->where('user_id', $request->user()->id)],
            'success_location_id' => [
                'nullable',
                'integer',
                \Illuminate\Validation\Rule::exists('locations', 'id')
                    ->where(fn ($q) => $q->where('user_id', $request->user()->id)),
            ],
        ]);

        // Convert empty string to null
        if (isset($validated['biological_pairing_id']) && empty($validated['biological_pairing_id'])) {
            $validated['biological_pairing_id'] = null;
        }
        if (isset($validated['success_location_id']) && $validated['success_location_id'] === '') {
            $validated['success_location_id'] = null;
        }

        $previousStatus = $clutch->status;
        $clutch->update($validated);

        // When clutch becomes successful, update existing offspring location
        if ($validated['status'] === 'successful' && $previousStatus !== 'successful') {
            $successLocationId = $validated['success_location_id'] ?? null;
            if ($successLocationId) {
                Pigeon::where('clutch_id', $clutch->id)
                    ->update(['location_id' => $successLocationId]);
            }
        }

        return $this->redirectAfterSave($request, $pairing)
            ->with('success', 'Clutch updated successfully.');
    }

    /**
     * Remove the specified clutch from storage.
     */
    public function destroy(Request $request, Pairing $pairing, Clutch $clutch)
    {
        $this->ensureOwner($request, $pairing);

        // Ensure clutch belongs to this pairing
        if ($clutch->pairing_id !== $pairing->id) {
            abort(404);
        }

        // Cannot delete if there are offspring associated
        if ($clutch->offspring()->count() > 0) {
            return $this->redirectAfterSave($request, $pairing)
                ->with('error', 'Cannot delete clutch with offspring records.');
        }

        $clutch->delete();

        return $this->redirectAfterSave($request, $pairing)
            ->with('success', 'Clutch deleted successfully.');
    }

    /**
     * Back to the pair, or with return_to=back to the page the change was made on (Home, the breeding board), so a
     * quick "Hatched today" or "Mark clear" keeps the user where they were.
     */
    private function redirectAfterSave(Request $request, Pairing $pairing): RedirectResponse
    {
        return $request->input('return_to') === 'back'
            ? back()
            : redirect()->route('pairings.show', $pairing);
    }

    /**
     * Clutches belong to the user through their pairing.
     */
    private function ensureOwner(Request $request, Pairing $pairing): void
    {
        abort_unless($pairing->user_id === $request->user()?->id, 404);
    }
}
