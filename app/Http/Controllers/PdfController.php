<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\ContactPerson;
use App\Models\Passenger;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Auth;
use Barryvdh\DomPDF\Facade\Pdf;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

class PdfController extends Controller
{
    public function GeneratePDF(Request $request)
    {
        // Retrieve the data from the request's query parameters
        $booking_id = $request->input('booking');
        $reference = $request->input('reference');

        $booking = Booking::where('id', $booking_id)->first();

        // Ids are sequential, so an id alone proves nothing. Signed-in admins come through
        // their own route; a guest must have made the booking in this session or know its
        // reference number (the proof the manage-booking pages ask for)
        $owned = $booking && (
            Auth::check()
            || in_array($booking->id, [session('depart_book_id'), session('return_book_id')])
            || (is_string($reference) && hash_equals($booking->reference_number, $reference))
        );

        if (!$owned) {
            return view('partials.404');
        }

        $booking_id = $booking->id;

        // Read from the booking: the payment and contact ids in the URL could point at
        // another customer's records
        $payment = $booking->payment;

        $contactPerson = $booking->contactPerson;

        $passengers = Passenger::with('seat')->where('booking_id', $booking_id)->get();

        $schedule = Booking::join('schedules', 'bookings.schedule_id', '=', 'schedules.id')
        ->join('ferries', 'schedules.ferry_id', '=', 'ferries.id')
        ->select('bookings.*', 'schedules.*', 'ferries.*')
        ->where('bookings.id', $booking_id)
        ->first();

        $qrcode = base64_encode(QrCode::format('svg')->size(100)->errorCorrection('H')->generate($booking->reference_number));

        $data = [
            'title' => 'TripWise',
            'qrcode' => $qrcode
        ];

        $pdf = Pdf::loadView('components.generate-pdf', compact(
            'data',
            'payment',
            'contactPerson',
            'booking',
            'schedule',
            'passengers'
        ));
        return $pdf->download('TripWise E-Ticket.pdf');
    }
}