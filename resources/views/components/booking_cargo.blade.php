{{-- Vehicles and cargo of a booking, for the confirmation emails --}}
@if ($booking->cargoLines()->isNotEmpty())
    <p><strong>Vehicles and cargo on this trip:</strong></p>

    <ul>
        @foreach ($booking->cargoLines() as $line)
            <li>{{ $line->quantity }} &times; {{ $line->name }}{{ $line->details ? " ({$line->details})" : '' }}: PHP {{ number_format($line->total, 2) }}</li>
        @endforeach
    </ul>
@endif
