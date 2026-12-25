@php
    $money = fn ($amount) => '₱ ' . number_format((float) $amount, 2);
    // "Zamboanga Port" reads better as "Zamboanga"
    $place = fn ($port) => trim(Str::replaceLast('Port', '', $port));
    $at = fn ($s) => $s->departsAt();
    $stripes = ['#d7263d', '#f2b705', '#1b9e5a', '#1769c2', '#e8590c'];
    $ferryIcon = '<path d="M2.5 15h19l-2.3 4.3a1.5 1.5 0 0 1-1.3.7H6.1a1.5 1.5 0 0 1-1.3-.7L2.5 15Z" /><path d="M6 10h12a1 1 0 0 1 1 1v2.5H5V11a1 1 0 0 1 1-1Z" /><path d="M9 6h5.5a1 1 0 0 1 1 1v1.5H8V7a1 1 0 0 1 1-1Z" />';

    $focus = 'focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary';
    $press = 'transition duration-150 ease-out active:scale-[.98] motion-reduce:transition-none motion-reduce:active:scale-100 ' . $focus;
    $panel = 'rounded-3xl border border-base-300 bg-base-100 p-4 sm:p-6';
    $heading = 'font-display text-2xl font-bold tracking-tight';
    // The boxed field of the public passenger form: the whole box is the tap target
    $field = 'block cursor-text rounded-2xl border bg-base-100 px-4 pb-2 pt-2 transition-colors hover:border-base-content/50 focus-within:border-primary focus-within:ring-1 focus-within:ring-primary motion-reduce:transition-none';
    $box = fn ($name) => $field . ($errors->has($name) ? ' border-error' : ' border-base-300');
    $caption = 'block text-xs font-medium text-base-content/60';
    $input = 'block h-7 w-full min-w-0 bg-transparent p-0 text-base font-medium outline-none placeholder:font-normal placeholder:text-base-content/40';
    $error = 'mt-1.5 text-sm font-medium text-error';
@endphp

