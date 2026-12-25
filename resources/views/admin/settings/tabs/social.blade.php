{{-- One address per network, with the public footer drawn beside the fields --}}
<div x-data="{ links: @js($links->map(fn ($url, $name) => (string) old($name, $url))) }">
    <div class="{{ $card }} grid gap-8 xl:grid-cols-2 xl:gap-12">
        <form action="{{ route('admin.socials.update') }}" method="POST" class="grid content-start gap-5" x-on:submit="dirty = false" x-effect="dirty = JSON.stringify(links) !== JSON.stringify(@js($links))">
            @csrf
            @foreach ($links as $name => $url)
                @php $error = $errors->socials->first($name); @endphp
                <div>
                    <label for="social-{{ $name }}" class="{{ $field }}">{{ ucfirst($name) }}</label>
                    <input id="social-{{ $name }}" type="url" inputmode="url" name="{{ $name }}" value="{{ old($name, $url) }}" x-model="links.{{ $name }}" maxlength="255"
                        placeholder="https://www.{{ $name }}.com/your-page" class="input w-full {{ $error ? 'input-error' : '' }}" @if ($error) aria-invalid="true" aria-describedby="social-{{ $name }}-error" @endif>
                    @if ($error) <p id="social-{{ $name }}-error" class="mt-1.5 text-sm font-medium text-error">{{ $error }}</p> @endif
                </div>
            @endforeach
            <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
                <button type="submit" class="btn btn-primary">Save links</button>
                <p class="text-sm font-semibold" role="status" x-text="dirty ? 'Not saved yet' : ''"></p>
            </div>
        </form>

        <div>
            <h3 class="font-display text-xl font-bold">In the footer</h3>
            <div class="mt-3 rounded-xl border border-base-300 bg-base-200 p-6">
                <div class="flex items-center gap-3">
                    <svg class="size-9" aria-hidden="true"><use href="#tripwise-mark" /></svg>
                    <span class="font-display text-3xl font-extrabold leading-none tracking-tight">{{ config('app.name', 'TripWise') }}</span>
                </div>
                <p class="mt-6 font-display text-lg font-bold">Follow us</p>
                {{-- The footer's own icons; clearing or changing a field answers here at once --}}
                <div class="-ml-2 mt-2 flex min-h-9 flex-wrap gap-1" x-effect="$el.querySelectorAll('a').forEach(a => {
                    const url = links[a.ariaLabel.toLowerCase()] ?? '';
                    a.style.display = url.trim() ? '' : 'none';
                    if (/^https?:\/\//i.test(url)) a.href = url;
                })">
                    @include('partials.socials')
                </div>
            </div>
            <p class="mt-3 text-sm text-base-content/60">Each icon opens its link, so you can try them. A network you add shows up here after saving. The contact page shows the same icons.</p>
        </div>
    </div>
</div>
