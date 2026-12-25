<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Support\Barcode;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class PdfController extends Controller
{
    public function GeneratePDF(Request $request)
    {
        $booking = Booking::with('passengers.seat', 'schedule.ferries', 'payment.bookings', 'contactPerson')
            ->find($request->integer('booking'));
        $reference = $request->input('reference');

        // Ids are sequential, so an id alone proves nothing. Staff need the bookings ability; a guest
        // must have made the booking in this session or know its reference number
        $owned = $booking && (
            Gate::allows('bookings')
            || in_array($booking->id, [session('depart_book_id'), session('return_book_id')])
            || (is_string($reference) && $booking->matchesReference($reference))
        );

        // Older links also name the payment and the contact: they must be this booking's own
        foreach (['payment' => 'payment_id', 'contact' => 'contact_person_id'] as $parameter => $column) {
            $owned = $owned && (! $request->has($parameter) || $request->integer($parameter) === (int) $booking->$column);
        }

        if (! $owned) {
            return response()->view('partials.404', [], 404);
        }

        // Customers get the full ticket in colour; the back office prints the compact one unless it asks for ?copy=full
        $counter = $request->routeIs('admin.generate.pdf');
        $compact = $counter && $request->input('copy') !== 'full';

        $html = view($compact ? 'components.print-ticket' : 'components.generate-pdf', [
            'barcode' => base64_encode(Barcode::svg($booking->reference_number)), // SVG needs neither GD nor Imagick
            'booking' => $booking,
            'payment' => $booking->payment,
            'contactPerson' => $booking->contactPerson,
            'schedule' => $booking->schedule,
            'passengers' => $booking->passengers,
        ])->render();

        $file = config('app.name') . ($booking->status === 'Paid' ? ' ticket ' : ' booking ') . $booking->reference_number . '.pdf';

        $pdf = $this->cutToSize($html, $compact ? 24 : 46);

        // Opens in the browser at the counter, where the next click is Print
        return $counter ? $pdf->stream($file) : $pdf->download($file);
    }

    /**
     * As wide as A4, so it prints at its real size, and only as long as what is on it. DomPDF cannot size a page
     * by its content: a first run on an endless page measures. Longer than one A4 sheet: normal A4 pages.
     * $margin: the view's bottom @page margin, in points.
     */
    private function cutToSize(string $html, int $margin):\Barryvdh\DomPDF\PDF
    {
        [$width, $a4] = [595.28, 841.89];
        $end = $a4;

        Pdf::loadHTML($html)->setPaper([0, 0, $width, 14000])->setCallbacks([['event' => 'end_frame', 'f' => function ($frame) use (&$end) {
            if ($frame->get_node()->nodeName === 'body') {
                $end = $frame->get_position('y') + $frame->get_margin_height();
            }
        }]])->render();

        return Pdf::loadHTML($html)->setPaper([0, 0, $width, min($a4, ceil($end) + $margin + 1)]);
    }
}
