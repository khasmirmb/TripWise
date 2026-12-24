{{-- Flash messages and validation errors of the fleet pages (ferries, schedules, seats, ports) --}}
@foreach (['success' => 'success', 'status' => 'success', 'error' => 'error'] as $key => $tone)
    @if (session($key))
        <div role="alert" class="flex items-start gap-3 rounded-xl border px-4 py-3 text-sm font-medium {{ $tone === 'success' ? 'border-success/30 bg-success/10' : 'border-error/30 bg-error/10' }}">
            <svg class="mt-px size-5 shrink-0 {{ $tone === 'success' ? 'text-success' : 'text-error' }}" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $tone === 'success' ? 'M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z' : 'M12 9v3.75m9-.75a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 3.75h.008v.008H12v-.008Z' }}" /></svg>
            <span>{{ session($key) }}</span>
        </div>
    @endif
@endforeach
@if ($errors->any())
    <div role="alert" class="flex items-start gap-3 rounded-xl border border-error/30 bg-error/10 px-4 py-3 text-sm font-medium">
        <svg class="mt-px size-5 shrink-0 text-error" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 3.75h.008v.008H12v-.008Z" /></svg>
        <ul class="list-inside list-disc">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif
