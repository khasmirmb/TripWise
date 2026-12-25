{{-- The contact details from Settings, for the footer and the contact page. An empty one is left out; with none, nothing is drawn --}}
@php
    use App\Models\Setting;

    // [icon path, text, link or null]
    $details = array_filter([
        ($email = Setting::get('contact_email')) ? ['M21.75 6.75v10.5a2.25 2.25 0 0 1-2.25 2.25h-15a2.25 2.25 0 0 1-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0 0 19.5 4.5h-15a2.25 2.25 0 0 0-2.25 2.25m19.5 0-9.75 6.5-9.75-6.5', $email, 'mailto:' . $email] : null,
        ($phone = Setting::get('contact_phone')) ? ['M2.25 6.75c0 8.284 6.716 15 15 15h2.25a2.25 2.25 0 0 0 2.25-2.25v-1.372c0-.516-.351-.966-.852-1.091l-4.423-1.106c-.44-.11-.902.055-1.173.417l-.97 1.293a12.035 12.035 0 0 1-7.143-7.143l1.293-.97c.363-.271.527-.734.417-1.173L6.963 3.102A1.125 1.125 0 0 0 5.872 2.25H4.5A2.25 2.25 0 0 0 2.25 4.5v2.25Z', $phone, 'tel:' . preg_replace('/[^0-9+]/', '', $phone)] : null,
        ($address = Setting::get('contact_address')) ? ['M15 10.5a3 3 0 1 1-6 0 3 3 0 0 1 6 0ZM19.5 10.5c0 7.142-7.5 11.25-7.5 11.25S4.5 17.642 4.5 10.5a7.5 7.5 0 1 1 15 0Z', $address, null] : null,
        ($hours = Setting::get('office_hours')) ? ['M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z', $hours, null] : null,
    ]);
@endphp
@if ($details)
<address class="not-italic {{ $class ?? '' }}">
    <ul>
        @foreach ($details as [$icon, $text, $link])
        <li>
            @if ($link)
            <a href="{{ $link }}" class="group flex w-fit max-w-full items-start gap-3 py-2 text-base-content/70 underline decoration-transparent decoration-2 underline-offset-4 transition-colors duration-150 ease-out hover:text-base-content hover:decoration-primary focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">
            @else
            <p class="flex items-start gap-3 py-2 text-base-content/70">
            @endif
                <svg class="mt-0.5 size-5 shrink-0 transition-transform duration-150 ease-out group-hover:-rotate-6 motion-reduce:transition-none" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $icon }}" /></svg>
                <span class="min-w-0 [overflow-wrap:anywhere]">{{ $text }}</span>
            @if ($link)
            </a>
            @else
            </p>
            @endif
        </li>
        @endforeach
    </ul>
</address>
@endif
