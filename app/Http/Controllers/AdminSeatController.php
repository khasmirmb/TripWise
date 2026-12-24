<?php

namespace App\Http\Controllers;

use App\Models\Fares;
use App\Models\Ferries;
use App\Models\Schedules;
use App\Models\Seat;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminSeatController extends Controller
{
    public function seatList($scheduleId)
    {
        // Retrieve the schedule by ID
        $schedules = Schedules::find($scheduleId);

        // Check if the schedule exists
        if (!$schedules) {
            return redirect()->back()->with('error', 'No schedule was found.');
        }

        // The fares are the classes a seat can be moved to in the edit dialog
        $fares = Fares::where('ferry_id', $schedules->ferry_id)->get();

        // The seats themselves are loaded (and kept live) by the ScheduleSeats Livewire component
        return view('admin.schedules.seats.seat', compact('schedules', 'fares'));
    }

    public function seatDeleteAll($scheduleId)
    {
        // Retrieve the schedule by ID
        $schedules = Schedules::find($scheduleId);
    
        // Check if the schedule exists
        if (!$schedules) {
            return redirect()->back()->with('error', 'No schedule was found.');
        }
    
        // Check if there are booked seats for the schedule
        // (a seat a passenger still points to counts as booked whatever its status says: passengers.seat_id is a restricted FK)
        $bookedSeatsCount = Seat::where('schedule_id', $scheduleId)
            ->where(function ($query) {
                $query->where('seat_status', 'booked')->orHas('passengers');
            })
            ->count();
    
        if ($bookedSeatsCount > 0) {
            return redirect()->back()->with('error', 'Cannot delete seats. There are booked seats for the schedule.');
        }
    
        // Delete all seats with the specified schedule_id
        Seat::where('schedule_id', $scheduleId)->delete();
    
        return redirect()->back()->with('success', 'All seats for the schedule have been deleted.');
    }

    public function createAllSeats($scheduleId)
    {
        // Retrieve the schedule by ID
        $schedules = Schedules::find($scheduleId);

        // Check if the schedule exists
        if (!$schedules) {
            return redirect()->back()->with('error', 'No schedule was found.');
        }
        
        $seatCount = Seat::where('schedule_id', $scheduleId)->count();

        if($seatCount >= $schedules->ferries->capacity){
            return redirect()->back()->with('error', 'Max capacity already reached!');
        }

        // Get the ferry_id from the schedule
        $ferryId = $schedules->ferry_id;

        $seatsToInsert = [];

        $fares = $schedules->ferries->fares;

        foreach ($fares as $fare) {
            // Only the seats still missing for this class, otherwise a partly filled schedule goes over capacity
            $existingSeats = Seat::where('schedule_id', $scheduleId)->where('class', $fare->type)->count();
            $missingSeats = $fare->seats - $existingSeats;

            // Retrieve the last seat for the current class and schedule
            $lastSeat = Seat::where('schedule_id', $scheduleId)
                ->where('class', $fare->type)
                ->orderBy('id', 'desc')
                ->first();
    
            // If there is a last seat, extract the seat number and continue from the next one
            if ($lastSeat) {
                $lastSeatNumber = $lastSeat->seat_number;
                // Seat numbers can be edited by hand, fall back when the last one is not like "E12"
                if (preg_match('/([A-Za-z]+)(\d+)/', $lastSeatNumber, $matches)) {
                    $prefix = $matches[1];
                    $lastNumber = (int)$matches[2];
                } else {
                    $prefix = $fare->type[0];
                    $lastNumber = $existingSeats;
                }
    
                // Continue the loop from the next seat number
                for ($i = 1; $i <= $missingSeats; $i++) {
                    $nextSeatNumber = $prefix . ($lastNumber + $i);
                    $seatsToInsert[] = [
                        'ferry_id' => $ferryId,
                        'schedule_id' => $scheduleId,
                        'seat_number' => $nextSeatNumber,
                        'class' => $fare->type,
                        'seat_status' => 'available',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                }
            } else {
                // If no last seat, start from the beginning
                for ($i = 1; $i <= $fare->seats; $i++) {
                    $seatsToInsert[] = [
                        'ferry_id' => $ferryId,
                        'schedule_id' => $scheduleId,
                        'seat_number' => $fare->type[0] . $i,
                        'class' => $fare->type,
                        'seat_status' => 'available',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                }
            }
        }

        // Save seat to the database by batch processing
        Seat::insert($seatsToInsert);

        // Pass the seats and schedule to the view
        return redirect()->back()->with('success', 'Seat added successfully');
    }

    public function editSeat(Request $request, $seatId)
    {
        // Find the seat by ID
        $seat = Seat::find($seatId);

        // Check if the seat exists
        if (!$seat) {
            return redirect()->back()->with('error', 'Seat not found.');
        }

        // Validate the form data
        $request->validate([
            // (schedule_id, seat_number) is a unique index: a duplicate must fail here, not in the database
            'seat_number' => ['required', 'string', 'max:255', Rule::unique('seats', 'seat_number')->where('schedule_id', $seat->schedule_id)->ignore($seat->id)],
            'class' => 'required|string|max:255',
            'seat_status' => 'required|string|in:available,booked',
        ], [
            'seat_number.unique' => 'Another seat of this schedule already has that number.',
        ]);

        // Freeing a seat a passenger still holds would let it be booked twice
        if ($request->input('seat_status') == 'available' && $seat->passengers()->exists()) {
            return redirect()->back()->with('error', 'Cannot set the seat as available. A passenger is assigned to it.');
        }

        // Update seat attributes
        $seat->seat_number = $request->input('seat_number');
        $seat->class = $request->input('class');
        $seat->seat_status = $request->input('seat_status');

        // Save the changes
        $seat->save();

        return redirect()->back()->with('success', 'Seat updated successfully');
    }

}
