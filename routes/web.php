<?php

use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\BloodlineController;
use App\Http\Controllers\ClutchController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\LineageController;
use App\Http\Controllers\LocationController;
use App\Http\Controllers\LoftCheckController;
use App\Http\Controllers\MarketplaceController;
use App\Http\Controllers\MeritSuggestionController;
use App\Http\Controllers\NestYoungstersController;
use App\Http\Controllers\PairingAnalysisController;
use App\Http\Controllers\PairingController;
use App\Http\Controllers\PedigreeAncestorController;
use App\Http\Controllers\PedigreeController;
use App\Http\Controllers\PedigreeCopyController;
use App\Http\Controllers\PedigreeImportController;
use App\Http\Controllers\PigeonController;
use App\Http\Controllers\PigeonMeritController;
use App\Http\Controllers\PlannedPairingController;
use App\Http\Controllers\RaceController;
use App\Http\Controllers\RaceEntryController;
use App\Http\Controllers\RaceFlightController;
use App\Http\Controllers\RaceOrganizerController;
use App\Http\Controllers\RaceWinningController;
use App\Http\Controllers\SalesController;
use App\Http\Middleware\NoIndex;
use App\Models\PaymentAccount;
use App\Models\Plan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', fn () => Inertia::render('Welcome', ['pricing' => Plan::publicPricing()]))
    ->name('home');
Route::get('pricing', fn () => Inertia::render('Pricing', [
    'pricing' => Plan::publicPricing(),
    // How payers can pay, from the accounts shown on the billing page (e.g. "BDO", "GCash", "PayPal")
    'paymentMethods' => PaymentAccount::where('is_active', true)->ordered()->pluck('bank_name')->unique()->values(),
]))
    ->name('pricing');
// Legal pages, public (also the privacy policy URL on the Google OAuth consent screen)
Route::get('privacy', fn () => Inertia::render('legal/Privacy'))
    ->name('privacy');
Route::get('terms', fn () => Inertia::render('legal/Terms'))
    ->name('terms');
// Public marketplace (no auth required)
Route::get('marketplace', [MarketplaceController::class, 'index'])
    ->middleware('throttle:60,1')
    ->name('marketplace.index');
// Sign-up. Fortify's registration feature stays off (config/fortify.php) so these routes own /register and can add
// a honeypot, a rate limit and the terms checkbox.
Route::middleware('guest')->group(function () {
    Route::get('register', [RegisteredUserController::class, 'create'])
        ->name('register');
    Route::post('register', [RegisteredUserController::class, 'store'])
        ->middleware('throttle:5,1')
        ->name('register.store');
});
// Shared pedigree (QR code target); private pedigrees are only visible to their owner or with the share password.
// Kept out of search engines, so a lost bird's pedigree can't be found by searching its ring number.
Route::get('p/{serial}', [PedigreeController::class, 'shared'])
    ->middleware(['throttle:60,1', NoIndex::class])
    ->name('pedigrees.shared');
