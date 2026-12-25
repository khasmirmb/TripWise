{{-- A vessel's 3D deck plan, read-only. Needs $ferry (with fares). The same plan the seat picker uses after payment. --}}
<x-ferry-decks :decks="$ferry->deckPlan()" label="Deck plan of {{ $ferry->name }}" />
