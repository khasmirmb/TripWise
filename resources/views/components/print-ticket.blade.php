{{-- The compact ticket for the counter: black ink only and small, to save paper. The customer's own copy is generate-pdf.
     DomPDF: tables only (no flex or grid), images as inline SVG --}}
@php require resource_path('views/components/ticket-setup.php'); @endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ config('app.name') }} {{ $title }}</title>
    <style>
        @page { margin: 24pt 30pt; } /* PdfController cuts the page to the length of this */
        /* Not `*`: that would reset the page margins too */
        body, p, h2, td, th { margin: 0; padding: 0; }
        body { font-family: Helvetica, Arial, sans-serif; font-size: 8pt; line-height: 1.25; color: #000; }
        table { width: 100%; border-collapse: collapse; }
        td, th { vertical-align: top; text-align: left; }
        .strong { font-weight: bold; }
        .foot { margin-top: 8pt; font-size: 7pt; }

        .brand { font-size: 13pt; font-weight: bold; line-height: 16pt; }
        .title { font-size: 10pt; font-weight: bold; line-height: 16pt; text-align: right; }
        .reference { font-family: Courier, monospace; font-size: 9pt; font-weight: bold; }

        /* One strip per passenger, to cut apart: the trip on the left, the barcode on the right */
        .pass { margin-top: 6pt; border: 1pt solid #000; page-break-inside: avoid; }
        .pass .main { padding: 6pt 9pt; }
        .pass .stub { width: 218pt; padding: 7pt 2pt 5pt; border-left: 1pt dashed #000; text-align: center; }

        .route { font-size: 11pt; font-weight: bold; line-height: 13pt; }
        .when { font-size: 9pt; }
        .facts { margin: 4pt 0 3pt; border-top: .5pt solid #000; border-bottom: .5pt solid #000; }
        .facts td { padding: 2.5pt 6pt 2.5pt 0; font-size: 7pt; }
        .facts .value { font-size: 9.5pt; font-weight: bold; line-height: 11pt; }

        .notice { margin: 8pt 0; padding: 8pt 10pt; border: 2pt solid #000; }
        .notice .title { font-size: 13pt; text-align: left; }
        .notice .text { font-size: 9.5pt; }

        h2 { margin: 9pt 0 1pt; font-size: 9pt; }
        .list th { padding: 2pt 6pt 2pt 0; font-size: 7pt; font-weight: normal; border-bottom: .75pt solid #000; }
        .list td { padding: 2pt 6pt 2pt 0; border-bottom: .25pt solid #000; }
        .list .last { padding-right: 0; text-align: right; }
        .money { white-space: nowrap; }
        .list .total td { font-weight: bold; border-bottom: 0; }
        .keep { page-break-inside: avoid; }
    </style>
</head>
<body>
    <table>
        <tr>
            <td class="brand">{{ config('app.name') }}</td>
            <td class="title">{{ $title }}</td>
        </tr>
    </table>

    @if ($valid)
        @foreach ($passengers as $passenger)
        <div class="pass">
            <table>
                <tr>
                    <td class="main">
                        @include('components.print-ticket-trip')
                        <table class="facts">
                            <tr>
                                <td>Passenger<p class="value">{{ $name($passenger) }}</p></td>
                                <td style="width: 19%">Class<p class="value">{{ $passenger->accommodation }}</p></td>
                                <td style="width: 12%">Seat<p class="value">{{ $passenger->seat->seat_number ?? 'None' }}</p></td>
                                <td style="width: 19%; padding-right: 0">Trip<p class="value money">{{ $schedule->schedule_number }}</p></td>
                            </tr>
                        </table>
                        @if ($passenger->discount_type !== 'Regular')
                        <p><span class="strong">{{ \App\Models\Passenger::FARE_TYPES[$passenger->discount_type]['label'] ?? $passenger->discount_type }} fare.</span> Show the ID at the gate, or pay the difference at the port.</p>
                        @endif
                    </td>
                    <td class="stub">
                        <img style="width: 212pt; height: 40pt" alt="Boarding barcode" src="data:image/svg+xml;base64,{{ $barcode }}">
                        <p class="reference">{{ $booking->reference_number }}</p>
                        <p>Passenger {{ $loop->iteration }} of {{ $loop->count }}</p>
                    </td>
                </tr>
            </table>
        </div>
        @endforeach
    @else
        <div class="notice">
            <p class="title">{{ $title }}</p>
            <p class="text">{{ $notice }}</p>
        </div>

        <table>
            <tr>
                <td>
                    @include('components.print-ticket-trip')
                    <p>Trip {{ $schedule->schedule_number }}</p>
                </td>
                <td style="width: 218pt; text-align: center">
                    @if ($payAtPort)
                    <img style="width: 212pt; height: 40pt" alt="Payment barcode" src="data:image/svg+xml;base64,{{ $barcode }}">
                    @endif
                    <p class="reference">{{ $booking->reference_number }}</p>
                </td>
            </tr>
        </table>

        <h2>Passengers</h2>
        <table class="list">
            <tr><th>Name</th><th>Class</th><th>Fare type</th></tr>
            @foreach ($passengers as $passenger)
            <tr><td>{{ $name($passenger) }}</td><td>{{ $passenger->accommodation }}</td><td>{{ $passenger->discount_type }}</td></tr>
            @endforeach
        </table>
    @endif

    @if ($booking->cargoLines()->isNotEmpty())
    <div class="keep">
        <h2>Vehicles and Cargo</h2>
        <table class="list">
            <tr><th>Item</th><th>Plate number or description</th><th>Quantity</th><th class="last">Amount</th></tr>
            @foreach ($booking->cargoLines() as $line)
            <tr>
                <td class="strong">{{ $line->name }}</td>
                <td>{{ $line->details }}</td>
                <td>{{ $line->quantity }}</td>
                <td class="last money">PHP {{ number_format($line->total, 2) }}</td>
            </tr>
            @endforeach
        </table>
    </div>
    @endif

    <table class="keep">
        <tr>
            <td style="width: 54%; padding-right: 16pt">
                <h2>Booking</h2>
                <p>{{ $booking->status === 'Canceled' ? 'Cancelled' : $booking->status }}, {{ Str::lower($booking->trip_type) }}, booked {{ $booking->created_at->timezone('Asia/Manila')->format('j M Y, g:i A') }}.</p>
                <p>{{ implode(', ', array_filter([$contactPerson->name, $contactPerson->phone, $contactPerson->email])) }}</p>

                @if ($valid || $held)
                <h2>Before you board</h2>
                <p>Bring a valid ID: student, senior citizen and PWD fares need the one that proves the discount. Check the health and travel papers your destination asks for. The carrier is not liable if you are refused entry without them.</p>
                @endif
            </td>
            <td>
                <h2>{{ $payment->bookings->count() > 1 ? 'Payment for both trips' : 'Payment' }}</h2>
                <table class="list">
                    @foreach ($lines as $label => $value)
                    <tr><td>{{ $label }}</td><td class="last money">{{ $value < 0 ? '- ' : '' }}PHP {{ number_format(abs($value), 2) }}</td></tr>
                    @endforeach
                    <tr class="total"><td>{{ $booking->status === 'Paid' ? 'Paid' : 'Total' }} ({{ $paidBy }})</td><td class="last money">{{ $amount }}</td></tr>
                </table>
            </td>
        </tr>
    </table>

    <p class="foot">{{ $footer }}</p>
</body>
</html>
