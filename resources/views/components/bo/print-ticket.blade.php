{{-- The two ways staff print one booking: <x-bo.print-ticket :booking="$booking->id" class="flex-1" /> gives two buttons.
     `leg` names the trip when two bookings stand side by side. Classes go on both. --}}
@props(['booking', 'leg' => null])
@foreach (['compact' => 'Print compact', 'full' => 'Print full colour'] as $copy => $label)
<a href="{{ route('admin.generate.pdf', ['booking' => $booking, 'copy' => $copy]) }}" target="_blank" {{ $attributes->class('btn btn-outline flex-nowrap whitespace-nowrap px-3') }}
    title="{{ $copy === 'compact' ? 'Black ink and small, to save paper' : 'The ticket customers download' }}">
    @include('livewire.fleet.icon', ['name' => $copy === 'compact' ? 'download' : 'ticket'])
    {{ $leg ? "$leg, " . Str::after(Str::lower($label), 'print ') : $label }}
</a>
@endforeach
