<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One shape for every kind of race (one-loft, club season, derby, training log): a race has entered birds, a list of
 * flights, and a result per bird per flight. Replaces the parallel OLR and club tables.
 */
return new class extends Migration
{
    /**
     * Disable transaction for Neon.tech pooling compatibility.
     */
    public $withinTransaction = false;

    public function up(): void
    {
        // Clubs and one-loft race organizers
        Schema::create('race_organizers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 16); // App\Enums\OrganizerKind
            $table->string('name');
            $table->string('location')->nullable();
            $table->string('country')->nullable();
            $table->string('website')->nullable();
            $table->text('description')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'kind']);
        });

        Schema::create('races', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('race_organizer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 16); // App\Enums\RaceKind
            $table->string('name');
            $table->unsignedSmallInteger('year')->nullable();
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->string('status', 16)->default('active'); // active, completed, cancelled
            // Birds in the whole race (one-loft), for "12th of 1,840" when a flight has no count of its own
            $table->unsignedInteger('field_size')->nullable();
            $table->decimal('entry_fee', 12, 2)->nullable();
            // Offer to mark birds missing (after 2 days not home, or no result in 2 flights in a row)
            $table->boolean('suggest_missing')->default(true);
            $table->text('notes')->nullable();
            // The OLR or club season this race was copied from ("olr_season:12"), so old links still open it
            $table->string('legacy_key', 32)->nullable();
            $table->timestamps();

            $table->index(['user_id', 'kind', 'status']);
        });

        // Trainings, races, hotspots, finals and derby laps
        Schema::create('race_flights', function (Blueprint $table) {
            $table->id();
            $table->foreignId('race_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('sequence')->default(0);
            $table->string('type', 16)->default('regular'); // App\Enums\RaceType
            $table->string('name');
            $table->date('flown_on')->nullable();
            $table->string('release_point')->nullable();
            $table->decimal('distance', 10, 2)->nullable();
            $table->string('distance_unit', 4)->default('km');
            $table->time('release_time')->nullable();
            $table->unsignedInteger('birds_released')->nullable();
            $table->string('weather')->nullable();
            $table->string('wind')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['race_id', 'sequence']);
        });

        Schema::create('race_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('race_id')->constrained()->cascadeOnDelete();
            $table->foreignId('pigeon_id')->constrained()->cascadeOnDelete();
            $table->string('entry_number')->nullable();
            $table->string('status', 16)->default('flying'); // App\Enums\RaceEntryStatus
            $table->date('status_on')->nullable();
            $table->string('status_note')->nullable();
            // "Still waiting" on a bird not home: don't offer to mark it missing again before this day
            $table->date('missing_snoozed_until')->nullable();
            $table->unsignedInteger('overall_position')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['race_id', 'pigeon_id']);
        });

        // A bird in a flight: basketed (no outcome yet), home, late or not home
        Schema::create('race_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('race_flight_id')->constrained()->cascadeOnDelete();
            $table->foreignId('pigeon_id')->constrained()->cascadeOnDelete();
            $table->string('outcome', 16)->nullable(); // App\Enums\FlightOutcome; null: basketed, no result yet
            // Place in the published result ("12" of 1,840)
            $table->unsignedInteger('position')->nullable();
            // Order among your own birds (1 = first home), when you clock them yourself
            $table->unsignedSmallInteger('home_order')->nullable();
            $table->time('arrival_time')->nullable();
            // The day a late bird came home
            $table->date('arrived_on')->nullable();
            $table->decimal('speed', 12, 4)->nullable(); // m/min
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['race_flight_id', 'pigeon_id']);
        });

        // Prize money and pool winnings
        Schema::create('race_winnings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('race_id')->constrained()->cascadeOnDelete();
            $table->foreignId('race_flight_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('pigeon_id')->constrained()->cascadeOnDelete();
            $table->string('label')->nullable();
            $table->unsignedInteger('place')->nullable();
            $table->decimal('amount', 12, 2);
            $table->timestamps();

            $table->index(['race_id', 'pigeon_id']);
        });

        // A one-loft organizer's loft, where entered birds are placed
        Schema::table('locations', function (Blueprint $table) {
            $table->foreignId('race_organizer_id')->nullable()->after('olr_race_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('locations', function (Blueprint $table) {
            $table->dropForeign(['race_organizer_id']);
            $table->dropColumn('race_organizer_id');
        });

        Schema::dropIfExists('race_winnings');
        Schema::dropIfExists('race_results');
        Schema::dropIfExists('race_entries');
        Schema::dropIfExists('race_flights');
        Schema::dropIfExists('races');
        Schema::dropIfExists('race_organizers');
    }
};