Route::post('p/{serial}/unlock', [PedigreeController::class, 'unlock'])
    ->middleware(['throttle:10,1,pedigree-unlock', NoIndex::class])
    ->name('pedigrees.unlock');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', [DashboardController::class, 'index'])
        ->name('dashboard');

    // Custom pigeon routes must be defined BEFORE the resource route
    Route::get('pigeons/check-ring-number', [PigeonController::class, 'checkRingNumber'])
        ->name('pigeons.check-ring-number');
    Route::get('pigeons/suggest-ring-number', [PigeonController::class, 'suggestRingNumber'])
        ->name('pigeons.suggest-ring-number');
    // Ring a nest: a hatched clutch's youngsters in one go
    Route::post('pigeons/nest', [NestYoungstersController::class, 'store'])
        ->name('pigeons.nest.store');

    // Importing pedigrees from photos, scans and PDFs of pedigree sheets
    Route::get('pedigree-imports', [PedigreeImportController::class, 'index'])
        ->name('pedigree-imports.index');
    Route::post('pedigree-imports', [PedigreeImportController::class, 'store'])
        ->middleware('throttle:60,1')
        ->name('pedigree-imports.store');
    Route::get('pedigree-imports/match', [PedigreeImportController::class, 'match'])
        ->name('pedigree-imports.match');
    Route::get('pedigree-imports/{import}', [PedigreeImportController::class, 'show'])
        ->name('pedigree-imports.show');
    Route::get('pedigree-imports/{import}/file', [PedigreeImportController::class, 'file'])
        ->name('pedigree-imports.file');
    Route::post('pedigree-imports/{import}/save', [PedigreeImportController::class, 'save'])
        ->name('pedigree-imports.save');
    Route::post('pedigree-imports/{import}/retry', [PedigreeImportController::class, 'retry'])
        ->middleware('throttle:30,1')
        ->name('pedigree-imports.retry');
    Route::delete('pedigree-imports/{import}', [PedigreeImportController::class, 'destroy'])
        ->name('pedigree-imports.destroy');

    Route::resource('pigeons', PigeonController::class);
    Route::patch('pigeons/{pigeon}/status', [PigeonController::class, 'updateStatus'])
        ->name('pigeons.status');
    Route::get('pigeons/{pigeon}/pedigree', [PedigreeController::class, 'show'])
        ->name('pigeons.pedigree');
    Route::get('pigeons/{pigeon}/print-pedigree', [PedigreeController::class, 'print'])
        ->name('pigeons.printPedigree');
    Route::patch('pigeons/{pigeon}/pedigree/visibility', [PedigreeController::class, 'updateVisibility'])
        ->name('pigeons.pedigreeVisibility');
    Route::patch('pedigrees/private', [PedigreeController::class, 'makePrivate'])
        ->name('pedigrees.makePrivate');
    Route::get('pigeons/{pigeon}/pedigree/edit', [PedigreeAncestorController::class, 'edit'])
        ->name('pigeons.editPedigree');
    Route::put('pigeons/{pigeon}/pedigree/ancestors', [PedigreeAncestorController::class, 'update'])
        ->name('pigeons.saveAncestor');
    Route::put('pigeons/{pigeon}/pedigree/notable-relatives', [PedigreeAncestorController::class, 'featureRelatives'])
        ->name('pigeons.featureRelatives');
    Route::delete('pigeons/{pigeon}/pedigree/ancestors', [PedigreeAncestorController::class, 'destroy'])
        ->name('pigeons.removeAncestor');
    // Copying ancestors from another bird's pedigree (Premium)
    Route::middleware('premium:pedigree-copy')->group(function () {
        Route::get('pigeons/{pigeon}/pedigree/copy-sources', [PedigreeCopyController::class, 'sources'])
            ->name('pigeons.pedigreeCopySources');
        Route::get('pigeons/{pigeon}/pedigree/copy-sources/{source}', [PedigreeCopyController::class, 'source'])
            ->name('pigeons.pedigreeCopySource');
        Route::post('pigeons/{pigeon}/pedigree/copy', [PedigreeCopyController::class, 'store'])
            ->name('pigeons.copyPedigree');
    });
    Route::post('pigeons/{pigeon}/merits', [PigeonMeritController::class, 'store'])
        ->name('pigeons.merits.store');
    Route::delete('pigeons/{pigeon}/merits/{merit}', [PigeonMeritController::class, 'destroy'])
        ->name('pigeons.merits.destroy');

    // Merits suggested from race results and offspring
    Route::post('merit-suggestions/accept', [MeritSuggestionController::class, 'accept'])
        ->name('merit-suggestions.accept');
    Route::post('merit-suggestions/dismiss', [MeritSuggestionController::class, 'dismiss'])
        ->name('merit-suggestions.dismiss');

    // Lineage: descendants, siblings and shared descendants of two birds
    Route::get('lineage', [LineageController::class, 'index'])
        ->name('lineage.index');
    Route::get('lineage/search', [LineageController::class, 'search'])
        ->name('lineage.search');

    // Pairing Analysis: relationship, inbreeding and proof of a planned cross, and the breeding plan on the same page
    // (Premium)
    Route::middleware('premium:pairing-analysis')->group(function () {
        Route::get('pairing-analysis', [PairingAnalysisController::class, 'index'])
            ->name('pairing-analysis.index');

        // Breeding plan: pairs saved for next season
        Route::post('planned-pairings', [PlannedPairingController::class, 'store'])
            ->name('planned-pairings.store');
        Route::patch('planned-pairings/{plannedPairing}', [PlannedPairingController::class, 'update'])
            ->name('planned-pairings.update');
        Route::delete('planned-pairings/{plannedPairing}', [PlannedPairingController::class, 'destroy'])
            ->name('planned-pairings.destroy');
    });
    // Its old address (it was called Test Pairing), for bookmarks
    Route::get('test-pairing', fn (Request $request) => redirect()->route('pairing-analysis.index', $request->query()));

    // Bloodlines management API
    Route::get('bloodlines', [BloodlineController::class, 'index'])
        ->name('bloodlines.index');
    Route::get('bloodlines/search', [BloodlineController::class, 'search'])
        ->name('bloodlines.search');
    Route::post('bloodlines', [BloodlineController::class, 'store'])
        ->name('bloodlines.store');
    Route::post('bloodlines/get-or-create', [BloodlineController::class, 'getOrCreate'])
        ->name('bloodlines.get-or-create');
    Route::patch('bloodlines/{bloodline}', [BloodlineController::class, 'update'])
        ->name('bloodlines.update');
    Route::delete('bloodlines/{bloodline}', [BloodlineController::class, 'destroy'])
        ->name('bloodlines.destroy');

    // Loft checks: count the birds after a training toss, find the missing ones, keep the history (Premium)
    Route::middleware('premium:loft-check')->group(function () {
        Route::get('loft-checks', [LoftCheckController::class, 'index'])
            ->name('loft-checks.index');
        Route::get('loft-checks/create', [LoftCheckController::class, 'create'])
            ->name('loft-checks.create');
        Route::post('loft-checks', [LoftCheckController::class, 'store'])
            ->name('loft-checks.store');
        Route::get('loft-checks/{loftCheck}', [LoftCheckController::class, 'show'])
            ->name('loft-checks.show');
        Route::delete('loft-checks/{loftCheck}', [LoftCheckController::class, 'destroy'])
            ->name('loft-checks.destroy');
    });

    // Locations management
    Route::get('locations', [LocationController::class, 'index'])
        ->name('locations.index');
    Route::post('locations', [LocationController::class, 'store'])
        ->name('locations.store');
    Route::get('locations/{location}', [LocationController::class, 'show'])
        ->name('locations.show');
    // Add birds to a location (moving them from wherever they are) or take them off it
    Route::post('locations/{location}/pigeons', [LocationController::class, 'addPigeons'])
        ->name('locations.pigeons.store');
    Route::delete('locations/{location}/pigeons', [LocationController::class, 'removePigeons'])
        ->name('locations.pigeons.destroy');
    Route::patch('locations/{location}', [LocationController::class, 'update'])
        ->name('locations.update');
    Route::delete('locations/{location}', [LocationController::class, 'destroy'])
        ->name('locations.destroy');

    // Pairings management
    Route::resource('pairings', PairingController::class);
    Route::post('pairings/{pairing}/end-session', [PairingController::class, 'endSession'])
        ->name('pairings.end-session');

    // Clutches management (nested under pairings)
    Route::post('pairings/{pairing}/clutches', [ClutchController::class, 'store'])
        ->name('pairings.clutches.store');
    Route::patch('pairings/{pairing}/clutches/{clutch}', [ClutchController::class, 'update'])
        ->name('pairings.clutches.update');
    Route::delete('pairings/{pairing}/clutches/{clutch}', [ClutchController::class, 'destroy'])
        ->name('pairings.clutches.destroy');

    // Sales management (authenticated)
    Route::get('sales', [SalesController::class, 'index'])
        ->name('sales.index');
    Route::post('sales', [SalesController::class, 'store'])
        ->name('sales.store');
    Route::delete('sales/{sale}', [SalesController::class, 'destroy'])
        ->name('sales.destroy');

    // Races: one-loft races, club seasons, derbies and training logs
    Route::get('races', [RaceController::class, 'index'])
        ->name('races.index');
    Route::get('races/create', [RaceController::class, 'create'])
        ->name('races.create');
    Route::post('races', [RaceController::class, 'store'])
        ->name('races.store');
    // "Record a training": a toss today in the training log
    Route::post('races/training', [RaceController::class, 'training'])
        ->name('races.training');

    // Clubs and one-loft organizers
    Route::get('races/organizers', [RaceOrganizerController::class, 'index'])
        ->name('races.organizers.index');
    Route::post('races/organizers', [RaceOrganizerController::class, 'store'])
        ->name('races.organizers.store');
    Route::patch('races/organizers/{organizer}', [RaceOrganizerController::class, 'update'])
        ->name('races.organizers.update');
    Route::delete('races/organizers/{organizer}', [RaceOrganizerController::class, 'destroy'])
        ->name('races.organizers.destroy');

    Route::get('races/{race}', [RaceController::class, 'show'])
        ->name('races.show');
    Route::get('races/{race}/edit', [RaceController::class, 'edit'])
        ->name('races.edit');
    Route::patch('races/{race}', [RaceController::class, 'update'])
        ->name('races.update');
    Route::delete('races/{race}', [RaceController::class, 'destroy'])
        ->name('races.destroy');

    // Nested race routes: each {flight}, {pigeon} and {winning} must belong to the race (404 otherwise)
    Route::scopeBindings()->group(function () {
        // Birds entered and where each one stands
        Route::post('races/{race}/entries', [RaceEntryController::class, 'store'])
            ->name('races.entries.store');
        Route::patch('races/{race}/entries/status', [RaceEntryController::class, 'bulkStatus'])
            ->name('races.entries.status');
        Route::post('races/{race}/entries/snooze', [RaceEntryController::class, 'snooze'])
            ->name('races.entries.snooze');
        Route::patch('races/{race}/entries/{pigeon}', [RaceEntryController::class, 'update'])
            ->name('races.entries.update');
        Route::delete('races/{race}/entries/{pigeon}', [RaceEntryController::class, 'destroy'])
            ->name('races.entries.destroy');

        // Flights (trainings, races, hotspots, finals, laps) and their results
        Route::post('races/{race}/flights', [RaceFlightController::class, 'store'])
            ->name('races.flights.store');
        Route::patch('races/{race}/flights/{flight}', [RaceFlightController::class, 'update'])
            ->name('races.flights.update');
        Route::delete('races/{race}/flights/{flight}', [RaceFlightController::class, 'destroy'])
            ->name('races.flights.destroy');
        Route::get('races/{race}/flights/{flight}/results', [RaceFlightController::class, 'results'])
            ->name('races.flights.results');
        Route::post('races/{race}/flights/{flight}/results', [RaceFlightController::class, 'saveResults'])
            ->name('races.flights.results.store');

        // Prize money and pools
        Route::post('races/{race}/winnings', [RaceWinningController::class, 'store'])
            ->name('races.winnings.store');
        Route::delete('races/{race}/winnings/{winning}', [RaceWinningController::class, 'destroy'])
            ->name('races.winnings.destroy');
    });

    // The old OLR Races and Clubs pages, for bookmarks: a season opens as the race it became, anything else as the
    // races hub
    Route::get('olr-races/{path?}', [RaceController::class, 'legacy'])
        ->where('path', '.*');
    Route::get('clubs/{path?}', [RaceController::class, 'legacy'])
        ->where('path', '.*');
});

require __DIR__.'/settings.php';
require __DIR__.'/storage.php';
require __DIR__.'/account.php';
require __DIR__.'/admin.php';
