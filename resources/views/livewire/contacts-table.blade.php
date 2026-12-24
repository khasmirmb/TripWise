<div class="space-y-6">
    <div>
        <h1 class="font-display text-3xl font-bold tracking-tight">Contacts</h1>
        <p class="mt-1 text-base-content/60">The person to reach for each booking.</p>
    </div>

    <section class="overflow-hidden rounded-2xl border border-base-300 bg-base-100" aria-label="Contact persons">
        <div class="flex flex-wrap items-center gap-3 border-b border-base-300 p-4">
            @include('admin.components.search', ['placeholder' => 'Name, email, phone or address'])
            <span wire:loading class="loading loading-spinner loading-sm text-primary" role="status" aria-label="Loading"></span>
            <p class="ml-auto text-sm text-base-content/60"><span class="font-semibold tabular-nums text-base-content">{{ number_format($contacts->total()) }}</span> {{ Str::plural('contact', $contacts->total()) }}</p>
        </div>

        @if ($contacts->isEmpty())
            @if ($search !== '')
                @include('admin.components.empty', ['title' => 'No contacts match', 'text' => 'Try part of the name, the email or the phone number.', 'action' => 'Clear search', 'click' => "\$set('search', '')"])
            @else
                @include('admin.components.empty', ['title' => 'No contacts yet', 'text' => 'Each booking adds the person who made it.', 'action' => 'Add a booking', 'href' => route($scope . '.booking.add')])
            @endif
        @else
            <div class="overflow-x-auto transition-opacity duration-150" wire:loading.class="opacity-50">
                <table class="bo-stack table">
                    <thead>
                        <tr>
                            <th scope="col">Contact</th>
                            <th scope="col">Phone</th>
                            <th scope="col">Address</th>
                            <th scope="col" class="text-right">Bookings</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($contacts as $contact)
                            <tr wire:key="contact-{{ $contact->id }}">
                                <td>
                                    <div class="min-w-0">
                                        <p class="font-semibold">{{ $contact->name }}</p>
                                        <a class="link-hover link break-all text-sm text-base-content/60" href="mailto:{{ $contact->email }}">{{ $contact->email }}</a>
                                    </div>
                                </td>
                                <td data-label="Phone" class="whitespace-nowrap"><a class="link-hover link" href="tel:{{ $contact->phone }}">{{ $contact->phone }}</a></td>
                                <td data-label="Address">{{ $contact->address }}</td>
                                <td data-label="Bookings" class="text-right font-semibold tabular-nums">{{ $contact->bookings_count }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        @include('livewire.fleet.pagination', ['paginator' => $contacts])
    </section>
</div>
