{{-- Page heading: <x-bo.page title="Bookings" lede="One plain sentence."> <x-slot:actions><a class="btn btn-primary">Add booking</a></x-slot:actions> </x-bo.page> --}}
@props(['title', 'lede' => null, 'actions' => null])

<header {{ $attributes->class('flex flex-wrap items-end justify-between gap-x-10 gap-y-5 pb-2') }}>
    <div class="min-w-0 max-w-3xl">
        <h1 class="break-words font-display text-4xl font-extrabold tracking-tight lg:text-5xl">{{ $title }}</h1>
        @if ($lede)
            <p class="mt-2 max-w-prose text-base-content/70 lg:text-lg">{{ $lede }}</p>
        @endif
        {{ $slot }}
    </div>
    @if ($actions)
        <div class="flex flex-wrap items-center gap-3">{{ $actions }}</div>
    @endif
</header>
