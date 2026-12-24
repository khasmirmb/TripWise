@php
    // Written alongside the photos in public/images; absent until the first licensed photo is added
    $creditsFile = public_path('images/CREDITS.md');
    $markdown = is_file($creditsFile) ? file_get_contents($creditsFile) : '';

    // "[text](url)" cell of the credits table => [text, url]; a plain cell => [text, null]
    $link = fn (string $cell) => preg_match('/^\[(.+)\]\((https?:\/\/\S+)\)$/', $cell, $m) ? [$m[1], $m[2]] : [$cell, null];

    // The local copy of each credited photo, by its Commons title.
    // shortcut: matched by file name, so a photo re-uploaded in the back office loses its thumbnail here (the credit
    // line stays); move this map into CREDITS.md if photos start changing often.
    $files = [
        'To Basilan Island' => 'images/place2.jpg',
        'Grande Santa Cruz Island and Zamboanga City from Basilan Strait, Mar 2026 (1)' => 'images/bg-booking.jpg',
        'Basian by boat' => 'ferries/MV Nami_1710988969.jpg',
        'Camiguin Ferry2' => 'ferries/MV Anata_1710988642.jpeg',
        'Ferry from Hagnaya, Cebu to Santa Fe, Bantayan - panoramio' => 'ferries/MV Angela_1710988853.jpg',
        'Near-empty OceanJet vessel during the COVID-19 pandemic' => 'ferries/MV Nami_Aircon_1_1710988969.jpg',
        'MV 2GO Masigla deck D lounge (Iloilo City; 11-28-2024)' => 'ferries/MV Nami_Aircon_2_1710988969.jpg',
        'Central to Discovery Bay compartment 17-09-2020(1)' => 'ferries/MV Nami_Aircon_3_1710988969.jpg',
        'Aberdeen to Lamma Island(Yung Shue Wan) compartment 4' => 'ferries/MV Nami_Economy_1_1710988969.jpg',
        'Aberdeen to Lamma Island(Yung Shue Wan) compartment 3' => 'ferries/MV Nami_Economy_3_1710988969.jpg',
        'Aberdeen to Po Toi compartment 18-06-2016(2)' => 'ferries/MV Nami_Economy_2_1710988969.jpg',
    ];

    // Table rows: | Used for | Title | Author | Licence | Location per source | Changes |
    $photos = collect(preg_split('/\R/', $markdown))
        ->filter(fn ($line) => str_starts_with($line, '|') && ! str_contains($line, '---'))
        ->skip(1)
        ->map(fn ($line) => array_map('trim', explode('|', trim($line, " |\t"))))
        ->filter(fn ($cells) => count($cells) === 6)
        ->map(function ($cells) use ($link, $files) {
            [$usedFor, $title, $author, $licence, $location, $changes] = $cells;
            [$name, $source] = $link($title);
            [$licenceName, $licenceUrl] = $link($licence);
            $file = $files[$name] ?? null;
            $file = $file && is_file(public_path($file)) ? $file : null;

            return (object) [
                'usedFor' => $usedFor, 'title' => $name, 'source' => $source, 'author' => $author,
                'licence' => $licenceName, 'licenceUrl' => $licenceUrl, 'location' => $location, 'changes' => $changes,
                'file' => $file,
                // lets the page keep each photo's place before it has loaded
                'size' => $file ? array_slice(getimagesize(public_path($file)), 0, 2) : null,
                'group' => str_contains($usedFor, 'cabin') ? 'Cabins' : (str_contains($usedFor, 'vessel') ? 'Vessels' : 'Places'),
            ];
        })->values();

    // Everything in the file that is not the table or the title: the notes about the licences
    $notes = collect(preg_split('/\R/', $markdown))->reject(fn ($line) => str_starts_with($line, '|') || str_starts_with($line, '# '))->implode("\n");
    $groups = $photos->countBy('group');
    $chip = 'shrink-0 rounded-full border-2 px-5 py-2.5 font-semibold transition duration-150 ease-out active:scale-95 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary';
    $round = 'flex size-12 shrink-0 items-center justify-center rounded-full border-2 border-base-300 bg-base-100 transition duration-150 ease-out hover:border-base-content active:scale-90 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary';
