@php
    $place = \App\Livewire\BoardingList::place(...);
    $manila = fn ($time) => $time->timezone('Asia/Manila')->format('g:i A');
    $name = fn ($p) => trim("{$p->last_name}, {$p->first_name} {$p->middle_name}");
    $age = fn ($p) => \Carbon\Carbon::parse($p->birthdate)->age;
    $on = $tracks ? $everyone->whereNotNull('boarded_at')->count() : 0;
    $filters = ['' => ['Everyone', $everyone->count()], 'waiting' => ['Not yet', $everyone->count() - $on], 'boarded' => ['On board', $on]];
@endphp

<div wire:poll.15s x-data="{ undo: { id: null, name: '' } }">
    <div class="space-y-6 print:hidden">
        @if (! $tracks)
            <p role="status" class="rounded-2xl border-2 border-warning bg-base-100 px-5 py-4 font-medium">This list shows every paid passenger, but boarding cannot be recorded yet. Ask your administrator to run the database update.</p>
        @endif

        <div class="max-w-xs">
            <x-bo.date name="date" label="Sailing day" required wire:model.live="date" />
        </div>

        @if ($sailing)
            @include('admin.scan.sailing')
        @else
            <x-bo.empty title="No sailings on this day" text="Choose another day above." />
        @endif

        @if ($sailing && $everyone->isEmpty())
            <x-bo.empty title="Nobody has a paid ticket yet" text="Passengers appear here as soon as their booking is paid." />
        @elseif ($sailing)
            <div class="bo-bar">
                <label class="relative w-full sm:w-80">
                    <span class="sr-only">Search passengers</span>
                    <svg class="pointer-events-none absolute left-4 top-1/2 size-5 -translate-y-1/2 text-base-content/70" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" /></svg>
                    <input type="search" wire:model.live.debounce.300ms="search" maxlength="100" autocomplete="off" placeholder="Name, seat or reference"
                        class="h-12 w-full rounded-xl border-2 border-base-300 bg-base-100 pl-12 pr-4 transition-colors duration-150 placeholder:text-base-content/60 hover:border-base-content/50 focus:border-base-content focus:outline-none focus:ring-2 focus:ring-primary focus:ring-offset-2 focus:ring-offset-base-200">
                </label>

                @if ($tracks)
                    <div role="group" aria-label="Show" class="flex w-full gap-1 rounded-xl border-2 border-base-300 bg-base-100 p-1 sm:w-auto">
                        @foreach ($filters as $key => [$label, $count])
                            <button type="button" wire:key="filter-{{ $key }}" wire:click="$set('show', '{{ $key }}')" aria-pressed="{{ $show === $key ? 'true' : 'false' }}"
                                @class([
                                    'min-h-11 flex-1 whitespace-nowrap rounded-lg px-3 text-sm font-semibold transition duration-150 ease-out active:scale-[.98] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary motion-reduce:transition-none sm:px-4',
                                    'bg-base-content text-base-100' => $show === $key,
                                    'hover:bg-base-200' => $show !== $key,
                                ])>{{ $label }} <span class="tabular-nums">{{ $count }}</span></button>
                        @endforeach
                    </div>
                @endif
            </div>

            @error('undo') <p role="alert" class="rounded-2xl border-2 border-error bg-base-100 px-5 py-4 font-medium">{{ $message }}</p> @enderror

            @if ($classes->isEmpty())
                <x-bo.empty title="Nobody matches" text="Try another name or seat, or show everyone.">
                    <button type="button" class="btn btn-outline min-h-11" wire:click="choose({{ $sailing->id }})">Show everyone</button>
                </x-bo.empty>
            @endif

            {{-- The whole boat at once, never in pages: the gate reads it top to bottom. One 52px row per person --}}
            <div @class(['grid items-start gap-x-6 gap-y-8', 'xl:grid-cols-2' => $classes->count() > 1])>
                @foreach ($classes as $class => $passengers)
                    <section wire:key="class-{{ $class }}" aria-labelledby="class-{{ $loop->index }}" class="min-w-0">
                        <h2 id="class-{{ $loop->index }}" class="mb-3 flex items-baseline justify-between gap-4 font-display text-2xl font-bold">{{ $class }} <span class="text-base font-semibold tabular-nums text-base-content/70">{{ $passengers->count() }} {{ Str::plural('passenger', $passengers->count()) }}</span></h2>
                        <ul class="bo-rows" data-list>
                            @foreach ($passengers as $passenger)
                                @php $boarded = $tracks ? $passenger->boarded_at : null; @endphp
                                <li wire:key="passenger-{{ $passenger->id }}">
                                    <div class="bo-row grid-cols-[3.25rem_minmax(0,1fr)_auto]">
                                        <span class="font-display text-lg font-extrabold tabular-nums">@if ($passenger->seat)<span class="sr-only">Seat</span>{{ $passenger->seat->seat_number }}@else<span class="block font-sans text-xs font-medium leading-4 text-base-content/70">No seat</span>@endif</span>
                                        <span>
                                            <span class="block break-words font-semibold">{{ $name($passenger) }}</span>
                                            <span class="block text-sm text-base-content/70">{{ $passenger->gender }}, {{ $age($passenger) }}{{ $passenger->discount_type !== 'Regular' ? ', ' . $passenger->discount_type . ' fare' : '' }}</span>
                                        </span>
                                        @if ($boarded)
                                            <span class="flex items-center gap-1 text-right text-sm sm:gap-3">
                                                <span><span class="block font-semibold text-success max-sm:sr-only">On board</span><span class="block tabular-nums text-base-content/70 max-sm:font-semibold max-sm:text-success">{{ $manila($boarded) }}</span></span>
                                                @if ($sailing->isOpen())
                                                    <button type="button" class="min-h-11 rounded-lg px-2 font-semibold underline sm:px-3 underline-offset-4 transition-colors duration-150 hover:bg-base-content/10 focus-visible:outline focus-visible:outline-2 focus-visible:outline-primary" aria-label="Undo boarding of {{ $passenger->first_name }} {{ $passenger->last_name }}" data-name="{{ $passenger->first_name }} {{ $passenger->last_name }}"
                                                        @click="undo = { id: {{ $passenger->id }}, name: $el.dataset.name }; document.getElementById('undo-boarding').showModal()">Undo</button>
                                                @endif
                                            </span>
                                        @elseif ($tracks)
                                            <span class="text-sm text-base-content/70">Not yet</span>
                                        @endif
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endforeach
            </div>
        @endif

        {{-- Ignored by Livewire, or the 15-second refresh would close it --}}
        <div wire:ignore>
            <x-bo.dialog id="undo-boarding" title="Undo this boarding?">
                <p><span class="font-semibold" x-text="undo.name"></span> will be listed as not on board, and the ticket can be used again.</p>
                <div class="mt-6 flex flex-wrap justify-end gap-3">
                    <button type="button" class="btn btn-outline min-h-11" @click="document.getElementById('undo-boarding').close()">Keep on board</button>
                    <button type="button" class="btn btn-outline min-h-11 border-error text-error hover:border-error hover:bg-error hover:text-error-content" @click="$wire.undo(undo.id); document.getElementById('undo-boarding').close()">Undo boarding</button>
                </div>
            </x-bo.dialog>
        </div>
    </div>

    {{-- The paper manifest. Always complete: a filter left on must never leave a passenger off it --}}
    @if ($sailing)
        @php $departs = $sailing->departsAt(); @endphp
        <article class="manifest hidden print:block">
            <h1>Passenger manifest</h1>
            <table class="facts">
                <tr><th>Vessel</th><td>{{ $sailing->ferries->name }}</td><th>Trip</th><td>{{ $sailing->schedule_number }}</td></tr>
                <tr><th>From</th><td>{{ $sailing->departure_port }}</td><th>To</th><td>{{ $sailing->arrival_port }}</td></tr>
                <tr><th>Departure</th><td>{{ $departs->format('F j, Y, g:i A') }}</td><th>Status</th><td>{{ in_array($sailing->schedule_status, ['Canceled', 'Cancelled']) ? 'Cancelled' : ($sailing->isOpen() ? 'Not yet departed' : 'Departed') }}</td></tr>
                <tr><th>Paid passengers</th><td>{{ $everyone->count() }}</td><th>On board</th><td>{{ $tracks ? $on : 'Not recorded' }}</td></tr>
            </table>

            <table class="people">
                <thead><tr><th>No.</th><th>Name</th><th>Sex</th><th>Age</th><th>Date of birth</th><th>Class</th><th>Seat</th><th>On board</th></tr></thead>
                <tbody>
                    @foreach ($everyone->sortBy('accommodation')->values() as $passenger)
                        <tr>
                            <td>{{ $loop->iteration }}</td>
                            <td>{{ $name($passenger) }}</td>
                            <td>{{ $passenger->gender }}</td>
                            <td>{{ $age($passenger) }}</td>
                            <td>{{ \Carbon\Carbon::parse($passenger->birthdate)->format('M j, Y') }}</td>
                            <td>{{ $passenger->accommodation }}</td>
                            <td>{{ $passenger->seat?->seat_number }}</td>
                            <td>{{ $tracks ? ($passenger->boarded_at ? $manila($passenger->boarded_at) : 'No') : '' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            <div class="signatures"><p>Boarding officer</p><p>Master of the vessel</p></div>
            <p class="printed">Printed {{ now('Asia/Manila')->format('F j, Y, g:i A') }}, Manila time</p>
        </article>
    @endif

    <style>
        @media print {
            @page { size: A4; margin: 14mm; }
            html, body { background: #fff !important; }
            /* The back-office shell around the page: only the manifest belongs on paper */
            header, aside, #content > :not(:has(.manifest)) { display: none !important; }
            #content { max-width: none; padding: 0; }
            .manifest { color: #000; font-size: 10pt; }
            .manifest h1 { font-size: 18pt; font-weight: 700; margin-bottom: 4mm; }
            .manifest table { width: 100%; border-collapse: collapse; }
            .manifest th { text-align: left; font-weight: 600; }
            .manifest .facts { margin-bottom: 6mm; }
            .manifest .facts th { width: 18%; }
            .manifest .facts th, .manifest .facts td { padding: 1mm 0; }
            .manifest .people th, .manifest .people td { border: 1px solid #000; padding: 1.2mm 2mm; }
            .manifest thead { display: table-header-group; }
            .manifest tr { break-inside: avoid; }
            .manifest .signatures { display: flex; gap: 20mm; margin-top: 18mm; break-inside: avoid; }
            .manifest .signatures p { flex: 1; border-top: 1px solid #000; padding-top: 1.5mm; }
            .manifest .printed { margin-top: 6mm; font-size: 8pt; }
        }
    </style>
</div>
