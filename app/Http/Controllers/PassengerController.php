<?php

namespace App\Http\Controllers;

use App\Models\Passenger;
use App\Models\Schedules;
use Illuminate\Http\Request;

class PassengerController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        //
    }

    /**
     * Shows the input contact and passenger page and collect all data and error handling
     */
    public function input(Request $request)
    {
        if (! session('passenger')) {
            return redirect()->route('booking.search.show')->with('error', 'Your booking session has expired. Please search for your trip again.');
        }

        $trip = Schedules::chosen();

        if (is_string($trip)) {
            return redirect()->route('booking.schedule.show')->with('error', $trip);
        }

        // Dates and fares come from the chosen sailings as they are now, not from the form
        session([
            'depart_date' => $trip['dep']->departsAt()->format('j F Y'),
            'return_date' => isset($trip['ret']) ? $trip['ret']->departsAt()->format('j F Y') : null,
            'dep_sched_price' => $trip['dep']->fare->price,
            'ret_sched_price' => $trip['ret']->fare->price ?? null,
        ]);

        return view('booking.passenger', array_merge(
            ['ret_sched_id' => null, 'ret_sched_type' => null, 'riders' => array_map(fn ($sailing) => $sailing->riders, array_values($trip))],
            session()->only([
                'trip_type', 'origin', 'destination', 'depart_date', 'return_date', 'passenger',
                'dep_sched_id', 'dep_sched_type', 'dep_sched_price',
                'ret_sched_id', 'ret_sched_type', 'ret_sched_price',
            ])
        ));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        //
    }

    /**
     * Display the specified resource.
     */
    public function show(Passenger $passenger)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Passenger $passenger)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Passenger $passenger)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Passenger $passenger)
    {
        //
    }
}
