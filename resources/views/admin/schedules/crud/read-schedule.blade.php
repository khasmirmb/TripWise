{{-- Sailing sheet, one per row of the schedules list. Expects $schedule, $departs, $arrives (Carbon) and $load
     (booked / available / total / percent, from SchedulesTable::load). --}}
<dialog id="schedule-read{{ $schedule->id }}" class="modal text-left">
    <div class="modal-box w-11/12 max-w-2xl">
        <div class="flex items-start justify-between gap-3">
            <div>
                <p class="text-sm text-base-content/60">Sailing</p>
                <h3 class="font-display text-2xl font-bold tracking-tight tabular-nums">{{ $schedule->schedule_number }}</h3>
            </div>
            @include('admin.components.status', ['status' => $schedule->schedule_status])
        </div>

        <div class="mt-5 rounded-xl border border-base-300">
            <div class="grid grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)] items-center gap-3 p-4">
                <div>
                    <p class="text-xs text-base-content/60">From</p>
                    <p class="font-display text-lg font-bold leading-tight">{{ $schedule->departure_port }}</p>
                    <p class="mt-2 font-display text-xl font-bold leading-none tabular-nums">{{ $departs->format('g:i A') }}</p>
                    <p class="mt-1 text-sm text-base-content/70">{{ $departs->format('D, M j, Y') }}</p>
                </div>
                @include('livewire.fleet.icon', ['name' => 'arrow', 'class' => 'size-6 text-base-content/40'])
                <div class="text-right">
                    <p class="text-xs text-base-content/60">To</p>
                    <p class="font-display text-lg font-bold leading-tight">{{ $schedule->arrival_port }}</p>
                    <p class="mt-2 font-display text-xl font-bold leading-none tabular-nums">{{ $arrives->format('g:i A') }}</p>
                    <p class="mt-1 text-sm text-base-content/70">{{ $arrives->format('D, M j, Y') }}</p>
                </div>
            </div>
            <div class="flex items-center gap-3 border-t border-dashed border-base-300 px-4 py-3">
                <img class="h-10 w-16 rounded-md object-cover" loading="lazy" src="{{ asset('ferries/' . ($schedule->ferries->image ?: 'default.png')) }}" alt="">
                <div class="min-w-0 text-sm">
                    <p class="font-semibold">{{ $schedule->ferries->name }}</p>
                    <p class="text-base-content/60">Carries {{ $schedule->ferries->capacity }} passengers</p>
                </div>
            </div>
        </div>

        <div class="mt-5">
            <div class="flex items-baseline justify-between gap-3">
                <h4 class="font-display text-base font-semibold">Seats</h4>
                @if ($load['total'])
                    <p class="text-sm tabular-nums text-base-content/60">{{ $load['percent'] }}% booked</p>
                @endif
            </div>
            @if ($load['total'])
                <div class="mt-2 h-2 overflow-hidden rounded-full bg-base-300" role="img" aria-label="{{ $load['booked'] }} of {{ $load['total'] }} seats booked">
                    <div class="h-full rounded-full {{ $load['percent'] >= 85 ? 'bg-accent' : 'bg-primary' }}" style="width: {{ $load['percent'] }}%"></div>
                </div>
            @endif
            <dl class="mt-3 grid grid-cols-3 divide-x divide-base-300 rounded-xl border border-base-300 text-center">
                @foreach (['On sale' => $load['total'], 'Booked' => $load['booked'], 'Available' => $load['available']] as $label => $number)
                    <div class="px-2 py-3">
                        <dt class="text-xs text-base-content/60">{{ $label }}</dt>
                        <dd class="font-display text-2xl font-bold tabular-nums">{{ $number }}</dd>
                    </div>
                @endforeach
            </dl>
        </div>

        <div class="mt-5">
            <h4 class="font-display text-base font-semibold">Fares</h4>
            <ul class="mt-2 divide-y divide-base-300 rounded-xl border border-base-300 text-sm">
                @forelse ($schedule->ferries->fares as $fare)
                    <li class="flex items-baseline justify-between gap-3 px-4 py-2.5">
                        <span class="font-medium">{{ $fare->type }} <span class="font-normal text-base-content/60">{{ $fare->seats }} seats</span></span>
                        <span class="font-semibold tabular-nums">₱ {{ number_format($fare->price, 2) }}</span>
                    </li>
                @empty
                    <li class="px-4 py-3 text-base-content/70">This ferry has no fares yet.</li>
                @endforelse
            </ul>
        </div>

        <div class="modal-action">
            <form method="dialog"><button class="btn btn-ghost">Close</button></form>
            <a href="{{ route($scope . '.schedule.seats', ['schedule' => $schedule->id]) }}" class="btn btn-outline">View seats</a>
            @if ($scope === 'admin')
                <a href="{{ route('admin.schedule.edit', ['schedule' => $schedule->id]) }}" class="btn btn-primary">Edit sailing</a>
            @endif
        </div>
    </div>
    <form method="dialog" class="modal-backdrop"><button>close</button></form>
</dialog>
