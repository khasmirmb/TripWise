{{-- Add booking (walk-in, paid at the counter), shared by admin and staff --}}
@include('admin.partials.header')

    @php
        $scope = auth()->user()->type;
        $section = 'rounded-2xl border border-base-300 bg-base-100';
        $step = 'grid size-7 shrink-0 place-items-center rounded-full bg-base-content text-xs font-bold tabular-nums text-base-100';
        $chip = 'inline-flex h-11 cursor-pointer select-none items-center rounded-xl border border-base-300 bg-base-100 px-4 text-sm font-medium transition duration-150 ease-out hover:border-base-content/40 active:scale-[.97] peer-checked:border-base-content peer-checked:bg-base-content peer-checked:text-base-100 peer-focus-visible:outline peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-primary';

        // What was typed before a rejected submit: the trip selects and the passengers are rebuilt from it by the script
        $old = [
            'origin' => old('origin'),
            'destination' => old('destination'),
            'schedule' => old('schedule'),
            'fare' => old('fare'),
            'passengers' => collect((array) old('firstname', []))->keys()->map(fn ($i) => [
                'firstname' => old("firstname.$i"),
                'middlename' => old("middlename.$i"),
                'lastname' => old("lastname.$i"),
                'birthday' => old("birthday.$i"),
                'gender' => old("gender.$i"),
            ])->values(),
        ];
        $methods = array_reverse(\App\Livewire\PaymentsTable::METHODS, true);
        $method = old('payment-method', strtolower(array_key_first($methods)));
    @endphp

    <div class="min-w-0">
        <a href="{{ route($scope . '.booking') }}" class="mb-2 inline-flex items-center gap-1 text-sm font-medium text-base-content/60 hover:text-base-content">
            @include('livewire.fleet.icon', ['name' => 'back', 'class' => 'size-4'])
            Bookings
        </a>
        <h1 class="font-display text-3xl font-bold tracking-tight">Add booking</h1>
        <p class="mt-1 text-sm text-base-content/60">For a passenger at the counter. The booking is saved as paid.</p>
    </div>

    @include('admin.components.flash')

    <form action="{{ route($scope . '.booking.add-process') }}" method="POST" class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_22rem] xl:items-start">
        @csrf

        <div class="min-w-0 space-y-6">
            <section class="{{ $section }}">
                <header class="flex items-start gap-3 border-b border-base-300 px-4 py-3.5 sm:px-5">
                    <span class="{{ $step }}" aria-hidden="true">1</span>
                    <div>
                        <h2 class="font-display text-lg font-semibold leading-7">Trip</h2>
                        <p class="text-sm text-base-content/60">Pick the route first: the sailings and fares follow from it.</p>
                    </div>
                </header>
                <div class="grid gap-4 p-4 sm:grid-cols-2 sm:p-5">
                    <label class="form-control w-full">
                        <div class="label"><span class="label-text">Origin</span></div>
                        <select id="origin" name="origin" class="select w-full" required>
                            <option selected value="">Select a port</option>
                            @foreach ($ports->sortBy('location') as $port)
                                <option value="{{ $port->name }}">{{ $port->location }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="form-control w-full">
                        <div class="label"><span class="label-text">Destination</span></div>
                        <select id="destination" name="destination" class="select w-full" required>
                            <option selected value="">Select a port</option>
                            @foreach ($ports->sortBy('location') as $port)
                                <option value="{{ $port->name }}">{{ $port->location }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="form-control w-full">
                        <div class="label"><span class="label-text">Sailing</span></div>
                        <select id="schedule" name="schedule" @class(['select w-full', 'select-error' => $errors->has('schedule')]) required>
                            <option value="">Select origin and destination first</option>
                        </select>
                        @error('schedule') <p class="mt-1.5 text-sm text-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="form-control w-full">
                        <div class="label"><span class="label-text">Fare type</span></div>
                        <select id="fare" name="fare" @class(['select w-full', 'select-error' => $errors->has('fare')]) required>
                            <option value="">Select a sailing first</option>
                        </select>
                        @error('fare') <p class="mt-1.5 text-sm text-error">{{ $message }}</p> @enderror
                    </label>
                    <p id="lookup-error" class="hidden text-sm text-error sm:col-span-2" role="alert">Sailings could not be loaded. Check your connection and choose the route again.</p>
                </div>
            </section>

            <section class="{{ $section }}">
                <header class="flex items-start gap-3 border-b border-base-300 px-4 py-3.5 sm:px-5">
                    <span class="{{ $step }}" aria-hidden="true">2</span>
                    <div>
                        <h2 class="font-display text-lg font-semibold leading-7">Contact person</h2>
                        <p class="text-sm text-base-content/60">Who gets the e-ticket and any change to the sailing.</p>
                    </div>
                </header>
                <div class="grid gap-4 p-4 sm:grid-cols-2 sm:p-5">
                    <label class="form-control w-full">
                        <div class="label"><span class="label-text">Name</span></div>
                        <input type="text" name="contact-name" id="contact-name" placeholder="Full name" required value="{{ old('contact-name') }}" @class(['input w-full capitalize', 'input-error' => $errors->has('contact-name')])>
                        @error('contact-name') <p class="mt-1.5 text-sm text-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="form-control w-full">
                        <div class="label"><span class="label-text">Email</span></div>
                        <input type="email" name="contact-email" id="contact-email" placeholder="name@email.com" required value="{{ old('contact-email') }}" @class(['input w-full', 'input-error' => $errors->has('contact-email')])>
                        @error('contact-email') <p class="mt-1.5 text-sm text-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="form-control w-full">
                        <div class="label"><span class="label-text">Phone</span></div>
                        <input type="text" inputmode="numeric" pattern="[0-9]{11}" maxlength="11" name="contact-phone" id="contact-phone" placeholder="09123456789" required value="{{ old('contact-phone') }}" @class(['input w-full', 'input-error' => $errors->has('contact-phone')])>
                        <div class="label"><span class="label-text-alt">11 digits.</span></div>
                        @error('contact-phone') <p class="mt-1.5 text-sm text-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="form-control w-full">
                        <div class="label"><span class="label-text">Address</span></div>
                        <input type="text" name="contact-address" id="contact-address" placeholder="Zamboanga City" required value="{{ old('contact-address') }}" @class(['input w-full capitalize', 'input-error' => $errors->has('contact-address')])>
                        @error('contact-address') <p class="mt-1.5 text-sm text-error">{{ $message }}</p> @enderror
                    </label>
                </div>
            </section>

            <section class="{{ $section }}">
                <header class="flex items-start gap-3 border-b border-base-300 px-4 py-3.5 sm:px-5">
                    <span class="{{ $step }}" aria-hidden="true">3</span>
                    <div>
                        <h2 class="font-display text-lg font-semibold leading-7">Passengers</h2>
                        <p class="text-sm text-base-content/60">Everyone travels on the fare type chosen above. Seats are assigned after the booking is saved.</p>
                    </div>
                </header>
                <div class="space-y-4 p-4 sm:p-5">
                    @if ($errors->has('firstname') || $errors->has('firstname.*') || $errors->has('lastname') || $errors->has('lastname.*') || $errors->has('birthday') || $errors->has('birthday.*') || $errors->has('gender') || $errors->has('gender.*'))
                        <p class="text-sm text-error" role="alert">Every passenger needs a first name, last name, birthday and gender.</p>
                    @endif

                    {{-- Filled from the template below: one block per passenger --}}
                    <div id="passengerContainer" class="space-y-4"></div>

                    <template id="passenger-template">
                        <fieldset class="passenger overflow-hidden rounded-xl border border-base-300">
                            <legend class="sr-only">Passenger <span class="passenger-number"></span></legend>
                            <div class="flex items-center justify-between gap-3 border-b border-base-300 bg-base-200/60 px-4 py-2">
                                <p class="text-sm font-semibold" aria-hidden="true">Passenger <span class="passenger-number tabular-nums"></span></p>
                                <button type="button" class="remove-passenger-button btn btn-ghost btn-xs gap-1 text-base-content/60 hover:text-error">
                                    @include('livewire.fleet.icon', ['name' => 'x', 'class' => 'size-4'])
                                    Remove
                                </button>
                            </div>
                            <div class="grid gap-4 p-4 sm:grid-cols-2 lg:grid-cols-6">
                                <label class="form-control w-full lg:col-span-2">
                                    <div class="label"><span class="label-text">First name</span></div>
                                    <input type="text" name="firstname[]" class="input w-full capitalize" required>
                                </label>
                                <label class="form-control w-full lg:col-span-2">
                                    <div class="label"><span class="label-text">Middle name <span class="font-normal text-base-content/60">optional</span></span></div>
                                    <input type="text" name="middlename[]" class="input w-full capitalize">
                                </label>
                                <label class="form-control w-full lg:col-span-2">
                                    <div class="label"><span class="label-text">Last name</span></div>
                                    <input type="text" name="lastname[]" class="input w-full capitalize" required>
                                </label>
                                <label class="form-control w-full lg:col-span-3">
                                    <div class="label"><span class="label-text">Birthday</span></div>
                                    <input type="date" name="birthday[]" max="{{ now()->format('Y-m-d') }}" class="input w-full" required>
                                </label>
                                <label class="form-control w-full lg:col-span-3">
                                    <div class="label"><span class="label-text">Gender</span></div>
                                    <select name="gender[]" class="select w-full" required>
                                        <option value="" disabled selected>Choose gender</option>
                                        <option value="Male">Male</option>
                                        <option value="Female">Female</option>
                                    </select>
                                </label>
                            </div>
                        </fieldset>
                    </template>

                    <button type="button" id="addPassengerBtn" class="flex h-11 w-full items-center justify-center gap-2 rounded-xl border border-dashed border-base-content/30 text-sm font-semibold transition duration-150 ease-out hover:border-base-content/60 hover:bg-base-200 active:scale-[.99] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">
                        @include('livewire.fleet.icon', ['name' => 'plus'])
                        Add another passenger
                    </button>
                </div>
            </section>

            <section class="{{ $section }}">
                <header class="flex items-start gap-3 border-b border-base-300 px-4 py-3.5 sm:px-5">
                    <span class="{{ $step }}" aria-hidden="true">4</span>
                    <div>
                        <h2 class="font-display text-lg font-semibold leading-7">Payment</h2>
                        <p class="text-sm text-base-content/60">The amount is the fare multiplied by the number of passengers.</p>
                    </div>
                </header>
                <div class="grid gap-4 p-4 sm:p-5">
                    <fieldset>
                        <legend class="label"><span class="label-text">Paid with</span></legend>
                        <div class="flex flex-wrap gap-2">
                            @foreach ($methods as $stored => $label)
                                <label>
                                    <input type="radio" name="payment-method" value="{{ strtolower($stored) }}" data-label="{{ $label }}" class="peer sr-only" @checked($method === strtolower($stored))>
                                    <span class="{{ $chip }}">{{ $label }}</span>
                                </label>
                            @endforeach
                        </div>
                        @error('payment-method') <p class="mt-1.5 text-sm text-error">{{ $message }}</p> @enderror
                    </fieldset>
                    <label class="form-control w-full sm:max-w-xs">
                        <div class="label"><span class="label-text">Payment date</span></div>
                        <input type="date" name="payment-date" id="payment-date" required value="{{ old('payment-date', now('Asia/Manila')->format('Y-m-d')) }}" @class(['input w-full', 'input-error' => $errors->has('payment-date')])>
                        @error('payment-date') <p class="mt-1.5 text-sm text-error">{{ $message }}</p> @enderror
                    </label>
                    <input type="hidden" name="payment-amount" id="payment-amount">
                </div>
            </section>
        </div>

        {{-- Live summary: follows the page on wide screens, sits above the action bar on small ones --}}
        <aside class="{{ $section }} xl:sticky xl:top-24" aria-label="Booking summary">
            <h2 class="border-b border-base-300 px-4 py-3.5 font-display text-lg font-semibold sm:px-5">Summary</h2>
            <dl class="space-y-3 p-4 text-sm sm:p-5">
                <div>
                    <dt class="text-xs text-base-content/60">Route</dt>
                    <dd id="sum-route" class="font-semibold">Not chosen yet</dd>
                </div>
                <div>
                    <dt class="text-xs text-base-content/60">Sailing</dt>
                    <dd id="sum-sailing" class="font-semibold">Not chosen yet</dd>
                </div>
                <div>
                    <dt class="text-xs text-base-content/60">Fare</dt>
                    <dd id="sum-fare" class="font-semibold">Not chosen yet</dd>
                </div>
                <div class="flex items-baseline justify-between gap-3">
                    <dt class="text-base-content/70">Passengers</dt>
                    <dd id="sum-passengers" class="font-semibold tabular-nums">1</dd>
                </div>
                <div class="flex items-baseline justify-between gap-3">
                    <dt class="text-base-content/70">Paid with</dt>
                    <dd id="sum-method" class="font-semibold"></dd>
                </div>
                <div class="flex items-baseline justify-between gap-3 border-t border-base-300 pt-3">
                    <dt class="font-semibold">Total</dt>
                    <dd class="font-display text-3xl font-bold tabular-nums" aria-live="polite">₱ <span id="sum-total">0.00</span></dd>
                </div>
            </dl>
        </aside>

        <div class="sticky bottom-4 z-10 col-span-full flex flex-wrap items-center justify-between gap-x-4 gap-y-2 rounded-2xl border border-base-300 bg-base-100 px-4 py-3 shadow-sm">
            <p class="text-sm text-base-content/70 xl:invisible">Total <strong class="font-display text-lg font-bold tabular-nums text-base-content">₱ <span id="bar-total">0.00</span></strong></p>
            <div class="ml-auto flex gap-2">
                <a href="{{ route($scope . '.booking') }}" class="btn btn-ghost">Cancel</a>
                <button type="submit" class="btn btn-primary">Add booking</button>
            </div>
        </div>
    </form>

    <script>
        $(function () {
            var baseUrl = @json(url($scope . '/booking'));
            var old = @json($old);
            var $origin = $('#origin');
            var $destination = $('#destination');
            var $schedule = $('#schedule');
            var $fare = $('#fare');
            var $passengers = $('#passengerContainer');
            var template = document.getElementById('passenger-template');

            function setOptions($select, placeholder, options) {
                $select.empty().append($('<option>').val('').text(placeholder));
                $.each(options, function (index, option) {
                    $select.append(option);
                });
            }

            function money(amount) {
                return Number(amount).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            }

            function chosenText($select) {
                return $select.val() ? $select.find('option:selected').text() : '';
            }

            // Amount = fare price x passengers (shown only; the server computes the real total)
            function updateSummary() {
                var farePrice = parseFloat($fare.find('option:selected').data('price')) || 0;
                var count = $passengers.find('.passenger').length;
                var total = farePrice * count;

                $('#payment-amount').val(total.toFixed(2));
                $('#sum-total, #bar-total').text(money(total));
                $('#sum-passengers').text(count);
                $('#sum-route').text($origin.val() && $destination.val() ? chosenText($origin) + ' to ' + chosenText($destination) : 'Not chosen yet');
                $('#sum-sailing').text(chosenText($schedule) || 'Not chosen yet');
                $('#sum-fare').text($fare.val() ? chosenText($fare) + ' × ' + count : 'Not chosen yet');
                $('#sum-method').text($('input[name="payment-method"]:checked').data('label') || '');
            }

            function renumberPassengers() {
                $passengers.find('.passenger').each(function (index) {
                    $(this).find('.passenger-number').text(index + 1);
                    // The booking needs at least one passenger
                    $(this).find('.remove-passenger-button').toggleClass('hidden', index === 0);
                });
                updateSummary();
            }

            // values: what the passenger had before a rejected submit
            function addPassenger(values) {
                $passengers.append(template.content.cloneNode(true));
                if (values) {
                    var $added = $passengers.find('.passenger').last();
                    $.each(values, function (name, value) {
                        $added.find('[name="' + name + '[]"]').val(value || '');
                    });
                }
                renumberPassengers();
            }

            $('#addPassengerBtn').on('click', function () { addPassenger(); });
            $passengers.on('click', '.remove-passenger-button', function () {
                $(this).closest('.passenger').remove();
                renumberPassengers();
            });

            // The destination cannot be the origin
            var $allDestinations = $destination.find('option').clone();
            function limitDestinations() {
                var chosen = $destination.val();
                $destination.empty().append($allDestinations.clone());
                if ($origin.val()) {
                    $destination.find('option').filter(function () { return this.value === $origin.val(); }).remove();
                }
                $destination.val($destination.find('option').filter(function () { return this.value === chosen; }).length ? chosen : '');
            }

            // Sailings of the chosen route; "selected" is the sailing to choose once they are in
            function loadSchedules(selected) {
                setOptions($fare, 'Select a sailing first', []);
                $('#lookup-error').addClass('hidden');

                if (!$origin.val() || !$destination.val()) {
                    setOptions($schedule, 'Select origin and destination first', []);
                    updateSummary();
                    return;
                }

                $.get(baseUrl + '/get-schedules', { origin: $origin.val(), destination: $destination.val() })
                    .done(function (response) {
                        var schedules = response.schedules.sort(function (a, b) {
                            return (a.departure_date + ' ' + a.departure_time).localeCompare(b.departure_date + ' ' + b.departure_time);
                        });
                        setOptions($schedule, schedules.length ? 'Select a sailing' : 'No sailings available', $.map(schedules, function (schedule) {
                            var departure = new Date(schedule.departure_date + 'T' + schedule.departure_time);
                            var label = departure.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' })
                                + ' · ' + departure.toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit' })
                                + ' - ' + schedule.ferry_name;
                            return $('<option>').val(schedule.id).text(label);
                        }));
                        if (selected && $schedule.find('option[value="' + selected + '"]').length) {
                            $schedule.val(selected);
                            loadFares(old.fare);
                        }
                        updateSummary();
                    })
                    .fail(function () {
                        setOptions($schedule, 'Select origin and destination first', []);
                        $('#lookup-error').removeClass('hidden');
                        updateSummary();
                    });
            }

            // Fare types of the chosen sailing's ferry
            function loadFares(selected) {
                $('#lookup-error').addClass('hidden');

                if (!$schedule.val()) {
                    setOptions($fare, 'Select a sailing first', []);
                    updateSummary();
                    return;
                }

                $.get(baseUrl + '/get-fares', { schedule_id: $schedule.val() })
                    .done(function (response) {
                        setOptions($fare, response.fares.length ? 'Select fare type' : 'No fare types available', $.map(response.fares, function (fare) {
                            return $('<option>').val(fare.id).attr('data-price', fare.price).text(fare.type + ' - ₱ ' + money(fare.price));
                        }));
                        if (selected && $fare.find('option[value="' + selected + '"]').length) {
                            $fare.val(selected);
                        }
                        updateSummary();
                    })
                    .fail(function () {
                        setOptions($fare, 'Select a sailing first', []);
                        $('#lookup-error').removeClass('hidden');
                        updateSummary();
                    });
            }

            $origin.on('change', limitDestinations);
            $origin.add($destination).on('change', function () { loadSchedules(); });
            $schedule.on('change', function () { loadFares(); });
            $fare.on('change', updateSummary);
            $('input[name="payment-method"]').on('change', updateSummary);

            // After a rejected submit: put back the passengers and walk the trip selects to where they were
            if (old.passengers.length) {
                $.each(old.passengers, function (index, passenger) { addPassenger(passenger); });
            } else {
                addPassenger();
            }
            if (old.origin) {
                $origin.val(old.origin);
                limitDestinations();
                $destination.val(old.destination || '');
                loadSchedules(old.schedule);
            }
            updateSummary();
        });
    </script>

@include('admin.partials.footer')
