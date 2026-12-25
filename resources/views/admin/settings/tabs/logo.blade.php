{{-- The uploaded logo, under the Brand fields. Its own form: the file is checked and swapped in by UserController::logoUpdate --}}
<section class="{{ $card }} mt-8" x-data="{ saved: @js($logoUrl), logo: @js($logoUrl), picked: false }" x-on:beforeunload.window="if (picked) $event.preventDefault()" aria-labelledby="logo-title">
    <h3 id="logo-title" class="font-display text-2xl font-bold">Logo</h3>
    <div class="mt-5 grid gap-8 xl:grid-cols-2 xl:gap-12">
        <form action="{{ route('admin.update.logo') }}" method="POST" enctype="multipart/form-data" class="grid content-start gap-5" x-on:submit="picked = false">
            @csrf
            <x-bo.photo name="picture-upload" label="Logo" :current="$logoUrl" accept="image/png" :mb="2" required
                hint="A square PNG with a clear background, 64 to 2048 pixels, up to 2 MB."
                x-on:change="const file = $event.target.files[0]; logo = file ? URL.createObjectURL(file) : saved; picked = !! file" />
            <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
                <button type="submit" class="btn btn-primary">Save logo</button>
                <p class="text-sm font-semibold" role="status" x-text="picked ? 'Not saved yet' : ''"></p>
            </div>
        </form>

        <div class="space-y-6">
            <h4 class="font-display text-lg font-bold">Where it shows</h4>
            <div>
                {{-- A browser tab --}}
                <div class="flex items-end rounded-t-xl bg-base-300 px-3 pt-2" aria-hidden="true">
                    <span class="flex h-10 w-56 max-w-full items-center gap-2 rounded-t-lg bg-base-100 px-3 text-sm">
                        <img :src="logo" src="{{ $logoUrl }}" alt="" class="size-4 object-contain">
                        <span class="truncate">{{ config('app.name', 'TripWise') }}</span>
                    </span>
                </div>
                <p class="rounded-b-xl border border-t-0 border-base-300 px-4 py-3 text-sm text-base-content/70">On the browser tab of every page, public site and back office.</p>
            </div>
            <div class="rounded-xl border border-base-300">
                <div class="flex items-center gap-2 border-b-2 border-dashed border-base-300 px-4 py-3" aria-hidden="true">
                    <img :src="logo" src="{{ $logoUrl }}" alt="" class="size-7 object-contain">
                    <span class="font-display text-lg font-extrabold tracking-tight">{{ config('app.name', 'TripWise') }}</span>
                </div>
                <p class="px-4 py-3 text-sm text-base-content/70">In the site menu, the footer and this back office, on the My booking page, and in every email. PDF tickets carry it too{{ extension_loaded('gd') ? '' : ' once the gd extension of PHP is switched on' }}.</p>
            </div>
        </div>
    </div>
</section>
