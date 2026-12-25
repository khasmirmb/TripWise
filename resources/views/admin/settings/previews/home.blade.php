{{-- The home page as a phone shows it. Text and photo follow the fields; a section leaves when it is switched off --}}
<p class="mb-3 font-display text-xl font-bold">Home page on a phone</p>
<div class="overflow-hidden rounded-3xl border-2 border-base-content bg-base-100">
    <div class="flex items-center gap-2 border-b border-base-300 px-5 py-3">
        <svg class="size-7" aria-hidden="true"><use href="#tripwise-mark" /></svg>
        <span class="font-display text-xl font-extrabold tracking-tight">{{ config('app.name', 'TripWise') }}</span>
    </div>
    <p x-show="f.hero_style !== 'sea'" class="break-words px-5 pb-5 pt-6 font-display text-4xl font-extrabold leading-none tracking-tight" x-text="f.hero_title || 'Your headline'"></p>

    <img x-show="f.hero_style === 'photo'" :src="photos.hero_photo" src="{{ $photos['hero_photo'] }}" :alt="f.hero_photo_alt" class="h-52 w-full bg-base-300 object-cover object-[50%_62%]">
    {{-- Still stand-ins: the real map and sea are too heavy to run beside a form --}}
    @foreach (['map' => ['Route map', 'Your ports and the ferries between them are drawn here on the real page.'], 'sea' => ['Living sea', 'A moving 3D sea fills this space on the real page.']] as $style => [$name, $what])
        <div x-show="f.hero_style === '{{ $style }}'" class="grid h-52 content-start gap-1 bg-secondary/20 px-5 pt-12 text-center">
            <p class="font-display text-2xl font-extrabold tracking-tight">{{ $name }}</p>
            <p class="text-sm text-base-content/70">{{ $what }}</p>
        </div>
    @endforeach

    <div class="relative -mt-8 px-5 pb-6">
        <div class="rounded-2xl border-2 border-base-content bg-base-100 shadow-[4px_4px_0_0_oklch(var(--bc))]" aria-hidden="true">
            @foreach (['From', 'To', 'Day'] as $part)
                <p class="{{ $loop->first ? '' : 'border-t-2 border-dashed border-base-content/25' }} px-4 py-2.5 font-semibold text-base-content/70">{{ $part }}</p>
            @endforeach
            <p class="m-2 rounded-xl bg-primary py-3 text-center font-bold text-primary-content">Find my ferry</p>
        </div>
        <p class="mt-4 break-words text-sm text-base-content/60" x-show="f.hero_style === 'photo' && f.hero_caption">Photo: <span x-text="f.hero_caption"></span></p>
    </div>

    @foreach (['sailings' => 'The next ferries, with prices and seats left', 'fleet' => 'Every ferry with its photo and decks', 'steps' => 'The steps from search to boarding', 'manage' => 'Find a booking by its reference and email'] as $part => $what)
        @continue(! isset($fields["show_$part"], $fields["{$part}_title"]))
        <div x-show="f.show_{{ $part }}" class="border-t border-base-300 px-5 py-6 {{ $loop->odd ? 'bg-base-200' : '' }}">
            <p class="break-words font-display text-2xl font-extrabold leading-tight tracking-tight" x-text="f.{{ $part }}_title"></p>
            <p class="mt-1 text-sm text-base-content/70">{{ $what }}</p>
        </div>
    @endforeach
</div>
