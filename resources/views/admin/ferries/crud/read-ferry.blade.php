{{-- Ferry detail: photo, description, fares per accommodation and deck plans. Expects $ferry. --}}
<dialog id="read-ferry{{ $ferry->id }}" class="modal text-left">
    <div class="modal-box w-11/12 max-w-4xl space-y-6">
        <div class="flex flex-col gap-4 sm:flex-row">
            <img class="h-40 w-full rounded-lg object-cover sm:w-56" loading="lazy" src="{{ asset('ferries/' . ($ferry->image ?: 'default.png')) }}" alt="{{ $ferry->name }}">
            <div class="space-y-2">
                <h3 class="text-xl font-bold">{{ $ferry->name }}</h3>
                <p class="text-sm text-base-content/70">Capacity: <span class="font-semibold text-base-content">{{ $ferry->capacity }} seats</span></p>
                <p class="whitespace-pre-line">{{ $ferry->description ?: 'No description.' }}</p>
            </div>
        </div>

        <div class="space-y-3">
            <h4 class="font-semibold">Fares</h4>
            @forelse ($ferry->fares as $fare)
                <div class="rounded-lg border border-base-300 p-3">
                    <div class="flex flex-wrap items-baseline justify-between gap-2">
                        <span class="font-semibold">{{ $fare->type }}</span>
                        <span>₱ {{ number_format($fare->price, 2) }} <span class="text-base-content/70">· {{ $fare->seats }} seats</span></span>
                    </div>
                    <div class="mt-3 flex gap-2 overflow-x-auto snap-x">
                        @foreach ([$fare->fare_image1, $fare->fare_image2, $fare->fare_image3] as $image)
                            <img class="h-28 w-40 shrink-0 snap-start rounded-lg object-cover" loading="lazy" src="{{ $image ? asset('ferries/' . $image) : asset('images/no_image.png') }}" alt="{{ $fare->type }} photo {{ $loop->iteration }}">
                        @endforeach
                    </div>
                </div>
            @empty
                <p class="text-base-content/70">This ferry has no fares yet.</p>
            @endforelse
        </div>

        <div class="space-y-3">
            <h4 class="font-semibold">Deck plans</h4>
            <div class="flex gap-2 overflow-x-auto snap-x">
                @foreach (['Upper deck' => $ferry->upper, 'Middle deck' => $ferry->middle, 'Lower deck' => $ferry->lower] as $deck => $image)
                    {{-- div, not figure: daisyUI turns every figure inside a .card (the table card) into a flex row --}}
                    <div class="w-72 shrink-0 snap-start">
                        <img class="h-44 w-full rounded-lg border border-base-300 object-contain" loading="lazy" src="{{ $image ? asset('ferries/' . $image) : asset('images/no_image.png') }}" alt="{{ $deck }} plan of {{ $ferry->name }}">
                        <p class="mt-1 text-center text-sm text-base-content/70">{{ $deck }}</p>
                    </div>
                @endforeach
            </div>
        </div>

        <div class="modal-action">
            <form method="dialog"><button class="btn">Close</button></form>
        </div>
    </div>
    <form method="dialog" class="modal-backdrop"><button>close</button></form>
</dialog>
