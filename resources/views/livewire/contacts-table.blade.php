@php
    $focus = 'focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary';
    $tab = "min-h-11 min-w-11 shrink-0 rounded-xl border-2 px-3 font-display text-lg font-extrabold transition duration-150 ease-out active:scale-95 motion-reduce:transition-none motion-reduce:active:scale-100 $focus";
    $on = 'border-base-content bg-base-100 [box-shadow:3px_3px_0_0_oklch(var(--bc))]';
    $off = 'border-base-300 bg-base-100 hover:border-base-content/50';
    $action = "link-hover link flex min-h-11 w-fit max-w-full xl:min-h-6 xl:text-sm items-center gap-2.5 font-semibold $focus";
@endphp
<div class="space-y-6">
    <x-bo.page title="Contacts" lede="The person to call or write to about a booking." />

    @if ($letters->count() > 1 || $letter !== '')
        <div class="-mx-1 flex gap-2 overflow-x-auto px-1 pb-2 pt-1 sm:flex-wrap" role="group" aria-label="First letter of the name">
            <button type="button" wire:click="$set('letter', '')" aria-pressed="{{ $letter === '' ? 'true' : 'false' }}" class="{{ $tab }} {{ $letter === '' ? $on : $off }}">All</button>
            @foreach ($letters as $value => $total)
                <button type="button" wire:key="letter-{{ $loop->index }}" wire:click="$set('letter', @js((string) $value))" aria-pressed="{{ $letter === (string) $value ? 'true' : 'false' }}"
                    aria-label="{{ $value }}, {{ $total }} {{ Str::plural('person', $total) }}" class="{{ $tab }} {{ $letter === (string) $value ? $on : $off }}">{{ $value }}</button>
            @endforeach
        </div>
    @endif

    <section aria-label="Contact persons">
        <div class="bo-bar">
            @include('admin.components.search', ['placeholder' => 'Name, email, phone or address'])
            @if ($search !== '' || $letter !== '')
                <button type="button" wire:click="clearFilters" class="btn btn-ghost btn-sm">Clear filters</button>
            @endif
            <span wire:loading.delay class="loading loading-spinner loading-sm text-primary" role="status" aria-label="Loading"></span>
            <div class="sm:ml-auto">
                @include('livewire.fleet.pagination', ['paginator' => $contacts, 'compact' => true])
            </div>
        </div>

        @if ($contacts->isEmpty())
            @if ($search !== '' || $letter !== '')
                <x-bo.empty title="No contacts match" text="Try part of the name, the email or the phone number.">
                    <button type="button" wire:click="clearFilters" class="btn btn-outline">Clear filters</button>
                </x-bo.empty>
            @else
                <x-bo.empty title="No contacts yet" text="Each booking adds the person who made it.">
                    @can('bookings')
                        <a href="{{ route('admin.booking.add') }}" class="btn btn-outline">Add a booking</a>
                    @endcan
                </x-bo.empty>
            @endif
        @else
            <ul class="bo-rows transition-opacity duration-150" data-list wire:loading.class="opacity-50">
                @foreach ($contacts as $contact)
                    @php $booked = $bookings[\App\Livewire\ContactsTable::key($contact)] ?? ['count' => 0, 'last' => null, 'next' => null]; @endphp
                    <li wire:key="contact-{{ $contact->id }}" class="bo-row sm:grid-cols-2 xl:grid-cols-[minmax(0,1fr)_27rem_minmax(0,1fr)]">
                        <div>
                            <h2 class="break-words text-base font-bold leading-5">{{ $contact->name }}</h2>
                            <p class="truncate text-sm text-base-content/60" title="{{ $contact->address }}">{{ $contact->address }}</p>
                        </div>

                        <div class="flex items-center gap-4 text-sm">
                            <p class="w-20 shrink-0 font-semibold tabular-nums">{{ $booked['count'] }} {{ Str::plural('booking', $booked['count']) }}</p>
                            <div class="min-w-0">
                                @foreach (['next' => 'Next', 'last' => 'Last'] as $which => $label)
                                    @if ($trip = $booked[$which])
                                        <p class="break-words text-base-content/70">
                                            {{ $label }} {{ $trip->departs->format('M j, Y') }}:
                                            @can('bookings')
                                                <a href="{{ route('admin.booking.edit', ['booking' => $trip->id]) }}" class="link font-medium text-base-content {{ $focus }} max-lg:inline-block max-lg:py-2.5">{{ $trip->departure_port }} to {{ $trip->arrival_port }}</a>
                                            @else
                                                <span class="font-medium text-base-content">{{ $trip->departure_port }} to {{ $trip->arrival_port }}</span>
                                            @endcan
                                        </p>
                                    @endif
                                @endforeach
                            </div>
                        </div>

                        <div class="max-xl:contents">
                            @if (filled($contact->phone))
                            <a href="tel:{{ preg_replace('/[^\d+]/', '', $contact->phone) }}" class="{{ $action }}" aria-label="Call {{ $contact->name }}, {{ $contact->phone }}">
                                <svg class="size-5 shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 6.75c0 8.284 6.716 15 15 15h2.25a2.25 2.25 0 0 0 2.25-2.25v-1.372c0-.516-.351-.966-.852-1.091l-4.423-1.106c-.44-.11-.902.055-1.173.417l-.97 1.293c-.282.376-.769.542-1.21.38a12.035 12.035 0 0 1-7.143-7.143c-.162-.441.004-.928.38-1.21l1.293-.97c.363-.271.527-.734.417-1.173L6.963 3.102a1.125 1.125 0 0 0-1.091-.852H4.5A2.25 2.25 0 0 0 2.25 4.5v2.25Z" /></svg>
                                <span class="truncate tabular-nums">{{ $contact->phone }}</span>
                            </a>
                            @endif
                            @if (filled($contact->email))
                            <a href="mailto:{{ $contact->email }}" class="{{ $action }}" aria-label="Email {{ $contact->name }}, {{ $contact->email }}">
                                <svg class="size-5 shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M21.75 6.75v10.5a2.25 2.25 0 0 1-2.25 2.25h-15a2.25 2.25 0 0 1-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0 0 19.5 4.5h-15a2.25 2.25 0 0 0-2.25 2.25m19.5 0v.243a2.25 2.25 0 0 1-1.07 1.916l-7.5 4.615a2.25 2.25 0 0 1-2.36 0L3.32 8.91a2.25 2.25 0 0 1-1.07-1.916V6.75" /></svg>
                                <span class="truncate" title="{{ $contact->email }}">{{ $contact->email }}</span>
                            </a>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
            <div class="mt-3 rounded-2xl border border-base-300 bg-base-100 [&>div]:border-t-0">
                @include('livewire.fleet.pagination', ['paginator' => $contacts])
            </div>
        @endif
    </section>
</div>
