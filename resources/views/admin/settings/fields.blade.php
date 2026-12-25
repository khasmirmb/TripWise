{{-- One tab of config/site.php as a form, with a live preview beside it when previews/<tab>.blade.php exists.
     Expects $fields, $tab, $canSave. The previews read `f` (what is typed now) and `photos` (address of each photo). --}}
@php
    use App\Models\Setting;

    // The browser hands back strings and booleans, so everything is compared as those
    $plain = fn (array $field, $value) => $field['type'] === 'toggle' ? (bool) $value : (string) $value;
    $retry = session()->hasOldInput();

    $f = $was = $original = $photos = $firstPhotos = [];

    foreach ($fields as $key => $item) {
        if ($item['type'] === 'photo') {
            $photos[$key] = Setting::photo($key);
            $firstPhotos[$key] = asset($item['default']);
            continue;
        }

        $was[$key] = $plain($item, Setting::get($key));
        $original[$key] = $plain($item, $item['default']);
        $f[$key] = $retry ? $plain($item, old($key)) : $was[$key];
    }

    // A switch heads a block: the fields after it, up to the next switch, belong to it
    $blocks = [];

    foreach ($fields as $key => $item) {
        if ($item['type'] === 'toggle' || ! $blocks) {
            $blocks[] = [];
        }

        $blocks[count($blocks) - 1][$key] = $item;
    }

    $preview = view()->exists("admin.settings.previews.$tab");
@endphp

@unless ($canSave)
    <p role="status" class="rounded-2xl border-2 border-dashed border-base-content/25 bg-base-100 p-4 font-medium">
        You can try everything on this page, but it cannot be saved yet. Saving starts working after the database update: run <code class="rounded bg-base-200 px-1.5 py-0.5">php artisan migrate</code> on the server once.
    </p>
@endunless

<form action="{{ route('admin.settings.save', $tab) }}" method="POST" enctype="multipart/form-data"
    class="grid items-start gap-6 {{ $preview ? 'xl:grid-cols-[minmax(0,1fr)_minmax(0,24rem)] 2xl:grid-cols-[minmax(0,1fr)_minmax(0,30rem)] 2xl:gap-10' : '' }}"
    x-data="{
        f: @js((object) $f),
        was: @js((object) $was),
        original: @js((object) $original),
        photos: @js((object) $photos),
        nowPhotos: @js((object) $photos),
        firstPhotos: @js((object) $firstPhotos),
        picked: {},
        back: {},
        saving: false,
        same(a, b) { return JSON.stringify(a) === JSON.stringify(b) },
        get changed() { return ! this.same(this.f, this.was) || [this.picked, this.back].some(map => Object.values(map).some(Boolean)) },
        // A field that holds its original text is not stored at all, so it follows the original if that ever changes
        get resets() { return Object.keys(this.f).filter(key => this.f[key] === this.original[key]).concat(Object.keys(this.back).filter(key => this.back[key])) },
        pick(key, file) {
            this.picked[key] = !! file;
            this.back[key] = false;
            this.photos[key] = file ? URL.createObjectURL(file) : this.nowPhotos[key];
        },
        putBack(key, on) {
            this.back[key] = on;
            this.photos[key] = on ? this.firstPhotos[key] : this.nowPhotos[key];
        },
        peso(n) { return '₱\u00a0' + n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) },
        num(key) { return parseFloat(this.f[key]) || 0 },
    }"
    x-effect="dirty = changed && ! saving" x-on:submit="saving = true">
    @csrf
    <template x-for="key in resets" :key="key"><input type="hidden" name="reset[]" :value="key"></template>

    <div class="min-w-0 space-y-6">
        <div class="rounded-3xl border border-base-300 bg-base-100 px-5 sm:px-8">
            @foreach ($blocks as $block)
                <div class="{{ $loop->first ? '' : 'border-t border-base-300' }} grid gap-x-6 gap-y-6 py-6 sm:py-7 {{ $tab === 'photos' ? 'sm:grid-cols-2' : '' }}">
                    @foreach ($block as $key => $item)
                        @include('admin.settings.field')
                    @endforeach
                </div>
            @endforeach
        </div>

        {{-- Comes up only when there is something to save --}}
        <div x-show="changed" x-cloak class="sticky bottom-4 z-10 flex flex-wrap items-center justify-between gap-3 rounded-2xl border-2 border-base-content bg-base-100 p-3 sm:pl-5 [box-shadow:4px_4px_0_0_oklch(var(--bc))]">
            <p class="font-semibold {{ $canSave ? 'max-sm:sr-only' : '' }}" role="status">{{ $canSave ? 'Not saved yet' : 'Cannot be saved until the database update' }}</p>
            <div class="flex gap-2 max-sm:w-full max-sm:[&>.btn-primary]:flex-1">
                <button type="button" class="btn btn-outline" x-on:click="saving = true; $nextTick(() => location.reload())" aria-label="Undo changes">Undo</button>
                <button type="submit" class="btn btn-primary" @disabled(! $canSave) :disabled="saving || @js(! $canSave)"><span x-text="saving ? 'Saving' : 'Save changes'">Save changes</span></button>
            </div>
        </div>
    </div>

    @if ($preview)
        <aside class="bo-beside min-w-0" aria-label="Preview"
            x-init="new ResizeObserver(() => document.documentElement.style.setProperty('--beside', $el.offsetHeight + 'px')).observe($el)">
            @include("admin.settings.previews.$tab")
        </aside>
    @endif
</form>
