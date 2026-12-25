@php
    $list = \App\Livewire\PassengersTable::class;
    $filtered = $search !== '' || $day !== '' || $accommodation !== '' || $discount !== '' || $boarded !== '';
    $name = fn ($p) => Str::ucfirst($p->first_name) . ' ' . Str::ucfirst($p->last_name);
    $age = function ($p) {
        $years = \Carbon\Carbon::parse($p->birthdate)->age;

        return $years < 1 ? 'Under 1 year old' : "$years " . Str::plural('year', $years) . ' old';
    };
    $status = fn ($booking) => $booking->status === 'Canceled' ? 'Cancelled' : $booking->status;
    $today = now('Asia/Manila')->toDateString();
    $focus = 'focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary';
    $picker = "rounded-2xl border-2 bg-base-100 text-left transition duration-150 ease-out active:scale-[.98] motion-reduce:transition-none motion-reduce:active:scale-100 $focus";
    $on = 'border-base-content [box-shadow:4px_4px_0_0_oklch(var(--bc))]';
    $off = 'border-base-300 hover:border-base-content/50';
@endphp
<div class="space-y-4">
    <x-bo.page title="Passengers" lede="Who is sailing, on which trip and in which seat." />

    {{-- The next days that have passengers; any other day is in the calendar --}}
    <div>
        <div class="-mx-1 flex max-w-full gap-3 overflow-x-auto px-1 pb-2 pt-1" role="group" aria-label="Sailing day">
            <button type="button" wire:click="$set('day', '')" aria-pressed="{{ $day === '' ? 'true' : 'false' }}" class="{{ $picker }} {{ $day === '' ? $on : $off }} shrink-0 px-4 py-2">
                <span class="block text-sm text-base-content/60">Every day</span>
                <span class="block font-display text-xl font-extrabold leading-tight">All trips</span>
            </button>
            @foreach ($days as $date => $total)
                @php $date = \Carbon\Carbon::parse($date); @endphp
                <button type="button" wire:key="day-{{ $date->toDateString() }}" wire:click="$set('day', '{{ $date->toDateString() }}')" aria-pressed="{{ $day === $date->toDateString() ? 'true' : 'false' }}"
                    class="{{ $picker }} {{ $day === $date->toDateString() ? $on : $off }} shrink-0 px-4 py-2">
                    <span class="block text-sm text-base-content/60">{{ $date->toDateString() === $today ? 'Today' : $date->format('l') }}, {{ number_format($total) }} {{ Str::plural('person', $total) }}</span>
                    <span class="block font-display text-xl font-extrabold leading-tight tabular-nums">{{ $date->format('M j') }}</span>
                </button>
            @endforeach
        </div>
        <div class="mt-2 grid grid-cols-2 items-end gap-x-3 gap-y-2 sm:flex sm:flex-wrap">
            <x-bo.date name="day" label="Another day" wire:model.live="day" class="min-w-0 sm:w-44" />
            @foreach (array_filter([
                ['accommodation', 'Class', 'Any class', $classes, $accommodation],
                ['discount', 'Fare type', 'Any fare', $discounts, $discount],
                $gate ? ['boarded', 'At the gate', 'Everyone', collect(['no' => (int) $gate->no, 'yes' => (int) $gate->yes]), $boarded] : null,
            ]) as [$field, $title, $any, $options, $chosen])
                {{-- The chosen one stays in the menu when nobody is left in it, or the filter would work unseen --}}
                <x-bo.select :name="$field" :label="$title" :placeholder="$any" :value="$chosen" wire:model.live="{{ $field }}" wire:key="filter-{{ $field }}" class="min-w-0 sm:w-44"
                    :options="$options->union($chosen === '' ? [] : [$chosen => 0])->map(fn ($total, $value) => ['label' => $field === 'boarded' ? (['no' => 'Not boarded yet', 'yes' => 'Boarded'][$value] ?? $value) : (string) $value, 'hint' => number_format($total)])" />
            @endforeach
            @if ($filtered)
                <button type="button" wire:click="clearFilters" class="btn btn-ghost btn-sm">Clear filters</button>
            @endif
        </div>
    </div>

    <div class="grid items-start gap-6 xl:gap-8 {{ $opened ? 'xl:grid-cols-[minmax(0,1fr)_21rem]' : '' }}">
        <div class="min-w-0">
            <div class="bo-bar">
                @include('admin.components.search', ['placeholder' => 'Name or booking reference'])
                <span wire:loading.delay class="loading loading-spinner loading-sm text-primary" role="status" aria-label="Loading"></span>
                <div class="sm:ml-auto">
                    @include('livewire.fleet.pagination', ['paginator' => $passengers, 'compact' => true])
                </div>
            </div>

            <div class="space-y-6 transition-opacity duration-150" data-list wire:loading.class="opacity-60" wire:target="search, day, accommodation, discount, boarded, clearFilters, rows, gotoPage, nextPage, previousPage">
            @if ($passengers->isEmpty())
                <div class="rounded-2xl bg-base-100">
                    @if ($filtered)
                        <x-bo.empty title="No passengers match" text="Check the spelling, try another day, or search by the booking reference on the ticket.">
                            <button type="button" wire:click="clearFilters" class="btn btn-outline">Clear filters</button>
                        </x-bo.empty>
                    @else
                        <x-bo.empty title="No passengers yet" text="People appear here once a booking names them.">
                            @can('bookings')
                                <a href="{{ route('admin.booking.add') }}" class="btn btn-outline">Add a booking</a>
                            @endcan
                        </x-bo.empty>
                    @endif
                </div>
            @endif

            @foreach ($passengers->groupBy('booking.schedule_id') as $id => $people)
                @php
                    $sailing = $people->first()->booking->schedule;
                    $departs = $sailing->departsAt();
                    $count = $sailings[$id] ?? (object) ['people' => 0, 'boarded' => 0]; // every booking on it is cancelled
                @endphp
                <section wire:key="sailing-{{ $id }}" aria-labelledby="sailing-{{ $id }}-title">
                    <header class="flex flex-wrap items-baseline gap-x-4 gap-y-0.5 px-1 pb-2">
                        <h2 id="sailing-{{ $id }}-title" class="font-display text-lg font-extrabold leading-tight tracking-tight">{{ $sailing->departure_port }} to {{ $sailing->arrival_port }}</h2>
                        <p class="text-sm text-base-content/70">{{ $departs->format('D, M j, Y') }} at {{ $departs->format('g:i A') }} on {{ $sailing->ferries->name }}</p>
                        <p class="text-sm font-semibold tabular-nums sm:ml-auto">{{ $tracks ? "{$count->boarded} of {$count->people} boarded" : "{$count->people} booked on it" }}</p>
                    </header>

                    <ul class="bo-rows">
                        @foreach ($people as $passenger)
                            @php
                                $trip = $trips[$list::key($passenger)] ?? 0;
                                $aboard = $tracks && $passenger->boarded_at;
                                $open = $opened?->id === $passenger->id;
                            @endphp
                            <li wire:key="passenger-{{ $passenger->id }}">
                                <button type="button" id="passenger-{{ $passenger->id }}" wire:click="$set('person', {{ $open ? 'null' : $passenger->id }})" aria-expanded="{{ $open ? 'true' : 'false' }}" aria-controls="passenger-detail"
                                    class="bo-row grid-cols-[minmax(0,1fr)_6.5rem] sm:grid-cols-[minmax(0,1fr)_8rem_7rem] {{ $opened ? '' : 'lg:grid-cols-[minmax(0,1fr)_9rem_10rem_8rem]' }}">
                                    <span>
                                        <span class="block break-words text-base font-bold leading-5">{{ $name($passenger) }}</span>
                                        <span class="block text-sm text-base-content/70">{{ $age($passenger) }}, {{ Str::lower($passenger->discount_type) }} fare</span>
                                    </span>
                                    <span class="hidden text-sm text-base-content/70 {{ $opened ? '' : 'lg:block' }}">{{ $trip > 0 ? $trip . ' ' . Str::plural('trip', $trip) . ' booked' : 'No active trips' }}</span>
                                    <span class="max-sm:text-right">
                                        <span class="block truncate {{ $passenger->seat ? 'font-bold tabular-nums' : 'text-sm text-base-content/60' }}">{{ $passenger->seat ? 'Seat ' . $passenger->seat->seat_number : 'No seat yet' }}</span>
                                        <span class="block truncate text-sm text-base-content/60" title="{{ $passenger->accommodation }}">{{ $passenger->accommodation }}</span>
                                    </span>
                                    <span class="max-sm:col-span-2 sm:text-right">
                                        @if ($aboard || $passenger->booking->status !== 'Paid')
                                            @include('admin.components.status', ['status' => $aboard ? 'Boarded' : $passenger->booking->status])
                                        @elseif ($tracks)
                                            <span class="text-sm text-base-content/60 max-sm:hidden">Not boarded</span>
                                        @endif
                                    </span>
                                </button>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endforeach

            @if ($passengers->isNotEmpty())
                <div class="rounded-2xl border border-base-300 bg-base-100 [&>div]:border-t-0">
                    @include('livewire.fleet.pagination', ['paginator' => $passengers])
                </div>
            @endif
            </div>
        </div>

        @if ($person = $opened)
            <aside id="passenger-detail" class="bo-beside" aria-label="Passenger details">
                {{-- Beside the list on a wide screen; a sheet from the bottom edge on a smaller one --}}
                <div wire:key="person-{{ $person->id }}" x-data="{ async close() { await $wire.set('person', null); document.getElementById('passenger-{{ $person->id }}')?.focus(); } }" x-on:keydown.escape.window="close()"
                    x-init="$refs.name.focus({ preventScroll: true }); new ResizeObserver(() => document.documentElement.style.setProperty('--beside', $el.offsetHeight + 'px')).observe($el)"
                    class="rounded-3xl border-2 border-base-content bg-base-100 max-xl:fixed max-xl:inset-x-0 max-xl:bottom-0 max-xl:z-40 max-xl:max-h-[80vh] max-xl:overflow-y-auto max-xl:rounded-b-none">
                    <div class="flex items-start gap-3 p-5">
                        <div class="min-w-0 flex-1">
                            <h2 x-ref="name" tabindex="-1" class="break-words font-display text-2xl font-extrabold leading-tight tracking-tight outline-none">{{ Str::ucfirst($person->first_name) }} {{ Str::ucfirst($person->middle_name) }} {{ Str::ucfirst($person->last_name) }}</h2>
                            <p class="mt-1 text-base-content/70">{{ $age($person) }}</p>
                        </div>
                        <button type="button" x-on:click="close()" class="grid size-11 shrink-0 place-items-center rounded-xl border border-base-300 transition-colors duration-150 hover:border-base-content {{ $focus }}" aria-label="Close details">
                            @include('livewire.fleet.icon', ['name' => 'x'])
                        </button>
                    </div>

                    <dl class="grid grid-cols-2 border-y border-base-300 text-sm [&>div]:border-base-300 [&>div]:p-4 [&>div:nth-child(even)]:border-l [&>div:nth-child(n+3)]:border-t [&_dd]:mt-0.5 [&_dd]:font-semibold [&_dt]:text-base-content/60">
                        <div><dt>Birthday</dt><dd>{{ \Carbon\Carbon::parse($person->birthdate)->format('M j, Y') }}</dd></div>
                        <div><dt>Gender</dt><dd>{{ $person->gender }}</dd></div>
                        <div><dt>Fare</dt><dd>{{ $person->discount_type }}</dd></div>
                        <div><dt>Class</dt><dd>{{ $person->accommodation }}</dd></div>
                        <div><dt>Seat</dt><dd>{{ $person->seat->seat_number ?? 'Not chosen' }}</dd></div>
                        <div><dt>Booking</dt><dd>{{ $status($person->booking) }}</dd></div>
                        @if ($tracks)
                            <div class="col-span-2"><dt>Boarding</dt><dd>{{ $person->boarded_at ? 'Boarded ' . $person->boarded_at->timezone('Asia/Manila')->format('M j \a\t g:i A') : 'Not boarded' }}</dd></div>
                        @endif
                    </dl>

                    @can('contacts')
                        <div class="border-b border-base-300 p-5">
                            <h3 class="font-display text-lg font-bold">Contact for this booking</h3>
                            <p class="mt-1">{{ $person->booking->contactPerson->name }}</p>
                            <a href="tel:{{ preg_replace('/[^\d+]/', '', $person->booking->contactPerson->phone) }}" class="link inline-flex min-h-11 items-center font-semibold tabular-nums {{ $focus }}">{{ $person->booking->contactPerson->phone }}</a>
                        </div>
                    @endcan

                    <div class="p-5">
                        <h3 class="font-display text-lg font-bold">{{ $personTrips->count() === 1 ? 'Their trip' : 'Their trips' }}</h3>
                        <ul class="mt-3 divide-y divide-base-300">
                            @foreach ($personTrips as $trip)
                                <li wire:key="trip-{{ $trip->id }}" class="py-3 first:pt-0 last:pb-0">
                                    <p class="font-semibold">{{ $trip->booking->schedule->departure_port }} to {{ $trip->booking->schedule->arrival_port }}</p>
                                    <p class="text-sm text-base-content/70">{{ $trip->booking->schedule->departsAt()->format('M j, Y \a\t g:i A') }}{{ $trip->booking->status === 'Paid' ? '' : ', ' . Str::lower($status($trip->booking)) }}</p>
                                    @can('bookings')
                                        <a href="{{ route('admin.booking.edit', ['booking' => $trip->booking_id]) }}" class="link inline-flex min-h-11 items-center break-all text-sm font-semibold {{ $focus }}">Open booking {{ $trip->booking->reference_number }}</a>
                                    @else
                                        <p class="mt-1 break-all text-sm font-medium">{{ $trip->booking->reference_number }}</p>
                                    @endcan
                                </li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            </aside>
        @endif
    </div>
</div>