@endphp
@include('partials.header')

@include('components.navigation')

@livewireStyles

<main class="flex-1 bg-base-200">
    <div class="mx-auto max-w-screen-xl px-4 py-12 lg:py-20"
        x-data="{
            group: 'All', open: null,
            photos: @js($photos->map(fn ($p) => ['group' => $p->group, 'file' => (bool) $p->file])),
            shows(i) { return this.group === 'All' || this.photos[i].group === this.group },
            {{-- the photos the viewer can step through: those in the current filter that have a picture --}}
            get reel() { return this.photos.map((p, i) => i).filter(i => this.shows(i) && this.photos[i].file) },
            view(i) { this.open = i; this.$refs.viewer.showModal() },
            turn(by) { const reel = this.reel; this.open = reel[(reel.indexOf(this.open) + by + reel.length) % reel.length] },
        }">

        <div class="grid gap-x-16 gap-y-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)] lg:items-end">
            <h1 class="font-display text-5xl font-extrabold leading-none tracking-tight lg:text-7xl">Photo credits</h1>
            <p class="max-w-xl text-lg text-base-content/70">The photos on this site are the work of the photographers below, used under their Creative Commons licences.</p>
        </div>

        @if ($photos->isNotEmpty())
        <div class="-mx-4 mt-10 flex gap-2 overflow-x-auto px-4 pb-2" role="group" aria-label="Show photos of">
            @foreach (['All' => $photos->count()] + $groups->all() as $name => $count)
            <button type="button" @click="group = @js($name)" :aria-pressed="group === @js($name)" class="{{ $chip }}"
                :class="group === @js($name) ? 'border-base-content bg-base-content text-base-100' : 'border-base-300 bg-base-100 hover:-translate-y-0.5 hover:border-base-content'">
                {{ $name }} <span class="tabular-nums opacity-60">{{ $count }}</span>
            </button>
            @endforeach
        </div>

        {{-- Every photo with its title, author and licence always in view: the licences require the attribution to be visible --}}
        <ul class="mt-8 gap-6 sm:columns-2 lg:columns-3">
            @foreach ($photos as $i => $photo)
            <li class="mb-6 break-inside-avoid" x-show="shows({{ $i }})" x-transition:enter="transition duration-200 ease-out motion-reduce:transition-none" x-transition:enter-start="scale-95 opacity-0">
                <figure class="overflow-hidden rounded-3xl border border-base-300 bg-base-100">
                    @if ($photo->file)
                    <button type="button" @click="view({{ $i }})" aria-label="View larger: {{ $photo->title }}"
                        class="group block w-full cursor-zoom-in overflow-hidden focus-visible:outline focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-primary">
                        <img src="{{ asset($photo->file) }}" alt="{{ $photo->title }}" width="{{ $photo->size[0] }}" height="{{ $photo->size[1] }}" loading="lazy"
                            class="h-auto w-full transition-transform duration-300 ease-out group-hover:scale-105 group-active:scale-100 motion-reduce:transition-none">
                    </button>
                    @endif
                    <figcaption class="p-5">
                        <p class="font-display text-xl font-bold leading-tight">
                            @if ($photo->source)
                            <a href="{{ $photo->source }}" target="_blank" rel="noopener noreferrer" class="underline decoration-base-300 decoration-2 underline-offset-4 transition-colors hover:decoration-base-content">{{ $photo->title }}</a>
                            @else
                            {{ $photo->title }}
                            @endif
                        </p>
                        <p class="mt-2">
                            by <span class="font-semibold">{{ $photo->author }}</span>,
                            @if ($photo->licenceUrl)
                            <a href="{{ $photo->licenceUrl }}" target="_blank" rel="noopener noreferrer license" class="link font-semibold">{{ $photo->licence }}</a>
                            @else
                            <span class="font-semibold">{{ $photo->licence }}</span>
                            @endif
                        </p>
                        <dl class="mt-4 space-y-1 border-t border-base-300 pt-4 text-sm text-base-content/70">
                            @foreach (['Used for' => $photo->usedFor, 'Taken' => $photo->location, 'Changes' => $photo->changes] as $label => $value)
                            <div class="flex gap-2">
                                <dt class="w-16 shrink-0 font-semibold text-base-content">{{ $label }}</dt>
                                <dd>{{ $value }}</dd>
                            </div>
                            @endforeach
                        </dl>
                    </figcaption>
                </figure>
            </li>
            @endforeach
        </ul>

        {{-- Larger view: arrow keys or the buttons step through the photos, Esc closes --}}
        <dialog x-ref="viewer" @close="open = null" @keydown.right="turn(1)" @keydown.left="turn(-1)" @click.self="$el.close()"
            class="m-auto w-[min(72rem,calc(100vw-2rem))] max-w-none rounded-3xl border border-base-300 bg-base-100 p-0 text-base-content backdrop:bg-black/70">
            @foreach ($photos as $i => $photo)
            @if ($photo->file)
            <figure x-show="open === {{ $i }}">
                <img src="{{ asset($photo->file) }}" alt="{{ $photo->title }}" loading="lazy" class="max-h-[70vh] w-full bg-neutral object-contain">
                <figcaption class="px-5 pt-4 sm:px-8">
                    <span class="font-display text-lg font-bold">{{ $photo->title }}</span>
                    by {{ $photo->author }}, {{ $photo->licence }}
                </figcaption>
            </figure>
            @endif
            @endforeach
            <div class="flex items-center gap-3 p-5 sm:px-8">
                <button type="button" @click="turn(-1)" class="{{ $round }}" aria-label="Previous photo">
                    <svg class="size-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5 3 12m0 0 7.5-7.5M3 12h18" /></svg>
                </button>
                <button type="button" @click="turn(1)" class="{{ $round }}" aria-label="Next photo">
                    <svg class="size-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3" /></svg>
                </button>
                <p class="tabular-nums text-base-content/70" aria-live="polite"><span x-text="reel.indexOf(open) + 1"></span> of <span x-text="reel.length"></span></p>
                <form method="dialog" class="ml-auto">
                    <button class="flex h-12 items-center rounded-full bg-base-content px-6 font-semibold text-base-100 transition duration-150 ease-out active:scale-95 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">Close</button>
                </form>
            </div>
        </dialog>

        {{-- The notes of the credits file. Rendered markdown, not user input; raw HTML in the file is stripped --}}
        <div class="mt-10 max-w-3xl border-t border-base-300 pt-8 text-base-content/70 [&_a]:link [&_p]:my-3">
            {!! Str::markdown($notes, ['html_input' => 'strip', 'allow_unsafe_links' => false]) !!}
        </div>

        @elseif ($markdown !== '')
        {{-- No table to read: show the file as it is, so no attribution is lost --}}
        <div class="mt-10 overflow-x-auto [&_a]:link [&_h1]:hidden [&_h2]:mb-2 [&_h2]:mt-8 [&_h2]:font-display [&_h2]:text-xl [&_h2]:font-bold [&_li]:ml-5 [&_li]:list-disc [&_p]:my-3 [&_p]:max-w-prose [&_td]:border-b [&_td]:border-base-300 [&_td]:p-3 [&_td]:align-top [&_th]:p-3 [&_th]:text-left">
            {!! Str::markdown($markdown, ['html_input' => 'strip', 'allow_unsafe_links' => false]) !!}
        </div>
        @else
        <p class="mt-10 border-y border-base-300 py-10 text-base-content/70">The list of photo credits is being prepared. Please check back soon.</p>
        @endif
    </div>
</main>

@livewireScripts
@include('partials.footer')
