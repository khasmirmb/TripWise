<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One passenger's claim to a discounted fare. The text read from the ID is never stored.
        Schema::create('discount_checks', function (Blueprint $table) {
            $table->id();
            // Who uploaded it and for which passenger of the form, until there is a booking to tie it to
            $table->string('visitor', 40)->nullable();
            $table->unsignedSmallInteger('place')->nullable();
            // The passenger on the first leg; the same person on the return leg is found by name
            $table->foreignId('passenger_id')->nullable()->constrained('passengers')->nullOnDelete();
            $table->string('first_name');
            $table->string('last_name');
            $table->string('type'); // a key of Passenger::discounts()
            $table->string('state'); // see App\Models\DiscountCheck
            $table->string('path')->nullable(); // on the private disk; empty once the picture is deleted
            $table->boolean('kind_seen')->default(false); // the scan saw words of the right kind of ID
            $table->decimal('amount', 10, 2)->default(0); // what the discount takes off, both legs, as promised when booking
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('decided_name')->nullable(); // stays when the account is deleted
            $table->timestamp('decided_at')->nullable();
            $table->string('reason')->nullable();
            $table->timestamps();

            $table->index(['visitor', 'place']);
            $table->index('state');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('discount_checks');
    }
};
