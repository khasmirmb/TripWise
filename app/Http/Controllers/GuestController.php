<?php

namespace App\Http\Controllers;

use App\Livewire\NextSailings;
use App\Models\Ferries;
use App\Models\Message;
use App\Models\Ports;
use App\Models\Schedules;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class GuestController extends Controller
{
    public function home()
    {
        return view('home', [
            'ports' => Ports::all(),
            'ferries' => Ferries::with('fares')->get(),
            // The next ferry to leave, drawn as the ticket in the hero
            'next' => Schedules::with('ferries.fares')->upcoming()->first(),
            'routes' => $this->routesByFerry(),
        ]);
    }

    /**
     * The crossings each vessel really sails, read from the timetable:
     * [ferry id => one row per direction with its times and how long the crossing takes].
     */
    private function routesByFerry()
    {
        $place = fn ($port) => trim(Str::replaceLast('Port', '', $port));

        return Schedules::upcoming()->reorder()
            ->select('ferry_id', 'departure_port', 'arrival_port', 'departure_time', 'arrival_time')
            ->distinct()->orderBy('departure_time')->toBase()->get()
            ->map(function ($leg) use ($place) {
                $minutes = intdiv(strtotime($leg->arrival_time) - strtotime($leg->departure_time), 60);

                return (object) [
                    'ferry_id' => $leg->ferry_id,
                    'from' => $place($leg->departure_port),
                    'to' => $place($leg->arrival_port),
                    'departs' => date('g:i A', strtotime($leg->departure_time)),
                    'arrives' => date('g:i A', strtotime($leg->arrival_time)),
                    // an arrival "before" the departure is the next morning
                    'crossing' => NextSailings::duration($minutes > 0 ? $minutes : $minutes + 1440),
                ];
            })
            ->groupBy('ferry_id');
    }

    public function contactusIndex()
    {
        return view('contact-us');
    }

    public function messageSubmit(Request $request)
    {
        // Validate the form data
        $request->validate([
            'email' => 'required|email|max:255',
            'subject' => 'required|string|max:255',
            'message' => 'required|string|max:5000',
        ]);

        // The form is public and its route has no throttle: 5 messages per 10 minutes per IP
        $key = 'contact:' . $request->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            return redirect()->back()->withInput()->withErrors(['message' => 'Too many messages sent. Please try again later.']);
        }

        RateLimiter::hit($key, 600);

        $message = new Message();
        $message->email = $request->input('email');
        $message->subject = $request->input('subject');
        $message->message = $request->input('message');
        $message->read = false;
        $message->save();

        // You can also send a response back to the front-end if needed
        return redirect()->back()->with('success', 'Message sent successfully!');
    }

    public function accommodationIndex()
    {
        $ferries = Ferries::with('fares')->get();

        return view('accommodation.accommodation', [
            'ferries' => $ferries,
            'routes' => $this->routesByFerry(),
            'nextSailings' => $ferries->mapWithKeys(fn ($ferry) => [$ferry->id => Schedules::upcoming()->where('ferry_id', $ferry->id)->first()]),
        ]);
    }

    public function bookingGuide()
    {
        return view('guidelines.booking');
    }

    public function rebookingGuide()
    {
        return view('guidelines.rebooking');
    }
}
