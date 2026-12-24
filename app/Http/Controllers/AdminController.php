<?php

namespace App\Http\Controllers;

use App\Models\Accommodation;
use App\Models\Booking;
use App\Models\CargoRate;
use App\Models\City;
use App\Models\ContactPerson;
use App\Models\Fee;
use App\Models\Ferries;
use App\Models\Message;
use App\Models\Passenger;
use App\Models\Payment;
use App\Models\Ports;
use App\Models\Schedules;
use App\Models\Social;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminController extends Controller
{
    /**
     * Display the list of users staff.
     */
    public function staffIndex()
    {
        // The list itself is the users-table Livewire component (live search, pagination)
        return view('admin.users.index', ['role' => 'staff']);
    }

    /**
     * Display the list of users admin.
     */
    public function adminIndex()
    {
        return view('admin.users.index', ['role' => 'admin']);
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
     * Display the list of bookings.
    */
    public function settingIndex()
    {
        $fee = Fee::firstOrNew();

        $socials = Social::all()->pluck('url', 'name')->toArray();

        $accommodations = Accommodation::all();

        // null until the cargo migration has been run: the view then leaves the section out
        $cargoRates = CargoRate::ready() ? CargoRate::orderByDesc('category')->orderBy('price')->get() : null;

        return view('admin.settings.setting', compact('fee', 'accommodations', 'socials', 'cargoRates'));
    }


    /**
     * Display the list of payment.
    */
    public function paymentIndex()
    {
        // Records are Livewire tables shared with the staff pages
        return view('admin.records.index', ['scope' => 'admin', 'table' => 'payments-table']);
    }

    /**
     * Display the list of passenger.
    */
    public function passengerIndex()
    {
        return view('admin.records.index', ['scope' => 'admin', 'table' => 'passengers-table']);
    }

    /**
     * Display the list of contact person.
    */
    public function contactIndex()
    {
        return view('admin.records.index', ['scope' => 'admin', 'table' => 'contacts-table']);
    }

}