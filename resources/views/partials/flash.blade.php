{{-- Flash messages a controller redirected back with. The navbar includes this for every public page;
     @once keeps a page that also includes it from showing the message twice --}}
@once
@foreach (['success' => 'alert-success', 'status' => 'alert-success', 'message' => 'alert-info', 'error' => 'alert-error'] as $flashKey => $flashClass)
    @if (session($flashKey))
    <div role="alert" class="alert {{ $flashClass }} mb-8">
        <span>{{ session($flashKey) }}</span>
    </div>
    @endif
@endforeach
@endonce
