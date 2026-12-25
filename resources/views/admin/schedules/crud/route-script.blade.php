{{-- The state of both schedule forms and their live preview: <form x-data="schedulePlan({...})">. Expects $ports and $network. --}}
<script>
    document.addEventListener('alpine:init', () => {
        const iso = (date) => [date.getFullYear(), String(date.getMonth() + 1).padStart(2, '0'), String(date.getDate()).padStart(2, '0')].join('-')
        const day = (text) => new Date(text + 'T00:00')
        const WEEKDAYS = ['su', 'mo', 'tu', 'we', 'th', 'fr', 'sa']

        // One state for both forms: `run` is a range with weekdays (add), otherwise a single date (edit)
        Alpine.data('schedulePlan', (options) => ({
            origin: '', destination: '', vessel: '', start: '', end: '', days: [], today: '', run: false,
            schedule: null, was: null, bookings: 0, ports: @js($ports->pluck('location', 'name')), preview: '',
            // Where a new sailing may go: { from: { to: crossing minutes, or null when not known } }
            network: @js((object) array_map(fn ($to) => (object) $to, $network)), filled: '',
            departure: '', arrival: '', status: '',
            sailings: null, terminal: '', tooMany: false, failed: '', busy: false, skip: [], asked: '',
            offset: 0, request: null,
            ...options,

            init() {
                this.$nextTick(() => this.read())
                for (const key of ['origin', 'destination', 'vessel', 'days', 'start', 'end']) this.$watch(key, () => this.read())
                this.$watch('origin', () => { if (! this.routes.includes(this.destination)) this.destination = '' })
                // A chosen route sets the arrival; after that it follows the departure until someone types their own
                for (const key of ['origin', 'destination']) this.$watch(key, () => this.land(true))
                this.$nextTick(() => { if (this.arrival === this.lands) this.filled = this.arrival })
            },

            // The shared date and time controls keep their value in a real field of the form
            read() {
                const field = (name) => new FormData(this.$root).get(name) ?? ''
                this.departure = field('departure_time')
                this.arrival = field('arrival_time')
                if (! this.run) {
                    this.start = field('start_date')
                    this.status = field('schedule_status')
                }
                this.land()
                this.look()
            },

            // The route a sailing already has stays allowed, even when it was switched off since
            get routes() {
                const to = Object.keys(this.network[this.origin] ?? {})
                return this.was?.origin === this.origin ? [...new Set([...to, this.was.destination])] : to
            },
            get lands() {
                const minutes = this.network[this.origin]?.[this.destination]
                if (! minutes || ! this.departure) return ''
                const [h, m] = this.departure.split(':').map(Number)
                const at = (h * 60 + m + minutes) % 1440
                return String(Math.floor(at / 60)).padStart(2, '0') + ':' + String(at % 60).padStart(2, '0')
            },
            land(chosen = false) {
                if (! this.lands || this.lands === this.arrival || ! (chosen || ! this.arrival || this.arrival === this.filled)) return
                const field = this.$root.elements.arrival_time
                this.arrival = this.filled = field.value = this.lands
                field.dispatchEvent(new Event('change', { bubbles: true }))
            },
            long(minutes) {
                return [Math.floor(minutes / 60) ? Math.floor(minutes / 60) + ' h' : '', minutes % 60 ? (minutes % 60) + ' min' : ''].filter(Boolean).join(' ')
            },

            get steps() {
                return [
                    ['Route', this.origin && this.destination],
                    ['Vessel', this.vessel],
                    ...(this.run ? [['Weekdays', this.days.length], ['First and last day', this.start && this.end]] : [['Date', this.start]]),
                    ['Departure and arrival times', this.departure && this.arrival && this.departure !== this.arrival],
                ]
            },
            get ready() { return this.steps.every(([, done]) => done) },
            // Without the dates the person chose to leave out
            get kept() { return (this.sailings ?? []).filter((sailing) => ! this.skip.includes(sailing.date)) },
            get problems() { return this.kept.filter((sailing) => sailing.problem) },
            get blocked() { return this.busy || this.tooMany || !! this.failed || (!! this.sailings && ! this.kept.length) || this.problems.length > 0 },
            get summary() {
                if (! this.kept.length) return ''
                const names = { mo: 'Mon', tu: 'Tue', we: 'Wed', th: 'Thu', fr: 'Fri', sa: 'Sat', su: 'Sun' }
                const days = Object.keys(names).filter((d) => this.days.includes(d)).map((d) => names[d])
                const short = { month: 'short', day: 'numeric' }
                const when = this.kept.length === 1
                    ? 'Once, on ' + this.date(this.kept[0].date)
                    : 'Every ' + (days.length === 7 ? 'day' : days.join(', ').replace(/, (?=[^,]*$)/, ' and '))
                const run = this.kept.length === 1 ? '' : `, from ${this.date(this.kept[0].date, short)} to ${this.date(this.kept.at(-1).date, short)}`
                return `${when} at ${this.clock(this.departure)}${run}${this.skip.length ? `, leaving out ${this.skip.length} ${this.skip.length === 1 ? 'date' : 'dates'}` : ''}.`
            },

            // Asks the server, which runs the same plan and checks as saving
            look() {
                const query = new URLSearchParams({ origin: this.origin, destination: this.destination, vessel: this.vessel, start_date: this.start, departure_time: this.departure, arrival_time: this.arrival })
                if (this.run) { query.set('end_date', this.end); this.days.forEach((d) => query.append('days[]', d)) }
                if (this.schedule) query.set('schedule', this.schedule)
                if (this.asked === query.toString()) return

                this.asked = query.toString()
                this.skip = []
                this.request?.abort()
                clearTimeout(this.timer)
                if (! this.ready) { this.sailings = null; this.tooMany = false; this.failed = ''; this.busy = false; return }

                this.busy = true
                this.timer = setTimeout(async () => {
                    const request = this.request = new AbortController()

                    try {
                        const response = await fetch(this.preview + '?' + query, { headers: { Accept: 'application/json' }, signal: request.signal })
                        const data = await response.json()
                        this.failed = response.ok ? '' : (Object.values(data.errors ?? {})[0]?.[0] ?? 'The preview could not be loaded. You can still save: everything is checked again.')
                        this.sailings = response.ok ? data.sailings : null
                        this.terminal = response.ok ? data.terminal : ''
                        this.tooMany = response.ok && data.tooMany
                        this.busy = false
                    } catch (error) {
                        if (error.name === 'AbortError') return
                        this.sailings = null
                        this.failed = ''
                        this.busy = false
                    }
                }, 250)
            },

            date(text, format = { weekday: 'short', month: 'short', day: 'numeric' }) { return text ? day(text).toLocaleDateString('en-US', format) : '' },
            clock(time) {
                if (! time) return ''
                const [h, m] = time.split(':').map(Number)
                return `${h % 12 || 12}:${String(m).padStart(2, '0')} ${h < 12 ? 'AM' : 'PM'}`
            },
            get overnight() { return !! this.departure && !! this.arrival && this.arrival < this.departure },
            get crossing() {
                if (! this.departure || ! this.arrival || this.departure === this.arrival) return ''
                const minutes = (time) => time.split(':').reduce((h, m) => h * 60 + Number(m), 0)
                return this.long((minutes(this.arrival) - minutes(this.departure) + 1440) % 1440)
            },

            // Range calendar
            month(i) { const now = day(this.today); return new Date(now.getFullYear(), now.getMonth() + this.offset + i, 1) },
            cells(i) {
                const first = this.month(i)
                const blanks = Array.from({ length: (first.getDay() + 6) % 7 }, (_, n) => ({ key: `b${n}` }))
                const count = new Date(first.getFullYear(), first.getMonth() + 1, 0).getDate()
                return blanks.concat(Array.from({ length: count }, (_, n) => {
                    const at = new Date(first.getFullYear(), first.getMonth(), n + 1)
                    const date = iso(at)
                    const last = this.end || this.start
                    const inside = !! this.start && date >= this.start && date <= last
                    return {
                        key: date, date, number: n + 1, past: date < this.today, inside,
                        edge: date === this.start || date === this.end,
                        sails: inside && this.days.includes(WEEKDAYS[at.getDay()]) && ! this.skip.includes(date),
                        problem: this.problems.find((sailing) => sailing.date === date)?.problem ?? null,
                    }
                }))
            },
            pick(date) {
                if (! this.start || this.end || date < this.start) { this.start = date; this.end = '' } else { this.end = date }
            },

            // A change that reaches people with a booking is confirmed first
            get moved() {
                return !! this.was && (this.origin !== this.was.origin || this.destination !== this.was.destination || String(this.vessel) !== String(this.was.vessel)
                    || this.start !== this.was.start || this.departure !== this.was.departure || this.arrival !== this.was.arrival)
            },
            get cancelling() { return !! this.was && this.status === 'Canceled' && this.was.status !== 'Canceled' },
            save(event) {
                this.read()
                if (this.bookings && (this.moved || this.cancelling)) {
                    event.preventDefault()
                    document.getElementById('confirm-change').showModal()
                }
            },
        }))
    })
</script>
