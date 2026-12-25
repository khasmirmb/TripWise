{{-- Edit booking. The rules live in AdminBookingController::updateBooking(); this page only offers what they allow. --}}
@include('admin.partials.header')

    @php
        $payment = $booking->payment;
        $contact = $booking->contactPerson;
        $sailing = $booking->schedule;
        $departs = $sailing->departsAt();
        $place = fn ($port) => \App\Models\Ports::place($port);
        $money = fn ($amount) => '₱ ' . number_format((float) $amount, 2);
        $mayCollect = auth()->user()->can('collect');
        $mayRefund = auth()->user()->can('refunds');
        $online = filled($payment->paymongo_id);
        $refunded = in_array($payment->payment_status, [\App\Models\Payment::REFUND_DUE, 'Refunded'], true);
        $paid = ! $refunded && in_array('Paid', [$booking->status, $payment->payment_status], true);
        $mayCorrect = $paid && $mayRefund && ! $online;
        $rebooking = (float) $fee->rebooking_fee;
        $roundTrip = $payment->bookings->count() > 1;
        $cancelled = $booking->status === 'Canceled';
        $mayCancel = ! $cancelled && (! $paid || $mayRefund);
        $input = fn (string $field) => 'input w-full' . ($errors->has($field) ? ' input-error' : '');
    @endphp

    <x-bo.page :title="$place($sailing->departure_port) . ' to ' . $place($sailing->arrival_port)">
        <p class="mt-2 text-base-content/70 lg:text-lg">{{ $departs->format('l, F j, Y') }} at {{ $departs->format('g:i A') }} on {{ $sailing->ferries->name }}</p>
        <p class="mt-3 flex flex-wrap items-center gap-3">
            <span class="break-all font-mono text-lg font-semibold">{{ $booking->reference_number }}</span>
            @include('admin.components.status', ['status' => $booking->status])
        </p>
        <x-slot:actions>
            <a href="{{ route('admin.booking', ['booking' => $booking->id]) }}" class="btn btn-outline">
                @include('livewire.fleet.icon', ['name' => 'back'])
                All bookings
            </a>
            @unless ($cancelled)
                <x-bo.print-ticket :booking="$booking->id" />
            @endunless
        </x-slot:actions>
    </x-bo.page>

    @if ($errors->has('booking-status'))
        <div role="alert" class="rounded-xl border-2 border-error px-4 py-3 font-semibold">{{ $errors->first('booking-status') }}</div>
    @else
        @include('admin.components.flash')
    @endif

    <div id="seats" class="scroll-mt-20">
        <livewire:booking-seats :booking-id="$booking->id" />
    </div>

    @if ($readOnly)
        <x-bo.panel title="This booking can no longer be changed" hint="The trip has departed or boarding has started. Only an administrator can still change it." />
    @else
        <form action="{{ route('admin.booking.edit-process', ['booking' => $booking->id]) }}" method="POST" class="space-y-6"
            x-data="{ sailing: @js((string) old('schedule', $sailing->id)), sending: false }" @submit="sending = true">
            @csrf

            <div class="grid items-start gap-6 lg:grid-cols-2 2xl:grid-cols-3">
                <x-bo.panel title="Contact person" :hint="$roundTrip ? 'Gets the e-tickets. The same person for both trips.' : 'Gets the e-ticket and any change to the sailing.'">
                    <div class="grid gap-5 sm:grid-cols-2">
                        @foreach ([
                            'name' => ['Name', 'text', 'name'],
                            'phone' => ['Mobile number', 'tel', 'tel'],
                            'email' => ['Email', 'email', 'email'],
                            'address' => ['Address', 'text', 'street-address'],
                        ] as $field => [$label, $type, $autocomplete])
                            <label class="form-control w-full {{ $field === 'email' || $field === 'address' ? 'sm:col-span-2' : '' }}">
                                <span class="label"><span class="label-text">{{ $label }}</span></span>
                                <input type="{{ $type }}" name="contact-{{ $field }}" required maxlength="255" autocomplete="off" value="{{ old("contact-$field", $contact->$field) }}" class="{{ $input("contact-$field") }}" @error("contact-$field") aria-invalid="true" @enderror>
                                @error("contact-$field") <span class="mt-1.5 text-sm font-medium text-error">{{ $message }}</span> @enderror
                            </label>
                        @endforeach
                    </div>
                </x-bo.panel>

                <x-bo.panel title="Payment" :hint="$roundTrip ? 'One payment covers both trips.' : null">
                    <p class="font-display text-4xl font-extrabold tracking-tight tabular-nums">{{ $money($payment->payment_amount) }}</p>
                    @if ($refunded)
                        <p class="mt-2 text-base-content/70">{{ $payment->payment_status === 'Refunded' ? 'This money was given back.' : 'This money is waiting to be given back.' }} To travel after all, the customer needs a new booking.</p>
                    @elseif ($online)
                        <p class="mt-2 text-base-content/70">
                            Paid online with {{ \App\Livewire\PaymentsTable::methodLabel($payment->payment_method) }}{{ $payment->payment_date ? ' on ' . \Carbon\Carbon::parse($payment->payment_date)->format('M j, Y') : '' }}.
                            The gateway holds this record, so its method and date stay as they are.
                        </p>
                        <p class="mt-2 break-all font-mono text-sm">{{ $payment->paymongo_id }}</p>
                    @elseif ($paid && ! $mayRefund)
                        <p class="mt-2 text-base-content/70">{{ \App\Livewire\PaymentsTable::methodLabel($payment->payment_method) }}. Only a supervisor can correct a recorded payment or cancel a paid booking.</p>
                    @elseif ($booking->status === 'Pending')
                        <p class="mt-2 text-base-content/70">Not paid yet. {{ $booking->heldUntil()->isFuture() ? 'Its places are held until ' . $booking->heldUntil()->format('D, M j, g:i A') . '.' : 'Its hold has ended.' }}</p>
                        @if ($mayCollect)
                            <a href="{{ route('admin.record.payment', ['collect' => $booking->reference_number]) }}" class="btn btn-primary mt-5">Take payment</a>
                        @endif
                    @elseif ($cancelled)
                        <p class="mt-2 text-base-content/70">Cancelled before it was paid.</p>
                    @endif

                    @if ($mayCorrect)
                        <div class="mt-5 space-y-5">
                            @if ($booking->status === 'Paid')
                                <x-bo.segmented name="booking-status" label="Status" value="Paid" :options="['Paid' => 'Paid', 'Pending' => 'Not paid']" hint="Not paid is for money recorded by mistake. It frees the seats, and the booking is cancelled when its hold has ended." />
                            @endif
                            <x-bo.select name="payment-method" label="Paid with" required :value="strtolower($payment->payment_method)"
                                :options="collect(\App\Livewire\PaymentsTable::METHODS)->mapWithKeys(fn ($label, $stored) => [strtolower($stored) => $label])->all()" />
                            <x-bo.date name="payment-date" label="Payment date" :value="$payment->payment_date" :max="now('Asia/Manila')" />
                        </div>
                    @endif
                </x-bo.panel>

                @unless ($cancelled || $refunded)
                    <x-bo.panel title="Sailing" class="lg:col-span-2 2xl:col-span-1"
                        :hint="'Moving frees the chosen seats' . ($rebooking > 0 ? ' and adds the ' . $money($rebooking) . ' rebooking fee.' : '.')">
                        @if ($rebooking > 0 && ! $mayCollect)
                            <p class="text-base-content/70">Your role cannot charge the fee. Ask a ticketing agent or a supervisor to move this booking.</p>
                        @elseif ($schedules->isEmpty())
                            <p class="text-base-content/70">No other sailing of {{ $sailing->ferries->name }} on this route has room for this party.</p>
                        @else
                            <x-bo.select name="schedule" label="Sails on" required :value="$sailing->id" x-model="sailing"
                                hint="Only sailings of the same vessel and route with room for this party."
                                :options="[$sailing->id => ['label' => $departs->format('D, M j, g:i A'), 'hint' => 'Now on this one']]
                                    + $schedules->mapWithKeys(fn ($option) => [$option->id => [
                                        'label' => $option->departsAt()->format('D, M j, g:i A'),
                                        'hint' => collect($seatsLeft[$option->id])->only($booking->passengers->pluck('accommodation')->unique()->all())->map(fn ($free, $class) => $free . ' ' . $class)->implode(', ') . ' seats free',
                                    ]])->all()" />
                            @if ($rebooking > 0)
                                <p x-show="String(sailing) !== '{{ $sailing->id }}'" x-cloak class="mt-4 font-semibold">New total {{ $money($payment->payment_amount + $rebooking) }}. Collect {{ $money($rebooking) }} for the move.</p>
                            @endif
                        @endif
                    </x-bo.panel>
                @endunless
            </div>

            <div class="flex flex-wrap items-center justify-end gap-3 pr-1">
                @if ($mayCancel)
                    <button type="button" class="btn btn-outline btn-error mr-auto" onclick="document.getElementById('cancel-booking').showModal()">Cancel booking</button>
                @endif
                <button type="submit" class="btn btn-primary" :disabled="sending">
                    <span x-show="sending" x-cloak class="loading loading-spinner loading-sm" aria-hidden="true"></span>
                    Save changes
                </button>
            </div>
        </form>

        @if ($mayCancel)
            <x-bo.dialog id="cancel-booking" title="Cancel this booking?">
                <p class="text-base-content/70">
                    {{ $roundTrip ? 'Both trips are cancelled, because one payment covers them.' : 'The trip is cancelled.' }}
                    The seats and deck space go back on sale at once, and may be gone if you change your mind.
                    @if ($paid) The {{ $money($payment->payment_amount) }} the customer paid goes on the list of refunds to make. @endif
                </p>
                <div class="mt-6 flex flex-wrap justify-end gap-3">
                    <form method="dialog"><button class="btn btn-outline">Keep booking</button></form>
                    <form method="POST" action="{{ route('admin.booking.edit-process', ['booking' => $booking->id]) }}">
                        @csrf
                        <input type="hidden" name="booking-status" value="Canceled">
                        <button type="submit" class="btn btn-outline btn-error">Cancel booking</button>
                    </form>
                </div>
            </x-bo.dialog>
        @endif
    @endif

@include('admin.partials.footer')
