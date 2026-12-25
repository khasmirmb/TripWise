<?php

namespace App\Http\Controllers;

use App\Models\CargoRate;
use App\Models\Schedules;
use App\Models\Setting;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class SchedulesController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        //
    }

    /**
     * POST: validate a trip search and start a new trip with it.
     * GET (a refresh, or Back): the sailings of the trip already in the session.
     */
    public function search(Request $request)
    {
        if ($request->isMethod('get')) {
            return $this->sailings();
        }

        $inputs = $request->all();
        $today = Carbon::today('Asia/Manila')->toDateString();

        // Dates arrive as Y-m-d from the native date inputs
        $this->validate($request, [
            'type' => 'required|in:One Way,Round Trip',
            'origin' => 'required|string|different:destination|exists:ports,name',
            'destination' => 'required|string|different:origin|exists:ports,name',
            'depart_date' => "required|date_format:Y-m-d|after_or_equal:$today",
            'return_date' => 'nullable|required_if:type,Round Trip|date_format:Y-m-d|after_or_equal:depart_date',
            'passenger' => 'required|integer|min:1|max:' . Setting::get('max_passengers'),
            'cargo' => 'nullable|array',
            'cargo.*' => 'array',
            'cargo.*.quantity' => 'nullable|integer|min:0|max:' . CargoRate::MAX_PER_BOOKING,
            'cargo.*.details' => 'nullable|string|max:120',
            'cargo.*.kg' => CargoRate::KG_RULE,
        ], [], ['cargo.*.quantity' => 'quantity', 'cargo.*.details' => 'plate number or description', 'cargo.*.kg' => 'total weight']);

        // Only what the customer asked for is kept; prices are read when the booking is totalled
        $cargo = CargoRate::selection($request->input('cargo') ?? []);

        // A one-way search must not carry a return leg into the rest of the flow
        $inputs['return_date'] = $inputs['type'] == 'Round Trip' ? $request->input('return_date') : null;

        // Check for existing schedule
        $departureSchedule = Schedules::openOnline()->where('departure_port', $request->input('origin'))
            ->where('arrival_port', $request->input('destination'))
            ->where('departure_date', '>=', $inputs['depart_date'])
            ->first();

        if (!$departureSchedule) {
            // No schedule found, return back with an error
             return redirect()->back()->withInput()->with('error', 'No schedule found for the selected trip.');
        }

        // Check for return schedule only if it's a round trip
        if ($request->input('type') == 'Round Trip') {

            $returnSchedule = Schedules::openOnline()->where('departure_port', $request->input('destination'))
            ->where('arrival_port', $request->input('origin'))
            ->where('departure_date', '>=', $inputs['return_date'])
            ->first();

            if (!$returnSchedule) {
                // No schedule found, return back with an error
                 return redirect()->back()->withInput()->with('error', 'No schedule found for the return trip.');
            }

        }

        // A new search starts a new selection: a return schedule left over from an
        // earlier round-trip search would otherwise be booked without being charged
        session()->forget([
            'dep_sched_id', 'dep_sched_type', 'dep_sched_price',
            'ret_sched_id', 'ret_sched_type', 'ret_sched_price',
            'dep_classes', 'ret_classes', 'dep_total', 'ret_total', 'totalDiscount',
            'depart_date', 'return_date',
        ]);

        session([
            'passenger' => (int) $inputs['passenger'],
            'origin' => $inputs['origin'],
            'trip_type' => $inputs['type'],
            'destination' => $inputs['destination'],
            'cargo' => $cargo,
            'search_dates' => ['depart' => $inputs['depart_date'], 'return' => $inputs['return_date']],
            // Names this trip, so that paying for it twice cannot book it twice (see PaymentController)
            'attempt' => Str::random(40),
        ]);

        return $this->sailings();
    }

    /** The sailings themselves are listed (and kept live) by App\Livewire\SailingPicker. */
    private function sailings()
    {
        if (! session('passenger') || ! session('search_dates')) {
            return redirect()->route('booking.search.show')->with('error', 'Your search has expired. Please search for your trip again.');
        }

        return view('booking.schedule', session()->only(['trip_type', 'origin', 'destination', 'passenger']) + [
            'depart_date' => session('search_dates.depart'),
            'return_date' => session('search_dates.return'),
        ]);
    }

    /** Seat states of the sailings an open booking page shows (Schedules::liveUrl signs the address). */
    public function live(Request $request)
    {
        return response()->json((object) Schedules::live(
            explode(',', (string) $request->query('ids')),
            array_filter(explode(',', (string) $request->query('own'))),
        ))->header('Cache-Control', 'no-store');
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
    public function show(Schedules $schedules)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Schedules $schedules)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Schedules $schedules)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Schedules $schedules)
    {
        //
    }
}