<div>
@if ($sold)
    {{-- Sold: the ticket, and what usually comes next --}}
    @php $departs = $at($sold->schedule); $paid = $sold->status === 'Paid'; @endphp
    <div wire:key="sold-{{ $sold->id }}" class="grid gap-8 lg:grid-cols-[minmax(0,1fr)_24rem] lg:items-start" x-init="$refs.done.focus()">
        <section class="overflow-hidden rounded-3xl border border-base-content bg-base-100 [box-shadow:6px_6px_0_0_oklch(var(--bc))]" aria-labelledby="sold-heading">
            <div class="flex h-2" aria-hidden="true">
                @foreach ($stripes as $stripe)<span class="flex-1" style="background:{{ $stripe }}"></span>@endforeach
            </div>
            <div class="p-6 sm:p-10">
                <div class="flex flex-wrap items-center gap-3">
                    <h2 id="sold-heading" x-ref="done" tabindex="-1" class="font-display text-3xl font-extrabold tracking-tight outline-none sm:text-4xl">{{ $paid ? 'Ticket sold' : 'Booking held' }}</h2>
                    @include('admin.components.status', ['status' => $sold->status])
                </div>
                <p class="mt-6 text-sm font-medium text-base-content/60">Reference</p>
                <p class="select-all break-all font-display text-3xl font-bold leading-tight tracking-tight sm:text-5xl" data-reference>{{ $sold->reference_number }}</p>
                @unless ($paid)
                    <p class="mt-3 font-medium">Pay at the counter before {{ $sold->heldUntil()->format('g:i A \o\n l, F j') }}, or the seats are given back.</p>
                @endunless
            </div>
            <div class="mx-6 border-t-2 border-dashed border-base-300 sm:mx-10" aria-hidden="true"></div>
            <dl class="grid gap-x-8 gap-y-6 p-6 sm:grid-cols-2 sm:p-10 xl:grid-cols-4">
                <div>
                    <dt class="{{ $caption }}">Route</dt>
                    <dd class="mt-1 font-display text-xl font-bold leading-tight">{{ $place($sold->schedule->departure_port) }} to {{ $place($sold->schedule->arrival_port) }}</dd>
                </div>
                <div>
                    <dt class="{{ $caption }}">Leaves</dt>
                    <dd class="mt-1 font-display text-xl font-bold leading-tight">{{ $departs->format('g:i A') }}</dd>
                    <dd class="text-sm text-base-content/70">{{ $departs->format('l, F j') }}</dd>
                </div>
                <div>
                    <dt class="{{ $caption }}">Vessel</dt>
                    <dd class="mt-1 font-display text-xl font-bold leading-tight">{{ $sold->schedule->ferries->name }}</dd>
                </div>
                <div>
                    <dt class="{{ $caption }}">{{ $paid ? 'Paid' : 'To pay' }}</dt>
                    <dd class="mt-1 font-display text-xl font-bold leading-tight tabular-nums">{{ $money($sold->payment->payment_amount) }}</dd>
                </div>
                <div class="sm:col-span-2 xl:col-span-4">
                    <dt class="{{ $caption }}">Passengers</dt>
                    <dd>
                        <ul class="mt-2 flex flex-wrap gap-2">
                            @foreach ($sold->passengers as $passenger)
                                <li class="rounded-xl border border-base-300 px-3 py-2 text-sm"><span class="font-semibold">{{ $passenger->first_name }} {{ $passenger->last_name }}</span>, {{ $passenger->accommodation }}</li>
                            @endforeach
                        </ul>
                    </dd>
                </div>
                @if ($sold->cargoLines()->isNotEmpty())
                    <div class="sm:col-span-2 xl:col-span-4">
                        <dt class="{{ $caption }}">Vehicles and cargo</dt>
                        <dd>
                            <ul class="mt-2 flex flex-wrap gap-2">
                                @foreach ($sold->cargoLines() as $line)
                                    <li class="rounded-xl border border-base-300 px-3 py-2 text-sm"><span class="font-semibold">{{ $line->quantity }} &times; {{ $line->name }}</span>{{ $line->details ? ", {$line->details}" : '' }}</li>
                                @endforeach
                            </ul>
                        </dd>
                    </div>
                @endif
            </dl>
        </section>

        <aside class="{{ $panel }} space-y-3" aria-label="What next">
            <a href="{{ route('admin.booking.edit', $sold->id) }}" class="btn btn-outline w-full justify-start">
                @include('livewire.fleet.icon', ['name' => 'seats'])
                Choose seats
            </a>
            <x-bo.print-ticket :booking="$sold->id" class="w-full justify-start" />
            <button type="button" x-on:click="$wire.next().then(() => $nextTick(() => document.querySelector('[data-first]')?.focus()))" class="btn btn-primary w-full justify-start">
                @include('livewire.fleet.icon', ['name' => 'arrow'])
                Next customer
            </button>
            @if ($sold->contactPerson->email)
                <p class="pt-2 text-sm text-base-content/60">A copy goes to {{ $sold->contactPerson->email }}.</p>
            @endif
        </aside>
    </div>
@elseif ($origins->isEmpty())
    <div class="rounded-3xl border border-dashed border-base-content/30 px-6 py-16 text-center">
        <svg class="mx-auto size-12 text-base-content/30" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">{!! $ferryIcon !!}</svg>
        <p class="mt-3 font-display text-2xl font-bold">No sailings to sell</p>
        <p class="mx-auto mt-1 max-w-md text-base-content/70">Nothing leaves in the next {{ \App\Livewire\WalkInBooking::DAYS }} days. Tickets can be sold as soon as a sailing is on the schedule.</p>
        @can('sailings')
            <a href="{{ route('admin.schedule.add') }}" class="btn btn-primary mt-5">Add a sailing</a>
        @endcan
    </div>
