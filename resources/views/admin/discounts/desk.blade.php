{{-- One passenger's discount can be given or taken away from an opened booking, with a reason. Expects $booking (passengers loaded).
     @includeIf('admin.discounts.desk', ['booking' => $booking]) after the passenger list. Draws nothing before the table is migrated. --}}
@if (\App\Models\DiscountCheck::ready() && $booking->status !== 'Canceled' && $booking->passengers->isNotEmpty() && auth()->user()->can('bookings'))
@php
    $types = \App\Models\Passenger::FARE_TYPES;
    $offered = array_filter(\App\Models\Passenger::discounts());
    $checks = \App\Models\DiscountCheck::forPassengers($booking->passengers);
    $told = $booking->passengers->filter(fn ($person) => isset($checks[$person->id]) || $person->discount_type !== 'Regular');
    $first = $booking->passengers->first()->id;
@endphp
<div class="mt-4 border-t border-base-300 pt-4">
    @foreach ($told as $person)
        @php
            $check = $checks[$person->id] ?? null;
            $by = $check?->decided_name ? " by $check->decided_name" : '';
        @endphp
        <p class="py-1 text-sm">
            <span class="font-semibold capitalize">{{ $person->first_name }} {{ $person->last_name }}</span>:
            @if ($check?->state === 'waiting')
                {{ $types[$check->type]['label'] }} discount waits for a check. <a href="{{ route('admin.discounts') }}" class="font-semibold underline underline-offset-4">Open the list</a>
            @else
                {{ $types[$person->discount_type]['label'] ?? $person->discount_type }} fare{{ match ($check?->state) {
                    'matched' => ', name found on the ID.',
                    'approved' => ", approved$by. $check->reason",
                    'refused' => ". {$types[$check->type]['label']} discount refused$by. $check->reason",
                    default => '.',
                } }}
            @endif
        </p>
    @endforeach

    @unless (\App\Livewire\BookingsTable::readOnly($booking))
        <button type="button" class="btn btn-outline mt-2 w-full" onclick="document.getElementById('discount-{{ $booking->id }}').showModal()">Change a discount</button>
        <x-bo.dialog id="discount-{{ $booking->id }}" title="Change a discount" wire:key="discount-{{ $booking->id }}">
            <form method="POST" action="{{ route('admin.discounts.decide', $first) }}" class="space-y-5" wire:ignore x-data="{ person: '{{ $first }}', sending: false }"
                x-on:submit="$el.action = $el.action.replace(/\d+$/, person); sending = true">
                @csrf
                <x-bo.select name="person" label="Passenger" required x-model="person" :value="$first"
                    :options="$booking->passengers->mapWithKeys(fn ($person) => [$person->id => ['label' => ucwords($person->first_name . ' ' . $person->last_name), 'hint' => ($types[$person->discount_type]['label'] ?? $person->discount_type) . ' fare']])->all()" />
                <x-bo.segmented name="fare" label="Fare" required :options="collect($types)->only(['Regular', ...array_keys($offered)])->map(fn ($type) => $type['label'])->all()" />
                <label class="bo-field block">
                    <span class="bo-label">Reason <i aria-hidden="true">*</i></span>
                    <input type="text" name="reason" required maxlength="200" class="input w-full" placeholder="Saw the senior ID at the counter">
                </label>
                <p class="text-sm text-base-content/70">Your name and the reason are kept, and the customer gets an email. On a paid booking a new discount becomes a refund, and taking one away means collecting the difference.</p>
                <button type="submit" class="btn btn-primary w-full" x-bind:disabled="sending">Save the fare</button>
            </form>
        </x-bo.dialog>
    @endunless
</div>
@endif
