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

        // Retrieve session variables
        $trip_type = session('trip_type');
        $origin = session('origin');
        $destination = session('destination');
        $passenger = session('passenger');

        $dep_sched_id = session('dep_sched_id');
        $dep_sched_type = session('dep_sched_type');
        $dep_sched_price = session('dep_sched_price');

        $ret_sched_id = session('ret_sched_id');
        $ret_sched_type = session('ret_sched_type');
        $ret_sched_price = session('ret_sched_price');

        // The dates come from the selected schedules, not from the form: the payment
        // page charges the return leg only when return_date is set
        $depSchedule = Schedules::find($dep_sched_id);
        $retSchedule = Schedules::find($ret_sched_id);

        $depart_date = $depSchedule ? date("j F Y", strtotime($depSchedule->departure_date)) : null;
        $return_date = $retSchedule ? date("j F Y", strtotime($retSchedule->departure_date)) : null;

        session([
            'depart_date' => $depart_date,
            'return_date' => $return_date,
        ]);

        if($depart_date){

            return view('booking.passenger', compact(
                'trip_type',
                'origin',
                'destination',
                'depart_date',
                'return_date',
                'passenger',
                'dep_sched_id',
                'dep_sched_type',
                'dep_sched_price',
                'ret_sched_id',
                'ret_sched_type',
                'ret_sched_price'
            ));
            
        } else {
            return view('partials.404');
        }
    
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
