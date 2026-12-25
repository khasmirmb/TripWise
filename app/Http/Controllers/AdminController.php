<?php

namespace App\Http\Controllers;

use App\Models\Accommodation;
use App\Models\Booking;
use App\Models\CargoRate;
use App\Models\City;
use App\Models\ContactPerson;
use App\Models\Fares;
use App\Models\Fee;
use App\Models\Ferries;
use App\Models\Message;
use App\Models\Passenger;
use App\Models\Payment;
use App\Models\Ports;
use App\Models\Schedules;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminController extends Controller
{
    /**
     * Display the team: every account, grouped by role.
     */
    public function userIndex()
    {
        // The list itself is the users-table Livewire component (search, role filter)
        return view('admin.users.index');
    }

    /**
     * Display the list of ferries.
     */
    public function ferryIndex()
    {
        // The list itself is the FerriesTable Livewire component
        return view('admin.ferries.ferry');
    }

    /**
     * Display the list of ports.
    */
    public function portIndex()
    {
        // The list itself is the PortsTable Livewire component; the cities fill the add/edit dialogs
        $cities = City::orderBy('city', 'asc')->get();

        return view('admin.ports.port', compact('cities'));
    }

    /**
     * Display the list of schedules.
    */
    public function scheduleIndex()
    {
        // The list itself is the SchedulesTable Livewire component
        return view('admin.schedules.schedule');
    }

    /**
     * Display the list of bookings.
    */
    public function bookingIndex()
    {
        // The rows come from the BookingsTable Livewire component
        return view('admin.bookings.booking');
    }

    /**
     * Display the list of messages.
    */
    public function messageIndex()
    {
        // The inbox is the messages-inbox Livewire component
        return view('admin.messages.message');
    }

    /**
     * Logo, fees, rates, seat classes and social links. $socials comes from the view composer.
     */
    public function settingIndex()
    {
        return view('admin.settings.setting', [
            'fee' => Fee::firstOrNew(),
            'accommodations' => Accommodation::orderBy('acc_type')->get(),
            // Where each class is sold, by its name
            'fares' => Fares::with('ferries')->orderBy('price')->get()->groupBy('type'),
            // null until the cargo migration has been run: the view then leaves the section out
            'cargoRates' => CargoRate::ready() ? CargoRate::orderBy('price')->get()->groupBy('category') : null,
        ]);
    }


    /**
     * Display the list of payment.
    */
    public function paymentIndex()
    {
        // Opens at the counter; a link with the ledger's own filters, or a role that takes no money, gets the ledger
        $counter = request()->user()->can('collect')
            && (request()->filled('collect') || request()->user()->cannot('payments') || ! request()->hasAny(['tab', 'status', 'method', 'month', 'from', 'to', 'search']));

        return view('admin.records.payment', ['table' => $counter ? 'till' : 'payments-table']);
    }

    /**
     * Display the list of passenger.
    */
    public function passengerIndex()
    {
        return view('admin.records.index', ['table' => 'passengers-table']);
    }

    /**
     * Display the list of contact person.
    */
    public function contactIndex()
    {
        return view('admin.records.index', ['table' => 'contacts-table']);
    }

}