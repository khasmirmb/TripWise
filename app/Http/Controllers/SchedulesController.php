<?php

namespace App\Http\Controllers;

use App\Models\CargoRate;
use App\Models\Schedules;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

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
     * Display a listing of the resource.
     */
    public function search(Request $request)
    {
        $inputs = $request->all();
        
        // Dates arrive as Y-m-d from the native date inputs
        $this->validate($request, [
            'type' => 'required|in:One Way,Round Trip',
            'origin' => 'required|different:destination|exists:ports,name',
            'destination' => 'required|different:origin|exists:ports,name',
            'depart_date' => 'required|date_format:Y-m-d|after_or_equal:today',
            'return_date' => 'nullable|required_if:type,Round Trip|date_format:Y-m-d|after_or_equal:depart_date',
            'passenger' => 'required|integer|max:20|min:1',
            'cargo' => 'nullable|array',
            'cargo.*' => 'array',
            'cargo.*.quantity' => 'nullable|integer|min:0|max:' . CargoRate::MAX_PER_RATE,
            'cargo.*.details' => 'nullable|string|max:120',
        ], [], ['cargo.*.quantity' => 'quantity', 'cargo.*.details' => 'plate number or description']);

        $cargo = $this->cargo($request);

        // A one-way search must not carry a return leg into the rest of the flow
        $inputs['return_date'] = $inputs['type'] == 'Round Trip' ? $request->input('return_date') : null;

        // Check for existing schedule
        $departureSchedule = Schedules::where('departure_port', $request->input('origin'))
            ->where('arrival_port', $request->input('destination'))
            ->where('departure_date', '>=', $inputs['depart_date'])
            ->first();

        if (!$departureSchedule) {
            // No schedule found, return back with an error
             return redirect()->back()->withInput()->with('error', 'No schedule found for the selected trip.');
        }

        // Check for return schedule only if it's a round trip
        if ($request->input('type') == 'Round Trip') {

            $returnSchedule = Schedules::where('departure_port', $request->input('destination'))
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
            'dep_total', 'ret_total', 'totalDiscount',
            'depart_date', 'return_date',
        ]);

        session([
            'passenger' => $inputs['passenger'],
            'origin' => $inputs['origin'],
            'trip_type' => $inputs['type'],
            'destination' => $inputs['destination'],
            'cargo' => $cargo,
        ]);
    
        // The sailings themselves are listed (and kept live) by App\Livewire\SailingPicker
        return view('booking.schedule', [
            'trip_type' => $inputs['type'],
            'origin' => $inputs['origin'],
            'destination' => $inputs['destination'],
            'depart_date' => $inputs['depart_date'],
            'return_date' => $inputs['return_date'],
            'passenger' => $inputs['passenger'],
        ]);
    }

    /**
     * The vehicles and cargo picked on the search form, as [rate id => [quantity, details]].
     * Only what the customer asked for is kept here; prices are read when the booking is totalled.
     */
    private function cargo(Request $request): array
    {
        $picked = collect($request->input('cargo', []))->filter(fn ($line) => ($line['quantity'] ?? 0) > 0);

        if ($picked->isEmpty() || ! CargoRate::ready()) {
            return [];
        }

        $rates = CargoRate::where('is_active', true)->findMany($picked->keys());
        $errors = [];

        if ($rates->count() !== $picked->count()) {
            $errors['cargo'] = 'One of the selected vehicle or cargo options is no longer offered.';
        } elseif ($picked->sum('quantity') > CargoRate::MAX_PER_BOOKING) {
            $errors['cargo'] = 'A booking can carry at most ' . CargoRate::MAX_PER_BOOKING . ' vehicles and cargo items in total.';
        }

        foreach ($rates->where('category', 'vehicle') as $rate) {
            if (blank($picked[$rate->id]['details'] ?? null)) {
                $errors["cargo.{$rate->id}.details"] = "Enter the plate number for: {$rate->name}.";
            }
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return $picked->map(fn ($line) => ['quantity' => (int) $line['quantity'], 'details' => $line['details'] ?? null])->all();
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