@else
    <div wire:key="counter" wire:poll.15s
        x-data="{
            age(text) {
                const [m, d, y] = (text || '').split('/').map(Number), born = new Date(y, m - 1, d), now = new Date();
                if (! /^\d\d\/\d\d\/\d{4}$/.test(text) || born.getMonth() !== m - 1 || born > now || y < 1900) return '';
                const years = now.getFullYear() - y - (now < new Date(now.getFullYear(), m - 1, d) ? 1 : 0);
                return years < 1 ? 'Under 1 year old' : years + (years === 1 ? ' year old' : ' years old');
            },
            async sell(collect) {
                await $wire.sell(collect);
                this.$nextTick(() => this.$root.querySelector('[data-error], .bo-error')?.scrollIntoView({ block: 'center' }));
            },
        }"
        class="grid gap-x-8 gap-y-6 lg:grid-cols-[minmax(0,1fr)_22rem] lg:items-start 2xl:grid-cols-[minmax(0,1fr)_25rem]">

        <div class="min-w-0 space-y-6">
            {{-- 1. The sailing --}}
            <section class="{{ $panel }}" aria-labelledby="sailing-heading">
                <div class="flex flex-wrap items-center justify-between gap-x-6 gap-y-3">
                    <h2 id="sailing-heading" class="{{ $heading }}">Where to?</h2>
                    <div class="flex flex-wrap items-center gap-2" role="group" aria-label="Leaving from">
                        <span class="text-sm text-base-content/60">From</span>
                        @foreach ($origins as $port)
                            <button type="button" wire:key="from-{{ $port }}" wire:click="$set('from', @js($port))" aria-pressed="{{ $from === $port ? 'true' : 'false' }}"
                                class="{{ $press }} min-h-11 rounded-full border px-4 text-sm font-semibold {{ $from === $port ? 'border-base-content bg-base-content text-base-100' : 'border-base-content/25 hover:border-base-content/60' }}">{{ $place($port) }}</button>
                        @endforeach
                    </div>
                </div>

                <div class="mt-5 grid grid-cols-2 gap-3 md:grid-cols-3" role="group" aria-label="Going to">
                    @foreach ($routes as $port => $trips)
                        @php $next = $at($trips->first()); @endphp
                        <button type="button" wire:key="to-{{ $port }}" wire:click="$set('to', @js($port))" aria-pressed="{{ $to === $port ? 'true' : 'false' }}"
                            class="{{ $press }} min-w-0 rounded-2xl border p-4 text-left {{ $to === $port ? 'border-base-content [box-shadow:4px_4px_0_0_oklch(var(--bc))]' : 'border-base-300 hover:border-base-content/60' }}">
                            <span class="block truncate font-display text-xl font-bold leading-tight sm:text-2xl">{{ $place($port) }}</span>
                            <span class="mt-1 block text-sm text-base-content/70">Next {{ $next->isToday() ? 'today' : ($next->isTomorrow() ? 'tomorrow' : $next->format('M j')) }}, {{ $next->format('g:i A') }}</span>
                        </button>
                    @endforeach
                </div>

                <div class="mt-5 grid grid-cols-4 gap-2 sm:grid-cols-7" role="group" aria-label="Day">
                    @foreach ($calendar as $date)
                        @php $d = $date->toDateString(); $sails = $days[$d] ?? 0; $shown = $d === $day; @endphp
                        <button type="button" wire:key="day-{{ $d }}" wire:click="$set('day', '{{ $d }}')" aria-pressed="{{ $shown ? 'true' : 'false' }}" @disabled(! $sails)
                            aria-label="{{ $date->format('l, F j') }}, {{ $sails ? $sails . ' ' . Str::plural('sailing', $sails) : 'no sailings' }}"
                            class="{{ $press }} flex min-h-[4.25rem] flex-col items-center justify-center rounded-2xl border px-1 {{ $shown ? 'border-primary bg-primary text-primary-content' : ($sails ? 'border-base-300 hover:border-base-content' : 'cursor-not-allowed border-dashed border-base-300 text-base-content/40') }}">
                            <span class="text-xs font-medium">{{ $loop->first ? 'Today' : $date->format('D') }}</span>
                            <span class="font-display text-2xl font-bold leading-tight">{{ $date->format($date->day === 1 ? 'M j' : 'j') }}</span>
                        </button>
                    @endforeach
                </div>

                @error('scheduleId')<p role="alert" data-error class="mt-4 rounded-2xl border border-error bg-error/10 p-4 text-sm font-medium">{{ $message }}</p>@enderror

                <div class="mt-5 space-y-4 transition-opacity duration-150" wire:loading.class="opacity-40" wire:target="from, to, day">
                    @foreach ($sailings as $s)
                        @php
                            $departs = $at($s);
                            $arrives = \Carbon\Carbon::parse("{$s->arrival_date} {$s->arrival_time}", 'Asia/Manila');
                            $minutes = $departs->diffInMinutes($arrives);
                            $chosen = $sailing?->id === $s->id;
                        @endphp
                        <article wire:key="sailing-{{ $s->id }}" aria-label="{{ $departs->format('g:i A') }} sailing on {{ $s->ferries->name }}"
                            class="group overflow-hidden rounded-2xl border transition-shadow duration-150 motion-reduce:transition-none {{ $chosen ? 'border-base-content [box-shadow:4px_4px_0_0_oklch(var(--bc))]' : 'border-base-300' }}">
                            <div class="grid sm:grid-cols-[11rem_minmax(0,1fr)]">
                                <div class="relative h-28 bg-base-200 sm:h-auto">
                                    <img src="{{ asset('ferries/' . ($s->ferries->image ?: 'default.png')) }}" alt="" class="absolute inset-0 size-full object-cover">
                                    <p class="absolute inset-x-0 bottom-0 bg-black/55 px-3 py-1.5 text-sm font-semibold text-white">{{ $s->ferries->name }}</p>
                                </div>
                                <div class="grid grid-cols-[auto_minmax(2.5rem,1fr)_auto] items-center gap-x-3 px-4 py-5 sm:gap-x-6 sm:px-6">
                                    <div>
                                        <p class="whitespace-nowrap font-display text-3xl font-bold leading-none tracking-tight tabular-nums sm:text-4xl">{{ $departs->format('g:i') }}<span class="ml-1 text-sm font-semibold tracking-normal text-base-content/60">{{ $departs->format('A') }}</span></p>
                                        <p class="mt-1.5 text-sm text-base-content/70">{{ $place($s->departure_port) }}</p>
                                    </div>
                                    <div class="text-center">
                                        <p class="whitespace-nowrap text-xs font-medium text-base-content/70">{{ intdiv($minutes, 60) }}h {{ str_pad($minutes % 60, 2, '0', STR_PAD_LEFT) }}m</p>
                                        <div class="relative mt-1 h-5" aria-hidden="true">
                                            <span class="absolute inset-x-0 top-1/2 border-t-2 border-dashed border-base-300"></span>
                                            <svg viewBox="0 0 24 24" fill="currentColor" class="absolute top-0 size-5 bg-base-100 text-primary transition-[left] duration-700 ease-in-out motion-reduce:transition-none {{ $chosen ? 'left-[calc(100%-1.25rem)]' : 'left-0 group-hover:left-[calc(100%-1.25rem)]' }}">{!! $ferryIcon !!}</svg>
                                        </div>
                                    </div>
                                    <div class="text-right">
                                        <p class="whitespace-nowrap font-display text-3xl font-bold leading-none tracking-tight tabular-nums sm:text-4xl">{{ $arrives->format('g:i') }}<span class="ml-1 text-sm font-semibold tracking-normal text-base-content/60">{{ $arrives->format('A') }}</span></p>
                                        <p class="mt-1.5 text-sm text-base-content/70">{{ $place($s->arrival_port) }}{{ $arrives->isSameDay($departs) ? '' : ', ' . $arrives->format('D') }}</p>
                                    </div>
                                </div>
                            </div>
                            <div class="grid gap-3 border-t border-base-300 p-3 sm:grid-cols-2 sm:p-4" role="group" aria-label="Class on the {{ $departs->format('g:i A') }} sailing">
                                @foreach ($s->ferries->fares as $fare)
                                    @php
                                        $free = $left[$s->id][$fare->type];
                                        $picked = $chosen && collect($party)->contains('class', $fare->type);
                                        $call = "choose({$s->id}, " . \Illuminate\Support\Js::from($fare->type) . ')';
                                    @endphp
                                    <button type="button" wire:key="fare-{{ $s->id }}-{{ $fare->id }}" wire:click="{{ $call }}" aria-pressed="{{ $picked ? 'true' : 'false' }}" @disabled(! $free)
                                        class="{{ $press }} flex min-h-[4.5rem] items-center gap-3 rounded-2xl border-2 px-4 py-3 text-left {{ $picked ? 'border-primary bg-primary/10' : ($free ? 'border-base-300 hover:border-base-content' : 'cursor-not-allowed border-dashed border-base-300 bg-base-200') }}">
                                        <span class="min-w-0 flex-1">
                                            <span class="block font-display text-lg font-bold leading-tight">{{ $fare->type }}</span>
                                            <span class="block text-sm {{ $free <= 5 ? 'font-semibold text-error' : 'text-base-content/70' }}">{{ $free ? "{$free} of {$fare->seats} seats left" : 'Sold out' }}</span>
                                        </span>
                                        <span class="whitespace-nowrap font-display text-xl font-bold tabular-nums {{ $free ? '' : 'text-base-content/40 line-through' }}">{{ $money($fare->price) }}</span>
                                    </button>
                                @endforeach
                            </div>
                        </article>
                    @endforeach
                </div>
            </section>

            {{-- 2. Who travels --}}
            <section class="{{ $panel }}" aria-labelledby="party-heading">
                <h2 id="party-heading" class="{{ $heading }}">Who is travelling?</h2>
                <p class="mt-1 text-sm text-base-content/70">Names as on the ID. A discount counts only for the passenger who has it, so check that person's ID.</p>

                <ol class="mt-5 space-y-4">
                    @foreach ($party as $i => $passenger)
                        <li wire:key="passenger-{{ $i }}" class="rounded-2xl border border-base-300 p-4">
                            <div class="flex min-h-11 items-center gap-3">
                                <span class="grid size-9 shrink-0 place-items-center rounded-full bg-base-content font-display font-bold text-base-100" aria-hidden="true">{{ $i + 1 }}</span>
                                <p class="min-w-0 flex-1 truncate font-display text-lg font-bold capitalize" x-text="[$wire.party[{{ $i }}]?.first, $wire.party[{{ $i }}]?.last].filter(Boolean).join(' ') || 'Passenger {{ $i + 1 }}'">Passenger {{ $i + 1 }}</p>
                                @if (count($party) > 1)
                                    <button type="button" wire:click="removePassenger({{ $i }})" aria-label="Remove passenger {{ $i + 1 }}" class="{{ $press }} grid size-11 place-items-center rounded-xl text-base-content/60 hover:bg-base-200 hover:text-error">
                                        @include('livewire.fleet.icon', ['name' => 'x'])
                                    </button>
                                @endif
                            </div>

                            <div class="mt-3 grid gap-3 sm:grid-cols-3">
                                @foreach (['first' => 'First name', 'middle' => 'Middle name, optional', 'last' => 'Last name'] as $key => $label)
                                    <div>
                                        <label class="{{ $box("party.$i.$key") }}">
                                            <span class="{{ $caption }}">{{ $label }}</span>
                                            <input type="text" @if ($loop->parent->first && $loop->first) data-first @endif wire:model="party.{{ $i }}.{{ $key }}" maxlength="255" autocomplete="off" class="{{ $input }} capitalize">
                                        </label>
                                        @error("party.$i.$key")<p data-error class="{{ $error }}">{{ $message }}</p>@enderror
                                    </div>
                                @endforeach
                            </div>

                            <div class="mt-3 grid gap-x-3 gap-y-4 sm:grid-cols-3">
                                <div>
                                    <label class="{{ $box("party.$i.birthday") }}">
                                        <span class="flex justify-between gap-2 {{ $caption }}">Birthday <span class="text-base-content" x-text="age($wire.party[{{ $i }}]?.birthday)"></span></span>
                                        <input type="text" inputmode="numeric" wire:model="party.{{ $i }}.birthday" x-mask="99/99/9999" placeholder="mm/dd/yyyy" autocomplete="off" class="{{ $input }} tabular-nums">
                                    </label>
                                    @error("party.$i.birthday")<p data-error class="{{ $error }}">{{ $message }}</p>@enderror
                                </div>
                                <x-bo.segmented name="gender-{{ $i }}" label="Sex" :options="['Male' => 'Male', 'Female' => 'Female']" wire:model="party.{{ $i }}.gender" class="sm:col-span-2" />
                            </div>

                            <div class="mt-4 flex flex-wrap gap-x-8 gap-y-4 border-t border-base-300 pt-4">
                                @if ($sailing)
                                    {{-- Sold-out classes are left out, except the one this passenger already has --}}
                                    <x-bo.segmented name="class-{{ $i }}" label="Class" wire:model.live="party.{{ $i }}.class"
                                        :options="$sailing->ferries->fares->pluck('type', 'type')->filter(fn ($type) => $left[$sailing->id][$type] || $type === $passenger['class'])->all()" />
                                @endif
                                <x-bo.segmented name="discount-{{ $i }}" label="Discount" wire:model.live="party.{{ $i }}.discount"
                                    :options="collect(\App\Models\Passenger::discounts())->filter(fn ($share, $type) => $share || $type === 'Regular')->map(fn ($share, $type) => $share ? $type . ' -' . round($share * 100, 2) . '%' : 'None')->all()" />
                            </div>
                        </li>
                    @endforeach
                </ol>

                @if (count($party) < \App\Models\Setting::get('max_passengers'))
                    <button type="button" wire:click="addPassenger" class="{{ $press }} mt-4 flex min-h-14 w-full items-center justify-center gap-2 rounded-2xl border-2 border-dashed border-base-content/30 font-semibold hover:border-base-content">
                        @include('livewire.fleet.icon', ['name' => 'plus'])
                        Add a passenger
                    </button>
                @endif
            </section>

            {{-- 3. Vehicles and cargo --}}
            @if ($rates->isNotEmpty())
                <section class="{{ $panel }}" aria-labelledby="cargo-heading">
                    <div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
                        <h2 id="cargo-heading" class="{{ $heading }}">Vehicles and cargo</h2>
                        @if ($room)
                            <p class="text-sm text-base-content/70">Cargo Deck:{{ \App\Models\BookingCargo::amount($room['deck']['spaces']['left']) }} of {{ \App\Models\BookingCargo::amount($room['deck']['spaces']['limit']) }} spaces free</p>
                        @endif
                    </div>
                    @if ($full = $errors->first('cargo') ?: $tooMuch)
                        <p role="alert" data-error class="mt-4 rounded-2xl border border-error bg-error/10 p-4 text-sm font-medium">{{ $full }}</p>
                    @endif

                    <div class="mt-3 grid gap-x-10 xl:grid-cols-2">
                        @foreach (\App\Models\CargoRate::CATEGORIES as $category => $label)
                            @continue(empty($rates[$category]))
                            <ul class="divide-y divide-base-300" aria-label="{{ $label }}">
                                @foreach ($rates[$category] as $rate)
                                    @php $quantity = (int) ($cargo[$rate->id]['quantity'] ?? 0); @endphp
                                    <li wire:key="rate-{{ $rate->id }}" class="py-3">
                                        <div class="flex items-center justify-between gap-3">
                                            <p class="min-w-0">
                                                <span class="block font-medium">{{ $rate->name }}</span>
                                                <span class="block text-sm tabular-nums text-base-content/70">{{ implode(', ', array_filter([$rate->type(), $money($rate->price), $rate->note])) }}</span>
                                            </p>
                                            <div class="flex shrink-0 items-center rounded-xl border-2 {{ $quantity ? 'border-primary' : 'border-base-content/25' }}">
                                                <button type="button" wire:click="$set('cargo.{{ $rate->id }}.quantity', {{ max(0, $quantity - 1) }})" @disabled(! $quantity) aria-label="One fewer: {{ $rate->name }}" class="{{ $press }} grid size-11 place-items-center rounded-lg text-xl font-bold enabled:hover:bg-base-200 disabled:opacity-25">&minus;</button>
                                                <span class="w-8 text-center font-display text-lg font-bold tabular-nums" aria-live="polite">{{ $quantity }}</span>
                                                <button type="button" wire:click="$set('cargo.{{ $rate->id }}.quantity', {{ $quantity + 1 }})" @disabled($quantity >= $rate->most()) aria-label="One more: {{ $rate->name }}" class="{{ $press }} grid size-11 place-items-center rounded-lg text-xl font-bold enabled:hover:bg-base-200 disabled:opacity-25">+</button>
                                            </div>
                                        </div>
                                        @if ($quantity)
                                            <label class="{{ $box("cargo.{$rate->id}.details") }} mt-3">
                                                <span class="{{ $caption }}">{{ $rate->needsPlate() ? Str::plural('Plate number', $quantity) : 'What is it, optional' }}</span>
                                                <input type="text" wire:model="cargo.{{ $rate->id }}.details" maxlength="120" autocomplete="off" class="{{ $input }}">
                                            </label>
                                            @error("cargo.{$rate->id}.details")<p data-error class="{{ $error }}">{{ $message }}</p>@enderror
                                            @if ($category === 'cargo' && \App\Models\CargoRate::hasLimits())
                                                <label class="{{ $box("cargo.{$rate->id}.kg") }} mt-3">
                                                    <span class="{{ $caption }}">Weight in kg, if you weighed it</span>
                                                    <input type="text" inputmode="numeric" wire:model.blur="cargo.{{ $rate->id }}.kg" maxlength="6" autocomplete="off" class="{{ $input }}">
                                                </label>
                                                @error("cargo.{$rate->id}.kg")<p data-error class="{{ $error }}">{{ $message }}</p>@enderror
                                            @endif
                                        @endif
                                        @error("cargo.{$rate->id}.quantity")<p data-error class="{{ $error }}">{{ $message }}</p>@enderror
                                    </li>
                                @endforeach
                            </ul>
                        @endforeach
                    </div>
                </section>
            @endif

            {{-- 4. Contact --}}
            <section class="{{ $panel }}" aria-labelledby="contact-heading">
                <h2 id="contact-heading" class="{{ $heading }}">Who do we call?</h2>
                <p class="mt-1 text-sm text-base-content/70">For changes to the sailing. With an email address they also get the ticket online.</p>
                <div class="mt-5 grid gap-3 sm:grid-cols-2">
                    @foreach ([
                        'phone' => ['Mobile number', '09171234567', 'tel'],
                        'address' => ['Town or city', '', 'text'],
                        'name' => ['Name, if not passenger 1', 'Same as passenger 1', 'text'],
                        'email' => ['Email, optional', '', 'email'],
                    ] as $key => [$label, $placeholder, $type])
                        <div>
                            <label class="{{ $box("contact.$key") }}">
                                <span class="{{ $caption }}">{{ $label }}</span>
                                <input type="{{ $type }}" wire:model="contact.{{ $key }}" placeholder="{{ $placeholder }}" maxlength="{{ $key === 'phone' ? 11 : 255 }}" autocomplete="off" class="{{ $input }}">
                            </label>
                            @error("contact.$key")<p data-error class="{{ $error }}">{{ $message }}</p>@enderror
                        </div>
                    @endforeach
                </div>
            </section>
        </div>

        {{-- The ticket, filled in as the sale goes on --}}
        <aside class="min-w-0 lg:sticky lg:top-20" aria-labelledby="ticket-heading">
            <div class="overflow-hidden rounded-3xl border border-base-content/60 bg-base-100">
                <div class="flex h-1.5" aria-hidden="true">
                    @foreach ($stripes as $stripe)<span class="flex-1" style="background:{{ $stripe }}"></span>@endforeach
                </div>
                <div class="p-5">
                    <h2 id="ticket-heading" class="font-display text-2xl font-bold leading-tight tracking-tight">{{ $place($from) }} to {{ $place($to) }}</h2>
                    @if ($sailing)
                        <p class="mt-1 font-medium">{{ $at($sailing)->format('g:i A, D, M j') }}</p>
                        <p class="text-sm text-base-content/70">{{ $sailing->ferries->name }}</p>
                    @else
                        <p class="mt-1 text-sm text-base-content/70">Choose a class on a sailing to price the ticket.</p>
                    @endif
                </div>

                <div class="relative" aria-hidden="true">
                    <span class="absolute -left-3 top-1/2 size-6 -translate-y-1/2 rounded-full border border-base-content/60 bg-base-200"></span>
                    <span class="absolute -right-3 top-1/2 size-6 -translate-y-1/2 rounded-full border border-base-content/60 bg-base-200"></span>
                    <div class="mx-5 border-t-2 border-dashed border-base-300"></div>
                </div>

                <ul class="space-y-2 p-5 text-sm">
                    @foreach ($party as $i => $passenger)
                        <li wire:key="line-{{ $i }}">
                            <p class="flex items-baseline justify-between gap-3">
                                <span class="min-w-0 truncate font-semibold capitalize" x-text="[$wire.party[{{ $i }}]?.first, $wire.party[{{ $i }}]?.last].filter(Boolean).join(' ') || 'Passenger {{ $i + 1 }}'">Passenger {{ $i + 1 }}</span>
                                <span class="whitespace-nowrap tabular-nums">{{ $money($totals['prices'][$passenger['class']] ?? 0) }}</span>
                            </p>
                            @if ($sailing)<p class="text-base-content/70">{{ $passenger['class'] }}</p>@endif
                            @if ($totals['discounts'][$i] > 0)
                                <p class="flex items-baseline justify-between gap-3 font-medium text-success">
                                    <span>{{ \App\Models\Passenger::FARE_TYPES[$passenger['discount']]['label'] }} discount</span>
                                    <span class="whitespace-nowrap tabular-nums">- {{ $money($totals['discounts'][$i]) }}</span>
                                </p>
                            @endif
                        </li>
                    @endforeach
                    @foreach ($totals['cargo'] as $line)
                        <li wire:key="cargo-line-{{ $line->cargo_rate_id }}" class="flex items-baseline justify-between gap-3">
                            <span class="min-w-0 font-semibold">{{ $line->quantity }} &times; {{ $line->name }}</span>
                            <span class="whitespace-nowrap tabular-nums">{{ $money($line->total) }}</span>
                        </li>
                    @endforeach
                </ul>

                {{-- The money itself is taken on the cashier screen under Payments --}}
                <div id="payment" class="scroll-mt-20 border-t border-base-300 bg-base-200/60 p-5">
                    <div class="flex items-baseline justify-between gap-3">
                        <p class="text-sm font-medium">Total</p>
                        <p class="whitespace-nowrap font-display text-4xl font-extrabold leading-none tracking-tight tabular-nums" aria-live="polite">{{ $money($totals['due']) }}</p>
                    </div>

                    @can('collect')
                        <button type="button" x-on:click="sell(true)" wire:loading.attr="disabled" wire:target="sell" class="btn btn-primary btn-block mt-5 !h-14 text-base">
                            <span wire:loading.remove wire:target="sell">Save and take payment</span>
                            <span wire:loading wire:target="sell">Checking seats…</span>
                        </button>
                    @endcan
                    <button type="button" x-on:click="sell(false)" wire:loading.attr="disabled" wire:target="sell" class="btn {{ Gate::allows('collect') ? 'btn-outline mt-3' : 'btn-primary mt-5 !h-14 text-base' }} btn-block">Save, they pay later</button>

                    @php $hold = now('Asia/Manila')->addMinutes(\App\Models\Booking::counterHoldMinutes()); @endphp
                    <p class="mt-4 text-sm text-base-content/70">
                        Unpaid seats are held until <strong class="text-base-content">{{ ($sailing ? $hold->min($at($sailing)) : $hold)->format('g:i A, D, M j') }}</strong>.
                    </p>
                    @if ($errors->any())
                        <p role="alert" class="{{ $error }}">Not saved yet. {{ $errors->first() }}</p>
                    @endif
                </div>
            </div>
        </aside>

        {{-- Phones: the total stays in sight, one tap from the payment --}}
        <div class="sticky bottom-0 z-20 -mx-4 flex items-center justify-between gap-3 border-t border-base-300 bg-base-100 px-4 py-3 lg:hidden">
            <p class="min-w-0">
                <span class="block text-xs text-base-content/60">{{ count($party) }} {{ Str::plural('passenger', count($party)) }}</span>
                <span class="block font-display text-2xl font-bold leading-tight tabular-nums">{{ $money($totals['due']) }}</span>
            </p>
            <a href="#payment" class="btn btn-outline">Review and save</a>
        </div>
    </div>
@endif
</div>
