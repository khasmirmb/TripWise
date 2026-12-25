<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // table => [index name => columns]; each one serves a query the app runs today
    const INDEXES = [
        'schedules' => [
            'schedules_status_departure_index' => ['schedule_status', 'departure_date', 'departure_time'], // Schedules::scopeUpcoming
            'schedules_departure_index' => ['departure_date', 'departure_time'], // day boards, cargo deck, vessel clash check
            'schedules_arrival_index' => ['arrival_port', 'arrival_date'], // PortsTable, renaming or deleting a port
            'schedules_number_index' => ['schedule_number'], // the "is this number free" check, up to 120 times a form
        ],
        'bookings' => [
            'bookings_created_at_index' => ['created_at'], // BookingsTable order, Dashboard counts
            'bookings_status_created_index' => ['status', 'created_at'], // status filter, unpaid holds
        ],
        'payments' => [
            'payments_status_date_index' => ['payment_status', 'payment_date'], // Dashboard and PaymentsTable totals, ExpireBookings
            'payments_paymongo_id_index' => ['paymongo_id'], // PaymentGateway::settle, while it holds locks
        ],
        'passengers' => [
            'passengers_last_name_birthdate_index' => ['last_name', 'birthdate'], // PassengersTable trips per person
        ],
        'seats' => [
            'seats_schedule_status_class_index' => ['schedule_id', 'seat_status', 'class'], // Schedules::seatsLeft, answered from the index alone
        ],
        'contact_persons' => [
            'contact_persons_email_index' => ['email'], // MessagesInbox: the sender's bookings
        ],
        'messages' => [
            'messages_read_created_index' => ['read', 'created_at'], // unread badge on every back-office page
            'messages_email_index' => ['email'], // MessagesInbox: other messages of the sender
        ],
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $table => $indexes) {
            Schema::table($table, function (Blueprint $blueprint) use ($indexes) {
                foreach ($indexes as $name => $columns) {
                    $blueprint->index($columns, $name);
                }
            });
        }
    }

    public function down(): void
    {
        // The foreign key on seats.schedule_id stays backed by the unique (schedule_id, seat_number) index
        foreach (self::INDEXES as $table => $indexes) {
            Schema::table($table, function (Blueprint $blueprint) use ($indexes) {
                foreach (array_keys($indexes) as $name) {
                    $blueprint->dropIndex($name);
                }
            });
        }
    }
};
