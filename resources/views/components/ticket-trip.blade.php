{{-- Route and times of one sailing, for the full ticket PDF. Expects $schedule and $booking --}}
<table class="trip">
    <tr>
        <td class="place">
            <p class="hint">From</p>
            <p class="port">{{ $schedule->departure_port }}</p>
        </td>
        <td class="arrow" rowspan="2">
            <img width="40" height="12" alt="to" src="data:image/svg+xml;base64,{{ base64_encode('<svg xmlns="http://www.w3.org/2000/svg" width="40" height="12" viewBox="0 0 40 12"><path d="M0 4.9H30V7.1H0Z" fill="#0f766e"/><path d="M29 0.5 39 6 29 11.5Z" fill="#0f766e"/></svg>') }}">
        </td>
        <td class="place">
            <p class="hint">To</p>
            <p class="port">{{ $schedule->arrival_port }}</p>
        </td>
    </tr>
    <tr>
        <td class="place">
            <p class="time">{{ $schedule->departsAt()->format('g:i A') }}</p>
            <p class="day">{{ $schedule->departsAt()->format('D, j M Y') }}</p>
        </td>
        <td class="place">
            <p class="time">{{ date('g:i A', strtotime($schedule->arrival_time)) }}</p>
            <p class="day">{{ date('D, j M Y', strtotime($schedule->arrival_date)) }}</p>
        </td>
    </tr>
</table>
@if ($schedule->isOpen() && $booking->status !== 'Canceled')
<table class="facts">
    <tr>
        <td style="width: 37%"><p class="hint">Be at the port by</p><p class="value">{{ $schedule->stepTime('arrive') }}</p></td>
        <td style="width: 33%"><p class="hint">Boarding starts</p><p class="value">{{ $schedule->stepTime('boarding') }}</p></td>
        <td><p class="hint">Boarding closes</p><p class="value">{{ $schedule->stepTime('closes') }}</p></td>
    </tr>
</table>
@endif
