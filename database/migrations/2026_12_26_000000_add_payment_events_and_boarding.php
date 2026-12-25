<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Every gateway payment ever applied. The unique id is what makes a replayed webhook harmless.
        Schema::create('payment_events', function (Blueprint $table) {
            $table->id();
            $table->string('gateway_payment_id')->unique();
            $table->foreignId('payment_id')->nullable()->constrained('payments')->nullOnDelete(); // money received stays on record
            $table->string('type'); // 'booking' or 'rebook'
            $table->decimal('amount', 10, 2);
            $table->string('problem')->nullable(); // why this money is to be refunded
            $table->timestamps();
        });

        // Set when the passenger is let on board, so one ticket cannot be scanned in twice
        Schema::table('passengers', function (Blueprint $table) {
            $table->timestamp('boarded_at')->nullable();
        });

        // Set when the vehicle or cargo line is put on the deck
        Schema::table('booking_cargo', function (Blueprint $table) {
            $table->timestamp('loaded_at')->nullable();
        });

        // The decks an administrator drew for this ferry (the shape is described in App\Models\Ferries)
        Schema::table('ferries', function (Blueprint $table) {
            $table->json('decks')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ferries', function (Blueprint $table) {
            $table->dropColumn('decks');
        });

        Schema::table('booking_cargo', function (Blueprint $table) {
            $table->dropColumn('loaded_at');
        });

        Schema::table('passengers', function (Blueprint $table) {
            $table->dropColumn('boarded_at');
        });

        Schema::dropIfExists('payment_events');
    }
};
