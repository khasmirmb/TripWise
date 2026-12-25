{{-- Flash messages for back-office pages: @include('admin.components.flash') --}}
@php
    $tones = [
        'success' => ['border-success','text-success', 'M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z'],
        'info' => ['border-base-content','text-info', 'm11.25 11.25.041-.02a.75.75 0 0 1 1.063.852l-.708 2.836a.75.75 0 0 0 1.063.853l.041-.021M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9-3.75h.008v.008H12V8.25Z'],
        'error' => ['border-error','text-error', 'M12 9v3.75m9-.75a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 3.75h.008v.008H12v-.008Z'],
    ];
    $flashes = [];
    foreach (['success' => 'success', 'status' => 'success', 'message' => 'info', 'error' => 'error'] as $key => $tone) {
        if (session($key)) {
            $flashes[] = [$tone, session($key)];
        }
    }
    if ($errors->any()) {
        $flashes[] = ['error', 'Please check the highlighted fields and try again.'];
    }
@endphp
@foreach ($flashes as [$tone, $text])
    <div role="{{ $tone === 'error' ? 'alert' : 'status' }}" class="flex items-center gap-3 rounded-2xl border-2 bg-base-100 py-2 pl-4 pr-2 font-semibold {{ $tones[$tone][0] }}">
        <svg class="size-6 shrink-0 {{ $tones[$tone][1] }}" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $tones[$tone][2] }}" /></svg>
        <span class="min-w-0 flex-1 [overflow-wrap:anywhere]">{{ $text }}</span>
        <button type="button" onclick="this.parentElement.remove()" class="grid size-11 shrink-0 place-items-center rounded-xl text-base-content/60 transition duration-150 ease-out hover:bg-base-content/5 hover:text-base-content active:scale-95 focus-visible:outline focus-visible:outline-2 focus-visible:outline-primary" aria-label="Dismiss message">
            <svg class="size-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" d="m6 6 12 12M18 6 6 18" /></svg>
        </button>
    </div>
@endforeach
