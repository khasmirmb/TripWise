@php
    $filtered = $search !== '' || $accommodation !== '';
@endphp
<div class="space-y-6">
    <div>
        <h1 class="font-display text-3xl font-bold tracking-tight">Passengers</h1>
        <p class="mt-1 text-base-content/60">Everyone named on a booking, newest first.</p>
    </div>

    <section class="overflow-hidden rounded-2xl border border-base-300 bg-base-100" aria-label="Passengers">
        <div class="flex flex-wrap items-center gap-3 border-b border-base-300 p-4">
            @include('admin.components.search', ['placeholder' => 'Name or booking reference'])

            {{-- Seat classes as passengers carry them: a handful, so buttons; a long list falls back to a select --}}
            @if ($accommodations->count() <= 5)
                <div class="bo-seg" role="group" aria-label="Accommodation">
                    <button type="button" wire:click="$set('accommodation', '')" aria-pressed="{{ $accommodation === '' ? 'true' : 'false' }}">All</button>
                    @foreach ($accommodations as $option)
                        <button type="button" wire:key="accommodation-{{ $loop->index }}" wire:click="$set('accommodation', @js($option))" aria-pressed="{{ $accommodation === $option ? 'true' : 'false' }}">{{ $option }}</button>
                    @endforeach
                </div>
            @else
                <label class="w-full sm:w-auto">
                    <span class="sr-only">Accommodation</span>
                    <select wire:model.live="accommodation" class="select w-full sm:w-auto">
                        <option value="">All accommodations</option>
                        @foreach ($accommodations as $option)
                            <option value="{{ $option }}">{{ $option }}</option>
                        @endforeach
                    </select>
                </label>
            @endif

            <span wire:loading class="loading loading-spinner loading-sm text-primary" role="status" aria-label="Loading"></span>
            <p class="ml-auto text-sm text-base-content/60"><span class="font-semibold tabular-nums text-base-content">{{ number_format($passengers->total()) }}</span> {{ Str::plural('passenger', $passengers->total()) }}</p>
        </div>

        @if ($passengers->isEmpty())
            @if ($filtered)
                @include('admin.components.empty', ['title' => 'No passengers match', 'text' => 'Check the spelling, or search by the booking reference on the ticket.', 'action' => 'Clear filters', 'click' => 'clearFilters'])
            @else
                @include('admin.components.empty', ['title' => 'No passengers yet', 'text' => 'Passengers are listed here once a booking names them.', 'action' => 'Add a booking', 'href' => route($scope . '.booking.add')])
            @endif
        @else
            <div class="overflow-x-auto transition-opacity duration-150" wire:loading.class="opacity-50">
                <table class="bo-stack table">
                    <thead>
                        <tr>
                            <th scope="col">Passenger</th>
                            <th scope="col">Booking</th>
                            <th scope="col">Birthday</th>
                            <th scope="col">Gender</th>
                            <th scope="col">Accommodation</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($passengers as $passenger)
                            <tr wire:key="passenger-{{ $passenger->id }}">
                                <td class="font-semibold">{{ ucfirst($passenger->first_name) . " " . ucfirst(substr($passenger->middle_name, 0, 1)) . " " . ucfirst($passenger->last_name) }}</td>
                                <td data-label="Booking">
                                    @if ($passenger->booking)
                                        <a href="{{ route($scope . '.booking.edit', ['booking' => $passenger->booking->id]) }}" class="link-hover link">{{ $passenger->booking->reference_number }}</a>
                                    @else
                                        <span class="text-base-content/50">None</span>
                                    @endif
                                </td>
                                <td data-label="Birthday" class="whitespace-nowrap">{{ \Carbon\Carbon::parse($passenger->birthdate)->format('M j, Y') }}</td>
                                <td data-label="Gender">{{ $passenger->gender }}</td>
                                <td data-label="Accommodation"><span class="inline-flex rounded-full border border-base-300 bg-base-200 px-2.5 py-0.5 text-xs font-semibold">{{ $passenger->accommodation }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        @include('livewire.fleet.pagination', ['paginator' => $passengers])
    </section>
</div>
