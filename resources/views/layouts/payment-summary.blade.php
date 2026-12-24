{{-- What is being bought: the sailings as tickets, then who travels. $legs comes from booking/payment.blade.php --}}
<div class="min-w-0 space-y-8">
    <div class="space-y-6">
        @foreach ($legs as $label => [$sched, $type, $price])
            @include('booking.partials.sailing-ticket', [
                'sched' => $sched,
                'label' => $label,
                'id' => "summary-{$loop->index}",
                'stub' => ['Accommodation' => $type, 'Fare per passenger' => '₱ ' . number_format($price, 2)],
            ])
        @endforeach
    </div>

    @if ($cargo->isNotEmpty())
        <section aria-labelledby="cargo-summary">
            <h2 id="cargo-summary" class="font-display text-xl font-bold tracking-tight">Vehicles and cargo</h2>
            <p class="mb-3 mt-1 text-sm text-base-content/70">
                Price per trip{{ is_null($return_date) ? '' : ', charged on both the departure and the return' }}.
            </p>
            @include('booking.partials.cargo-list', ['lines' => $cargo, 'removable' => true])
        </section>
    @endif

    {{-- The manifest: everyone on the trip, and who we write to --}}
    <section class="overflow-hidden rounded-3xl border border-base-300 bg-base-100" aria-labelledby="passenger-summary">
        <div class="flex flex-wrap items-baseline justify-between gap-x-6 gap-y-1 px-5 pt-5 sm:px-7 sm:pt-6">
            <h2 id="passenger-summary" class="font-display text-xl font-bold tracking-tight">{{ count($passengers) === 1 ? 'Passenger' : count($passengers) . ' passengers' }}</h2>
            <a href="{{ route('booking.passenger.show') }}" class="-my-2 inline-flex min-h-11 items-center rounded font-semibold text-primary underline underline-offset-4 hover:no-underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-base-content">Edit details</a>
        </div>
        <ol class="mt-3 divide-y divide-base-300 border-t border-base-300">
            @foreach ($passengers as $passenger)
                <li class="flex items-center gap-4 px-5 py-3.5 transition-colors duration-150 hover:bg-base-200 sm:px-7">
                    <span class="grid size-9 shrink-0 place-items-center rounded-full border-2 border-base-content font-display text-sm font-bold tabular-nums" aria-hidden="true">{{ $loop->iteration }}</span>
                    <div class="min-w-0 flex-1">
                        <p class="truncate font-semibold">{{ collect([ucfirst($passenger['firstname']), ucfirst(substr((string) $passenger['middlename'], 0, 1)), ucfirst($passenger['lastname'])])->filter()->implode(' ') }}</p>
                        <p class="text-sm text-base-content/70">{{ $passenger['gender'] }}, born {{ date('M j, Y', strtotime($passenger['birthday'])) }}</p>
                    </div>
                    <p class="shrink-0 text-sm font-medium text-base-content/70">{{ $passenger['classification'] }} fare</p>
                </li>
            @endforeach
        </ol>

        <div class="border-t-2 border-dashed border-base-300 bg-base-200/60 px-5 py-5 sm:px-7" role="group" aria-labelledby="contact-summary">
            <h3 id="contact-summary" class="font-display text-lg font-bold">Contact person</h3>
            <p class="mt-0.5 text-sm text-base-content/70">The booking confirmation goes to this email.</p>
            <dl class="mt-4 grid gap-x-8 gap-y-3 sm:grid-cols-2">
                @foreach (['Name' => ucfirst($contactPerson['name']), 'Mobile number' => $contactPerson['phone'], 'Email' => $contactPerson['email'], 'Address' => $contactPerson['address']] as $term => $value)
                    <div class="min-w-0">
                        <dt class="text-sm text-base-content/60">{{ $term }}</dt>
                        <dd class="break-words font-semibold">{{ $value }}</dd>
                    </div>
                @endforeach
            </dl>
        </div>
    </section>
</div>
