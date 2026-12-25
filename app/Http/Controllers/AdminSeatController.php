<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Schedules;
use App\Models\Seat;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AdminSeatController extends Controller
{
    // The seats themselves are loaded (and kept live) by the ScheduleSeats Livewire component
    public function seatList($scheduleId)
    {
        return view('admin.schedules.seats.seat', ['schedule' => Schedules::findOrFail($scheduleId)]);
    }

    /**
     * Seats that are not free to touch: marked booked, or still pointed at by a passenger whatever
     * their status says (passengers.seat_id is a restricted foreign key).
     */
    public static function taken(Schedules $schedule)
    {
        return $schedule->seats()->where(fn ($query) => $query->where('seat_status', 'booked')->orHas('passengers'));
    }

    /**
     * Create the seats a sailing is missing, up to what each fare of its vessel sells, and return how many.
     * Numbered like "E12"; a number already in use on the sailing is skipped, so two classes may share a letter.
     */
    public static function fillSeats(Schedules $schedule): int
    {
        $existing = $schedule->seats()->get(['class', 'seat_number']);
        $used = $existing->pluck('seat_number')->map('strtoupper')->flip()->all();
        $rows = [];

        foreach ($schedule->ferries->fares as $fare) {
            $prefix = mb_strtoupper(mb_substr($fare->type, 0, 1));
            $missing = $fare->seats - $existing->where('class', $fare->type)->count();

            for ($n = 1; $missing > 0; $n++) {
                if (isset($used[$prefix . $n])) {
                    continue;
                }

                $used[$prefix . $n] = true;
                $missing--;
                $rows[] = [
                    'ferry_id' => $schedule->ferry_id,
                    'schedule_id' => $schedule->id,
                    'seat_number' => $prefix . $n,
                    'class' => $fare->type,
                    'seat_status' => 'available',
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }
        }

        // Chunked to stay under the database's bound-parameter limit
        foreach (array_chunk($rows, 100) as $chunk) {
            Seat::insert($chunk);
        }

        return count($rows);
    }

    public function seatDeleteAll($scheduleId)
    {
        [$key, $message] = DB::transaction(function () use ($scheduleId) {
            $schedule = Schedules::lockForUpdate()->findOrFail($scheduleId);

            if ($taken = self::taken($schedule)->count()) {
                return ['error', "Seats not deleted: $taken " . str('seat')->plural($taken) . ' on this sailing ' . ($taken === 1 ? 'is' : 'are') . ' taken.'];
            }

            // Passengers who paid but have not chosen a seat yet would find none to choose
            if ($bookings = Booking::holding()->where('schedule_id', $schedule->id)->count()) {
                return ['error', "Seats not deleted: $bookings " . str('booking')->plural($bookings) . ' still need seats on this sailing.'];
            }

            $deleted = $schedule->seats()->delete();

            return ['success', "$deleted seats deleted."];
        });

        return redirect()->back()->with($key, $message);
    }

    public function createAllSeats($scheduleId)
    {
        [$key, $message] = DB::transaction(function () use ($scheduleId) {
            // The lock makes a double click wait, find nothing missing and add nothing
            $schedule = Schedules::lockForUpdate()->findOrFail($scheduleId);

            if ($taken = self::taken($schedule)->count()) {
                return ['error', "Seats not added: $taken " . str('seat')->plural($taken) . ' on this sailing ' . ($taken === 1 ? 'is' : 'are') . ' already taken.'];
            }

            $added = self::fillSeats($schedule);

            return $added
                ? ['success', "$added seats added."]
                : ['error', 'Nothing to add: this sailing already has every seat its fares sell.'];
        });

        return redirect()->back()->with($key, $message);
    }

    /**
     * Renumber a free seat, take it off sale (booked without a passenger) or put it back.
     * Its class is fixed: seats sold per class are counted from the fare, so moving one would oversell the other.
     */
    public function editSeat(Request $request, $seatId)
    {
        [$key, $message] = DB::transaction(function () use ($request, $seatId) {
            $schedule = Schedules::lockForUpdate()->findOrFail(Seat::findOrFail($seatId)->schedule_id);
            // Locked after the sailing, so a passenger claiming this seat right now is seen below
            $seat = Seat::lockForUpdate()->findOrFail($seatId);

            $data = $request->validate([
                'seat_number' => ['sometimes', 'required', 'alpha_num', 'max:6', Rule::unique('seats', 'seat_number')->where('schedule_id', $seat->schedule_id)->ignore($seat->id)],
                'class' => ['sometimes', Rule::in([$seat->class])],
                'seat_status' => 'sometimes|required|in:available,booked',
            ], [
                'seat_number.unique' => 'Another seat on this sailing already has that number.',
                'class.in' => "A seat's class comes from the vessel's fares and cannot be changed here.",
            ]);

            if ($seat->passengers()->exists()) {
                return ['error', "Seat {$seat->seat_number} belongs to a passenger. Move them from their booking first."];
            }

            $blocking = ($data['seat_status'] ?? null) === 'booked' && $seat->seat_status !== 'booked';

            // Someone who paid but has not chosen a seat yet must still find one
            if ($blocking && (Schedules::seatsLeft(collect([$schedule->load('ferries.fares')]))[$schedule->id][$seat->class] ?? 0) < 1) {
                return ['error', "Every {$seat->class} seat left is already sold, so seat {$seat->seat_number} has to stay on sale."];
            }

            $seat->update(\Illuminate\Support\Arr::only($data, ['seat_number', 'seat_status']));

            return ['success', match ($data['seat_status'] ?? null) {
                'booked' => "Seat {$seat->seat_number} is off sale.",
                'available' => "Seat {$seat->seat_number} is on sale.",
                default => "Seat renamed to {$seat->seat_number}.",
            }];
        });

        return redirect()->back()->with($key, $message);
    }
}
