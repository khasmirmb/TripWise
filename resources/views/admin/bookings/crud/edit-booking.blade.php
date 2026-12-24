{{-- Edit booking, shared by admin and staff --}}
@include('admin.partials.header')

    @php
        $scope = auth()->user()->type;
        $payment = $booking->payment;
        $method = strtolower((string) old('payment-method', $payment->payment_method));
        $departs = \Carbon\Carbon::parse($booking->schedule->departure_date . ' ' . $booking->schedule->departure_time);
        $section = 'grid gap-x-8 gap-y-4 border-b border-base-300 p-4 last:border-b-0 sm:p-5 lg:grid-cols-[15rem_minmax(0,1fr)]';
        $chip = 'inline-flex h-11 cursor-pointer select-none items-center rounded-xl border border-base-300 bg-base-100 px-4 text-sm font-medium transition duration-150 ease-out hover:border-base-content/40 active:scale-[.97] peer-checked:border-base-content peer-checked:bg-base-content peer-checked:text-base-100 peer-focus-visible:outline peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-primary';
    @endphp

    <div class="flex flex-wrap items-end justify-between gap-x-6 gap-y-4">
        <div class="min-w-0">
            <a href="{{ route($scope . '.booking') }}" class="mb-2 inline-flex items-center gap-1 text-sm font-medium text-base-content/60 hover:text-base-content">
                @include('livewire.fleet.icon', ['name' => 'back', 'class' => 'size-4'])
                Bookings
            </a>
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                <h1 class="break-all font-display text-3xl font-bold tracking-tight tabular-nums">{{ $booking->reference_number }}</h1>
                @include('admin.components.status', ['status' => $booking->status])
            </div>
            <p class="mt-1 flex flex-wrap items-center gap-x-1.5 text-sm text-base-content/60">
                <span>{{ $booking->schedule->departure_port }}</span>
                @include('livewire.fleet.icon', ['name' => 'arrow', 'class' => 'size-4'])
                <span class="sr-only">to</span>
                <span>{{ $booking->schedule->arrival_port }},</span>
                <span>{{ $departs->format('M j, Y · g:i A') }}, {{ $booking->trip_type }}</span>
            </p>
        </div>
        <a href="{{ route($scope . '.generate.pdf', ['payment' => $payment->id, 'contact' => $booking->contactPerson->id, 'booking' => $booking->id]) }}" class="btn btn-outline">
            @include('livewire.fleet.icon', ['name' => 'download'])
            E-ticket
        </a>
    </div>

    @include('admin.components.flash')

    <livewire:booking-seats :scope="$scope" :booking-id="$booking->id" />

    <form action="{{ route($scope . '.booking.edit-process', ['booking' => $booking->id]) }}" method="POST" class="space-y-4">
        @csrf

        <div class="rounded-2xl border border-base-300 bg-base-100">
            <section class="{{ $section }}">
                <div>
                    <h2 class="font-display text-lg font-semibold">Status</h2>
                    <p class="text-sm text-base-content/60">Cancelling a booking releases its passengers' seats.</p>
                </div>
                <fieldset>
                    <legend class="sr-only">Payment status</legend>
                    <div class="flex flex-wrap gap-2">
                        @foreach (['Pending', 'Paid', 'Canceled'] as $status)
                            <label>
                                <input type="radio" name="booking-status" value="{{ $status }}" class="peer sr-only" @checked(old('booking-status', $booking->status) == $status)>
                                <span class="{{ $chip }}">{{ $status }}</span>
                            </label>
                        @endforeach
                    </div>
                    @error('booking-status') <p class="mt-1.5 text-sm text-error">{{ $message }}</p> @enderror
                </fieldset>
            </section>

            <section class="{{ $section }}">
                <div>
                    <h2 class="font-display text-lg font-semibold">Sailing</h2>
                    <p class="text-sm text-base-content/60">Moving the booking to another sailing releases its seats and adds the ₱ {{ number_format((float) $fee->rebooking_fee, 2) }} rebooking fee.</p>
                </div>
                <label class="form-control w-full sm:max-w-md">
                    <div class="label"><span class="label-text">Sailing on this route</span></div>
                    <select id="schedule" name="schedule" @class(['select w-full', 'select-error' => $errors->has('schedule')])>
                        @foreach ($schedules->sortBy('departure_date') as $schedule)
                            <option value="{{ $schedule->id }}" @selected(old('schedule', $booking->schedule->id) == $schedule->id)>
                                {{ \Carbon\Carbon::parse($schedule->departure_date . ' ' . $schedule->departure_time)->format('M j, Y · g:i A') . ' - ' . $schedule->ferries->name }}
                            </option>
                        @endforeach
                    </select>
                    @error('schedule') <p class="mt-1.5 text-sm text-error">{{ $message }}</p> @enderror
                </label>
            </section>

            <section class="{{ $section }}">
                <div>
                    <h2 class="font-display text-lg font-semibold">Contact person</h2>
                    <p class="text-sm text-base-content/60">Who gets the e-ticket and any change to the sailing.</p>
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <label class="form-control w-full">
                        <div class="label"><span class="label-text">Name</span></div>
                        <input type="text" name="contact-name" id="contact-name" required value="{{ old('contact-name', $booking->contactPerson->name) }}" @class(['input w-full capitalize', 'input-error' => $errors->has('contact-name')])>
                        @error('contact-name') <p class="mt-1.5 text-sm text-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="form-control w-full">
                        <div class="label"><span class="label-text">Email</span></div>
                        <input type="email" name="contact-email" id="contact-email" required value="{{ old('contact-email', $booking->contactPerson->email) }}" @class(['input w-full', 'input-error' => $errors->has('contact-email')])>
                        @error('contact-email') <p class="mt-1.5 text-sm text-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="form-control w-full">
                        <div class="label"><span class="label-text">Phone</span></div>
                        <input type="text" inputmode="numeric" name="contact-phone" id="contact-phone" placeholder="09123456789" required value="{{ old('contact-phone', $booking->contactPerson->phone) }}" @class(['input w-full', 'input-error' => $errors->has('contact-phone')])>
                        @error('contact-phone') <p class="mt-1.5 text-sm text-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="form-control w-full">
                        <div class="label"><span class="label-text">Address</span></div>
                        <input type="text" name="contact-address" id="contact-address" required value="{{ old('contact-address', $booking->contactPerson->address) }}" @class(['input w-full capitalize', 'input-error' => $errors->has('contact-address')])>
                        @error('contact-address') <p class="mt-1.5 text-sm text-error">{{ $message }}</p> @enderror
                    </label>
                </div>
            </section>

            <section class="{{ $section }}">
                <div>
                    <h2 class="font-display text-lg font-semibold">Payment</h2>
                    <p class="text-sm text-base-content/60">The amount is set by the fares and fees; it cannot be typed in.</p>
                    @if ($payment->payment_status == 'Paid' && $payment->paymongo_id)
                        <p class="mt-2 text-sm text-base-content/60">Online payment reference <strong class="break-all font-semibold text-base-content">{{ $payment->paymongo_id }}</strong></p>
                    @endif
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <fieldset class="sm:col-span-2">
                        <legend class="label"><span class="label-text">Paid with</span></legend>
                        <div class="flex flex-wrap gap-2">
                            @foreach (\App\Livewire\PaymentsTable::METHODS as $stored => $label)
                                <label>
                                    <input type="radio" name="payment-method" value="{{ strtolower($stored) }}" class="peer sr-only" @checked($method === strtolower($stored))>
                                    <span class="{{ $chip }}">{{ $label }}</span>
                                </label>
                            @endforeach
                        </div>
                        @error('payment-method') <p class="mt-1.5 text-sm text-error">{{ $message }}</p> @enderror
                    </fieldset>
                    <label class="form-control w-full">
                        <div class="label"><span class="label-text">Amount (₱)</span></div>
                        <input type="number" name="payment-amount" id="payment-amount" class="input w-full !bg-base-200 tabular-nums" value="{{ old('payment-amount', $payment->payment_amount) }}" readonly>
                    </label>
                    <label class="form-control w-full">
                        <div class="label"><span class="label-text">Payment date</span></div>
                        <input type="date" name="payment-date" id="payment-date" required value="{{ old('payment-date', $payment->payment_date ? \Carbon\Carbon::parse($payment->payment_date)->format('Y-m-d') : '') }}" @class(['input w-full', 'input-error' => $errors->has('payment-date')])>
                        @error('payment-date') <p class="mt-1.5 text-sm text-error">{{ $message }}</p> @enderror
                    </label>
                </div>
            </section>
        </div>

        <div class="sticky bottom-4 z-10 flex flex-wrap items-center justify-end gap-2 rounded-2xl border border-base-300 bg-base-100 px-4 py-3 shadow-sm">
            <a href="{{ route($scope . '.booking') }}" class="btn btn-ghost">Cancel</a>
            <button type="submit" class="btn btn-primary">Update booking</button>
        </div>
    </form>

    <script>
        // Preview of the rebooking fee: added while another schedule is selected, removed when the original is picked again.
        // The server applies the fee itself when the booking is saved.
        $(function () {
            var originalScheduleId = $('#schedule').val();
            var fee = {{ (float) $fee->rebooking_fee }};
            var adjustmentMade = false;

            $('#schedule').on('change', function () {
                var amount = parseFloat($('#payment-amount').val()) || 0;
                var changed = $(this).val() !== originalScheduleId;

                if (changed && !adjustmentMade) {
                    amount += fee;
                    adjustmentMade = true;
                } else if (!changed && adjustmentMade) {
                    amount -= fee;
                    adjustmentMade = false;
                }

                $('#payment-amount').val(amount.toFixed(2));
            });
        });
    </script>

@include('admin.partials.footer')
