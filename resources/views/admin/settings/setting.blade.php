{{-- Settings: one page per tab. The tabs of config/site.php are drawn by fields.blade.php, the others by a file in tabs/ --}}
@include('admin.partials.header')

@php
    $focus = 'focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary';
    $card = 'rounded-3xl border border-base-300 bg-base-100 p-5 sm:p-8';
    $field = 'mb-1.5 block text-sm font-semibold';
    $peso = fn ($amount) => '₱ ' . number_format($amount, 2);

    $logoUrl = \App\Models\Setting::logoUrl();

    $rebooking = (float) $fee->rebooking_fee;
    $charges = config('services.payment.fees');
    $methods = ['gcash' => 'GCash', 'paymaya' => 'Maya', 'grab_pay' => 'GrabPay', 'card' => 'Card'];
    $links = collect(\App\Models\Social::NETWORKS)->mapWithKeys(fn ($name) => [$name => $socials[$name] ?? '']);

    $site = config('site.tabs');
    $tabs = $site + array_filter([
        'social' => ['label' => 'Social links', 'about' => 'The icons in the footer and on the contact page. Leave one empty to take it off the site.'],
        'fees' => ['label' => 'Fees', 'about' => 'What it costs a customer to move a paid booking to another sailing.'],
        'rates' => $cargoRates ? ['label' => 'Vehicle and cargo rates', 'about' => 'Price per trip. Switch one off to stop offering it; bookings already made keep their price.'] : null,
        'classes' => ['label' => 'Accommodation classes', 'about' => 'The classes a ferry can have a fare for. Renaming one also renames it on its fares, seats and tickets.'],
    ]);

    $groups = [
        'Website' => ['brand', 'home', 'photos', 'contact', 'notice', 'social'],
        'Selling' => ['booking', 'terminal', 'payments', 'discounts', 'fees', 'rates', 'classes'],
    ];
    // A tab added to config/site.php shows up without being named here
    array_push($groups['Website'], ...array_diff(array_keys($tabs), ...array_values($groups)));

    $tab = isset($tabs[$tab]) ? $tab : 'brand';
@endphp

<x-bo.page title="Settings" lede="How the public site looks, and how tickets are sold." />

<div class="grid items-start gap-6 lg:grid-cols-[13rem_minmax(0,1fr)] xl:grid-cols-[15rem_minmax(0,1fr)] xl:gap-10"
    x-data="{ dirty: false }" x-on:beforeunload.window="if (dirty) $event.preventDefault()">

    {{-- Phones pick the page from a list; from 1024px the menu stays beside it --}}
    <div class="lg:hidden">
        <x-bo.select name="settings_page" label="Settings page" :value="$tab" required
            :options="collect($groups)->flatMap(fn ($keys, $group) => collect($keys)->filter(fn ($key) => isset($tabs[$key]))->mapWithKeys(fn ($key) => [$key => ['label' => $tabs[$key]['label'], 'hint' => $group]]))->all()"
            x-on:change="if ($event.target.value) location = '{{ route('admin.settings') }}/' + $event.target.value" />
    </div>
    <nav aria-label="Settings pages" class="sticky top-24 hidden max-h-[calc(100dvh-7rem)] space-y-4 overflow-y-auto pb-2 pr-2 lg:block">
        @foreach ($groups as $group => $keys)
            <div>
                <h2 class="px-4 font-display text-lg font-bold" id="settings-{{ Str::slug($group) }}">{{ $group }}</h2>
                <ul class="mt-1 space-y-1" aria-labelledby="settings-{{ Str::slug($group) }}">
                    @foreach ($keys as $key)
                        @continue(! isset($tabs[$key]))
                        <li>
                            <a href="{{ route('admin.settings', $key) }}" @if ($key === $tab) aria-current="page" @endif
                                @class([
                                    'flex min-h-11 flex-col justify-center rounded-2xl border-2 px-4 py-1.5 leading-snug transition duration-150 ease-out active:scale-[.98] motion-reduce:transition-none ' . $focus,
                                    'border-base-content bg-base-100 font-bold [box-shadow:4px_4px_0_0_oklch(var(--bc))]' => $key === $tab,
                                    'border-transparent font-medium text-base-content/75 hover:translate-x-1 hover:bg-base-content/10 hover:text-base-content' => $key !== $tab,
                                ])>
                                {{ $tabs[$key]['label'] }}
                                @if ($key === $tab)
                                    <span class="block text-sm font-medium text-base-content/70" x-show="dirty" x-cloak>Not saved yet</span>
                                @endif
                            </a>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endforeach
    </nav>

    <div class="min-w-0 space-y-6">
        <div>
            <h2 class="font-display text-3xl font-extrabold tracking-tight">{{ $tabs[$tab]['label'] }}</h2>
            <p class="mt-1 max-w-2xl text-base-content/70">{{ $tabs[$tab]['about'] }}</p>
        </div>

        @include('admin.components.flash')

        @if (isset($site[$tab]))
            @include('admin.settings.fields', ['fields' => $site[$tab]['fields']])
            @includeWhen($tab === 'brand', 'admin.settings.tabs.logo')
        @else
            @include("admin.settings.tabs.$tab")
        @endif
    </div>
</div>

@include('admin.partials.footer')
