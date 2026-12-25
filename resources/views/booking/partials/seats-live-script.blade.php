{{-- Keeps seat states on an open page fresh: a tiny JSON question (Schedules::liveUrl) while the tab is in view.
     Livewire renders again only when the answer differs from what the page shows. --}}
<script>
    // Asks url() every so often and hands the answer to heard(). Returns a function that asks at once.
    window.seatsLive ??= (url, every, heard) => {
        let timer, busy = false, again = false;
        const ask = async () => {
            clearTimeout(timer);
            if (busy) return again = true;
            if (document.hidden) return; // visibilitychange picks it up again

            let wait = every * 5; // an error, or nothing to ask about yet
            const asked = Date.now();
            busy = true;
            try {
                const answer = url() && await fetch(url(), { credentials: 'omit', headers: { Accept: 'application/json' }, signal: AbortSignal.timeout(10000) });
                if (answer?.ok) {
                    const now = await answer.json();
                    const took = Date.now() - asked;
                    wait = Math.max(every - took, took); // a slow server gets a pause as long as its answer took
                    await heard(now);
                }
            } catch {}
            busy = false;
            timer = setTimeout(ask, again ? 0 : wait);
            again = false;
        };

        document.addEventListener('visibilitychange', ask);
        timer = setTimeout(ask, every);
        return ask;
    };

    // livewire/sailing-picker: seats left on the sailings in view
    window.liveSailings ??= (root, wire) => {
        const flat = (sailings) => JSON.stringify(Object.entries(sailings).map(([id, sailing]) => [id, sailing.left, sailing.open]));
        let last;

        seatsLive(() => root.dataset.seatsUrl, 2500, (now) => {
            const said = flat(now);
            if (said === last || said === flat(JSON.parse(root.dataset.seats))) return;
            last = said;
            return wire.$refresh();
        });
    };

    // livewire/seat-picker: `map` is its Alpine data (pick, say)
    window.liveSeatMap ??= (root, wire, map) => {
        const calm = matchMedia('(prefers-reduced-motion: reduce)').matches;

        // However the news arrives (this question, the slow poll, a refused claim), the seat changes state here
        new MutationObserver((changes) => {
            const gone = changes.filter(({ target, oldValue }) => oldValue === 'available' && target.dataset.state === 'taken').map(({ target }) => target);
            if (! gone.length) return;

            const numbers = gone.map((seat) => seat.title.match(/^Seat ([^,]+)/)?.[1]).filter(Boolean);
            gone.forEach((seat) => seat.animate(
                [{ backgroundColor: 'oklch(var(--er))', scale: calm ? 1 : 1.35 }, { backgroundColor: 'oklch(var(--er))', offset: .35 }, { scale: 1 }],
                { duration: 1400, easing: 'cubic-bezier(.2, .7, .3, 1)' },
            ));

            const wanted = numbers.find((number) => number === map.pick?.number);
            if (wanted) map.pick = null;
            map.say(wanted ? `Seat ${wanted} was just taken. Please choose another one.`
                : numbers.length === 1 ? `Seat ${numbers[0]} was just taken.`
                : `${numbers.length} seats were just taken.`);
        }).observe(root, { subtree: true, attributes: true, attributeOldValue: true, attributeFilter: ['data-state'] });

        let last;
        return seatsLive(() => root.dataset.seatsUrl, 2000, (now) => {
            const seats = Object.values(now)[0]?.seats;
            if (! seats || seats === last || seats === root.dataset.seats) return;
            last = seats;
            return wire.$refresh();
        });
    };
</script>
