{{-- Vehicles and cargo lines (App\Models\BookingCargo, saved or not yet saved).
     @include('booking.partials.cargo-list', ['lines' => $booking->cargoLines()])
     Pass 'removable' => true on the payment page to let the customer take a line off. --}}
@if ($lines->isNotEmpty())
    <ul class="divide-y divide-base-300 rounded-box border border-base-300 bg-base-100">
        @foreach ($lines as $line)
            <li class="flex items-center gap-3 p-3 sm:p-4">
                <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-base-200">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-5" aria-hidden="true">
                        @if ($line->category === 'vehicle')
                            <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 18.75a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m3 0h6m-9 0H3.375a1.125 1.125 0 0 1-1.125-1.125V14.25m17.25 4.5a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m3 0h1.125c.621 0 1.129-.504 1.09-1.124a17.902 17.902 0 0 0-3.213-9.193 2.056 2.056 0 0 0-1.58-.86H14.25M16.5 18.75h-2.25m0-11.177v-.958c0-.568-.422-1.048-.987-1.106a48.554 48.554 0 0 0-10.026 0 1.106 1.106 0 0 0-.987 1.106v7.635m12-6.677v6.677m0 4.5v-4.5m0 0h-12" />
                        @else
                            <path stroke-linecap="round" stroke-linejoin="round" d="m20.25 7.5-.625 10.632a2.25 2.25 0 0 1-2.247 2.118H6.622a2.25 2.25 0 0 1-2.247-2.118L3.75 7.5M10 11.25h4M3.375 7.5h17.25c.621 0 1.125-.504 1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125Z" />
                        @endif
                    </svg>
                </span>
                <div class="min-w-0 flex-1">
                    <p class="font-medium">{{ $line->quantity }} &times; {{ $line->name }}</p>
                    @if ($line->details)
                        <p class="break-words text-sm text-base-content/70">{{ $line->details }}</p>
                    @endif
                </div>
                <p class="shrink-0 font-medium tabular-nums">₱ {{ number_format($line->total, 2) }}</p>
                @if ($removable ?? false)
                    <form method="POST" action="{{ route('booking.cargo.remove') }}" class="shrink-0">
                        @csrf
                        <input type="hidden" name="rate" value="{{ $line->cargo_rate_id }}">
                        <button type="submit" aria-label="Remove {{ $line->name }}"
                            class="grid size-10 place-items-center rounded-xl border border-base-300 transition duration-150 ease-out hover:border-error hover:text-error active:scale-95 motion-reduce:transform-none motion-reduce:transition-none">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="size-4" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" /></svg>
                        </button>
                    </form>
                @endif
            </li>
        @endforeach
    </ul>
@endif
