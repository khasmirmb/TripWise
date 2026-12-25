{{-- How long the places of an unpaid booking are still kept ($held is Booking::heldUntil). At the end the pay buttons of the page go off. --}}
<div id="hold" data-seconds="{{ max(0, now()->diffInSeconds($held, false)) }}" class="mb-6 rounded-2xl border-2 border-base-content p-4 data-[low]:border-error data-[over]:border-error">
    <div data-counting class="flex items-center justify-between gap-4 [&[hidden]]:hidden">
        <p class="font-semibold leading-snug">Your seats are held for <span class="block text-sm font-normal text-base-content/70">until {{ $held->format('g:i A') }}, Manila time</span></p>
        <p data-clock role="timer" class="font-display text-4xl font-extrabold leading-none tracking-tight tabular-nums">{{ gmdate($held->diffInHours() ? 'G:i:s' : 'i:s', max(0, now()->diffInSeconds($held, false))) }}</p>
    </div>
    <div data-ended hidden>
        <p class="font-display text-xl font-bold leading-snug">Your seats are no longer held</p>
        <p class="mt-1 text-base-content/70">The time to pay ran out, so the seats went back on sale. Nothing was charged.</p>
        <a href="{{ route('booking.schedule.show') }}" class="mt-3 flex min-h-12 items-center justify-center rounded-xl border-2 border-base-content px-4 font-semibold transition duration-150 ease-out hover:bg-base-content hover:text-base-100 active:scale-[.98] motion-reduce:transition-none">Back to the sailings</a>
    </div>
    <p role="status" class="sr-only"></p>
</div>
<script>
    (() => {
        const hold = document.getElementById('hold');
        const clock = hold.querySelector('[data-clock]');
        const says = hold.querySelector('[role=status]');
        // Seconds from the server, not its clock time: the clock of the customer's phone may be off
        const end = Date.now() + hold.dataset.seconds * 1000;
        const two = (n) => String(n).padStart(2, '0');
        let timer;

        const tick = () => {
            const left = Math.max(0, Math.round((end - Date.now()) / 1000));
            const hours = Math.floor(left / 3600);
            clock.textContent = `${hours ? `${hours}:` : ''}${two(Math.floor(left / 60) % 60)}:${two(left % 60)}`;
            hold.toggleAttribute('data-low', left < 300);
            if (left < 300 && left > 0 && ! says.textContent) says.textContent = 'Less than 5 minutes left to pay.';
            if (left) return;

            clearInterval(timer);
            hold.setAttribute('data-over', '');
            hold.querySelector('[data-counting]').hidden = true;
            hold.querySelector('[data-ended]').hidden = false;
            says.textContent = 'The time to pay ran out. Your seats are no longer held.';
            for (let next = hold; next = next.nextElementSibling;) next.hidden = true; // everything about paying
        };

        timer = setInterval(tick, 1000);
        document.addEventListener('DOMContentLoaded', tick);
    })();
</script>
