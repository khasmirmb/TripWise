{{-- A vessel's 3D deck plan, read-only. Needs $ferry (with fares).
     One deck per class, dearest class on top: the same layout the seat picker uses after payment. --}}
@php
    $classes = $ferry->fares->sortByDesc('price')->values();
    $decks = $classes->map(fn ($fare, $i) => [
        'name' => match (true) {
            $i === $classes->count() - 1 => 'Main deck',
            $i === 0 => 'Upper deck',
            default => 'Deck ' . ($classes->count() - $i),
        },
        'class' => $fare->type,
        'seats' => (int) $fare->seats,
    ])->all();
@endphp

<x-ferry-decks :decks="$decks" label="Deck plan of {{ $ferry->name }}" />
