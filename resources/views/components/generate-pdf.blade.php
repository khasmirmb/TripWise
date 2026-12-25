{{-- The full ticket customers download: colour, the ferry's photo and room to read. The compact one is print-ticket.
     DomPDF: tables only (no flex or grid). Without GD it draws SVG and JPEG, but no PNG --}}
@php
    require resource_path('views/components/ticket-setup.php');

    $vinta = ['#d7263d', '#f2b705', '#1b9e5a', '#1769c2', '#e8590c'];
    $jpeg = fn (string $path) => preg_match('/\.jpe?g$/i', $path) && is_file(public_path($path)) ? 'data:image/jpeg;base64,' . base64_encode(file_get_contents(public_path($path))) : null;
    $photo = $jpeg('ferries/' . $schedule->ferries->image);
    // The JPEG copy is of the logo that came with the site: left out once a newer logo is uploaded in Settings
    $logo = @filemtime(public_path('logo/tripwise.jpg')) >= @filemtime(public_path('logo/tripwise.png')) ? $jpeg('logo/tripwise.jpg') : null;
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ config('app.name') }} {{ $title }}</title>
    <style>
        @page { margin: 34pt 36pt 46pt; } /* PdfController cuts the page to the length of this */
        /* Not `*`: that would reset the page margins too */
        body, p, h2, ol, td, th { margin: 0; padding: 0; }
        body { font-family: Helvetica, Arial, sans-serif; font-size: 9.5pt; line-height: 1.3; color: #17181b; }
        table { width: 100%; border-collapse: collapse; }
        td, th { vertical-align: top; text-align: left; }
        .hint { font-size: 8pt; color: #55565a; }
        .strong { font-weight: bold; }
        .right { text-align: right; }

        /* On every page: the vinta stripes above, the reference below */
        .sail { position: fixed; top: -34pt; left: -36pt; width: 595.3pt; height: 9pt; }
        .sail td { height: 9pt; }
        .foot { position: fixed; bottom: -30pt; left: 0; right: 0; font-size: 7.5pt; color: #55565a; }

        .brand { font-size: 21pt; font-weight: bold; letter-spacing: -.5pt; line-height: 34pt; }
        .title { font-size: 13pt; font-weight: bold; }
        .reference { font-family: Courier, monospace; font-size: 11pt; font-weight: bold; }

        /* A pass: ink outline with the hard edge of the website's cards, the ferry on the right, the barcode to tear off */
        .pass { margin-top: 14pt; border: 1.5pt solid #17181b; border-right-width: 5pt; border-bottom-width: 5pt; page-break-inside: avoid; }
        .band td { padding: 7pt 14pt; background: #0f766e; color: #fff; font-size: 11pt; font-weight: bold; }
        .pass .main { padding: 12pt 14pt; }
        .pass .side { width: 160pt; padding: 14pt 14pt 12pt 0; }
        .seat { margin-top: 8pt; padding: 5pt 10pt 7pt; background: #e2f0ee; }
        .seat .number { color: #0f766e; font-size: 25pt; font-weight: bold; line-height: 27pt; letter-spacing: -.5pt; }
        .scan { border-top: 1.5pt dashed #17181b; }
        .scan td { padding: 11pt 14pt 10pt; vertical-align: middle; }

        .trip .place { width: 44%; }
        .trip .arrow { width: 12%; text-align: center; vertical-align: middle; }
        .port { font-size: 15pt; font-weight: bold; line-height: 17pt; }
        .time { font-size: 23pt; font-weight: bold; line-height: 25pt; letter-spacing: -.5pt; margin-top: 3pt; }
        .day { font-size: 9.5pt; }

        .facts { margin-top: 9pt; border-top: 1pt solid #17181b; }
        .facts td { padding-top: 6pt; padding-right: 8pt; }
        .facts .value { font-size: 12pt; font-weight: bold; line-height: 14pt; }
        .fare { margin-top: 7pt; font-size: 8.5pt; }

        .notice { margin: 14pt 0; padding: 12pt 14pt; border: 3pt solid #17181b; }
        .notice .title { font-size: 19pt; line-height: 23pt; }
        .notice .text { margin-top: 4pt; font-size: 11.5pt; }

        h2 { margin: 18pt 0 4pt; font-size: 12pt; color: #0f766e; }
        .list th { padding: 4pt 8pt 4pt 0; font-size: 8pt; font-weight: normal; color: #55565a; border-bottom: 1pt solid #17181b; }
        .list td { padding: 4pt 8pt 4pt 0; border-bottom: .5pt solid #b9b9b5; }
        .list .last { padding-right: 0; text-align: right; }
        .money { white-space: nowrap; }
        .list .total td { font-size: 11pt; font-weight: bold; border-bottom: 0; }
        .keep { page-break-inside: avoid; }
        ol { margin-left: 13pt; }
        li { margin-bottom: 2pt; font-size: 9pt; }
    </style>
</head>
<body>
    <table class="sail">
        <tr>@foreach ($vinta as $colour)<td style="background: {{ $colour }}"></td>@endforeach</tr>
    </table>
    <p class="foot">{{ $footer }}</p>

    <table>
        <tr>
            @if ($logo)
            <td style="width: 44pt"><img style="width: 36pt; height: 36pt" alt="" src="{{ $logo }}"></td>
            @endif
            <td class="brand">{{ config('app.name') }}</td>
            <td class="right">
                <p class="title">{{ $title }}</p>
                <p>Reference <span class="reference">{{ $booking->reference_number }}</span></p>
            </td>
        </tr>
    </table>

    @if ($valid)
        @foreach ($passengers as $passenger)
        <div class="pass">
            <table class="band">
                <tr>
                    <td>{{ $schedule->ferries->name }}</td>
                    <td class="right">Trip {{ $schedule->schedule_number }}</td>
                </tr>
            </table>
            <table>
                <tr>
                    <td class="main">
                        @include('components.ticket-trip')
                        <table class="facts">
                            <tr>
                                <td style="width: 70%"><p class="hint">Passenger</p><p class="value">{{ $name($passenger) }}</p></td>
                                <td><p class="hint">Class</p><p class="value">{{ $passenger->accommodation }}</p></td>
                            </tr>
                        </table>
                        @if (! $passenger->seat)
                        <p class="fare">Choose your seat under My booking on our website.</p>
                        @endif
                        @if ($passenger->discount_type !== 'Regular')
                        <p class="fare"><span class="strong">{{ \App\Models\Passenger::FARE_TYPES[$passenger->discount_type]['label'] ?? $passenger->discount_type }} fare.</span> Show the ID that proves the discount at the gate. Without it, the fare difference is paid at the port.</p>
                        @endif
                    </td>
                    <td class="side">
                        @if ($photo)
                        <img style="width: 160pt" alt="" src="{{ $photo }}">
                        @endif
                        <div class="seat">
                            <p>Seat</p>
                            <p class="number">{{ $passenger->seat->seat_number ?? 'None yet' }}</p>
                        </div>
                    </td>
                </tr>
            </table>
            <table class="scan">
                <tr>
                    <td style="width: 300pt"><img style="width: 300pt; height: 54pt" alt="Boarding barcode" src="data:image/svg+xml;base64,{{ $barcode }}"></td>
                    <td>
                        <p class="strong">Show this barcode at the gate</p>
                        <p class="reference">{{ $booking->reference_number }}</p>
                        <p class="hint">Passenger {{ $loop->iteration }} of {{ $loop->count }}</p>
                    </td>
                </tr>
            </table>
        </div>
        @endforeach
    @else
        <div class="notice">
            <p class="title">{{ $title }}</p>
            <p class="text">{{ $notice }}</p>
            @if ($payAtPort)
            <p style="margin-top: 10pt"><img style="width: 300pt; height: 54pt" alt="Payment barcode" src="data:image/svg+xml;base64,{{ $barcode }}"></p>
            <p class="hint">The cashier scans this to find your booking.</p>
            @endif
        </div>

        @include('components.ticket-trip')
        <p style="margin-top: 6pt">{{ $schedule->ferries->name }}, trip {{ $schedule->schedule_number }}</p>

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

    <div class="keep">
        <table>
            <tr>
                <td style="width: 47%">
                    <h2>Booking</h2>
                    <table class="list">
                        <tr><td>Status</td><td class="last">{{ $booking->status === 'Canceled' ? 'Cancelled' : $booking->status }}</td></tr>
                        <tr><td>Booked on</td><td class="last">{{ $booking->created_at->timezone('Asia/Manila')->format('j M Y, g:i A') }}</td></tr>
                        <tr><td>Trip type</td><td class="last">{{ $booking->trip_type }}</td></tr>
                        <tr><td>Contact</td><td class="last">{{ $contactPerson->name }}<br>{{ $contactPerson->phone }}<br>{{ $contactPerson->email }}</td></tr>
                    </table>
                </td>
                <td style="width: 6%"></td>
                <td style="width: 47%">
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
    </div>

    @if ($valid || $held)
    <div class="keep">
        <h2>Before you board</h2>
        <ol>
            <li>Check-in opens at {{ $schedule->stepTime('checkin') }}. Once on board you wait until departure.</li>
            <li>Bring a valid ID. Student, senior citizen and PWD fares need the ID that proves the discount.</li>
            <li>Check the health and travel papers your destination asks for. The carrier is not liable if you are refused entry without them.</li>
            <li>Follow the crew's safety instructions. Gambling is not allowed on board.</li>
        </ol>
    </div>
    @endif
</body>
</html>
