{{-- Shell of the staff sign-in and password pages: today's board of the port, and a crew pass hanging on its lanyard --}}
@php
    // The lanyard: two ends of one woven strap, as cubic curves from above the top edge down to the clip at 320,176.
    // Each vinta stripe is the curve moved sideways, so the weave follows the bend.
    $strap = function (array $curve, float $offset) {
        [$a, $b, $c, $d] = $curve;

        return 'M' . implode(' ', array_map(function ($step) use ($a, $b, $c, $d, $offset) {
            $t = $step / 48;
            $u = 1 - $t;
            $at = fn ($i) => $u ** 3 * $a[$i] + 3 * $u ** 2 * $t * $b[$i] + 3 * $u * $t ** 2 * $c[$i] + $t ** 3 * $d[$i];
            $slope = fn ($i) => $u ** 2 * ($b[$i] - $a[$i]) + 2 * $u * $t * ($c[$i] - $b[$i]) + $t ** 2 * ($d[$i] - $c[$i]);
            $length = hypot($slope(0), $slope(1)) ?: 1;

            return round($at(0) + $offset * $slope(1) / $length, 1) . ',' . round($at(1) - $offset * $slope(0) / $length, 1);
        }, range(0, 48)));
    };
    $straps = [
        [[575, -30], [625, 120], [372, 40], [330, 168]],
        [[238, -30], [246, 60], [292, 110], [310, 170]],
    ];
@endphp
@include('partials.header')

@include('components.navigation')

@livewireStyles

{{-- The condensed cut of the display face, figures only --}}
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wdth,wght@12..96,75..100,600..800&text=0123456789%3A&display=swap">
<style>
    /* The pass swings on its strap when you touch the strap, and once when something on it was wrong */
    @keyframes pass-swing { 20% { transform: rotate(2.2deg); } 45% { transform: rotate(-1.5deg); } 70% { transform: rotate(.8deg); } 88% { transform: rotate(-.3deg); } }
    .pass-swing { animation: pass-swing 1.1s ease-in-out; }
    @media (prefers-reduced-motion: reduce) { .pass-swing { animation: none; } }
    /* The footer's ferry would sail across the foot of the board */
    [data-footer-ferry] { display: none; }
</style>

<main class="grid flex-1 overflow-x-clip bg-base-200 lg:min-h-[48rem] lg:grid-cols-2">
    {{-- The square on the pass is where the photo goes: it takes the initials of the email as it is typed --}}
    <div class="flex origin-top flex-col items-center px-4 pb-16 lg:justify-start {{ $errors->any() ? 'pass-swing' : '' }}"
        x-data="{
            initials: '',
            read(field) { this.initials = field.value.split('@')[0].split(/[^a-z0-9]+/i).filter(Boolean).slice(0, 2).map((part) => part[0].toUpperCase()).join('') },
        }"
        x-init="$el.querySelector('[name=email]') && read($el.querySelector('[name=email]'))"
        @input="$event.target.name === 'email' && read($event.target)"
        @animationend.self="$el.classList.remove('pass-swing')">
        <div class="relative z-10 flex w-full max-w-[40rem] flex-col items-center" aria-hidden="true"
            @pointerover="$root.classList.add('pass-swing')" @pointerdown="$root.classList.add('pass-swing')">
            <svg class="w-full overflow-visible" viewBox="0 0 640 176" fill="none">
                @foreach ($straps as $curve)
                <path d="{{ $strap($curve, 0) }}" stroke="oklch(var(--bc))" stroke-width="48" />
                @foreach (['#d7263d', '#f2b705', '#1b9e5a', '#1769c2', '#e8590c'] as $i => $stripe)
                <path d="{{ $strap($curve, ($i - 2) * 8.8) }}" stroke="{{ $stripe }}" stroke-width="9.3" />
                @endforeach
                @endforeach
            </svg>
            <span class="-mt-3 h-5 w-20 rounded-md bg-base-content"></span>
            <span class="h-8 w-4 rounded-b-lg border-2 border-t-0 border-base-content bg-base-300"></span>
        </div>

        <div class="relative -mt-5 w-full max-w-md rounded-3xl border-2 border-base-content bg-base-100 px-5 pb-8 pt-14 [box-shadow:7px_7px_0_0_oklch(var(--bc))] sm:px-8 xl:max-w-lg xl:px-10 xl:pb-10">
            {{-- The slot the clip goes through --}}
            <span class="absolute left-1/2 top-4 h-4 w-20 -translate-x-1/2 rounded-full border-2 border-base-content bg-base-200" aria-hidden="true"></span>

            <div class="flex items-center gap-4">
                <span class="grid size-20 shrink-0 place-items-center overflow-hidden rounded-2xl border-2 border-base-content bg-base-200" aria-hidden="true">
                    <span x-cloak x-show="initials" x-text="initials" class="font-display text-3xl font-extrabold tracking-tight"></span>
                    <svg x-show="! initials" class="mt-3 size-16 text-base-content/25" viewBox="0 0 24 24" fill="currentColor"><circle cx="12" cy="8" r="4.5" /><path d="M3 23c.6-5.2 4.2-8.5 9-8.5s8.4 3.3 9 8.5Z" /></svg>
                </span>
                <h1 class="font-display text-3xl font-extrabold leading-none tracking-tight sm:text-4xl">@yield('title')</h1>
            </div>

            <div class="mt-7 space-y-5">
                @include('partials.flash')
                @yield('content')
            </div>
        </div>
    </div>

    <div class="relative lg:order-first">
        <div class="flex h-2 lg:absolute lg:inset-y-0 lg:right-0 lg:z-10 lg:h-auto lg:w-2 lg:flex-col" aria-hidden="true">
            @foreach (['#d7263d', '#f2b705', '#1b9e5a', '#1769c2', '#e8590c'] as $stripe)
            <span class="flex-1" style="background:{{ $stripe }}"></span>
            @endforeach
        </div>
        <livewire:port-board />
    </div>
</main>

@livewireScripts
@include('partials.footer')
