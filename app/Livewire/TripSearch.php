<?php

namespace App\Livewire;

use App\Models\Ports;
use App\Models\Schedules;
use App\Models\Setting;
use Carbon\Carbon;
use Livewire\Component;

// The trip search on /booking/search: trip type, ports, an availability calendar and passengers.
// It only chooses values. Its <form> posts them, as plain fields, to SchedulesController::search.
class TripSearch extends Component
{
    // How far ahead the calendar can be paged
    private const MONTHS_AHEAD = 11;

    // Every public property can be rewritten by the browser: sanitise() runs after each change
    public string $type = 'One Way';
    public string $origin = '';
    public string $destination = '';
    public ?string $departDate = null;
    public ?string $returnDate = null;
    public $passengers = 1;
    public string $month = '';

    // Query results for this request only
    private array $memo = [];

    public function mount(): void
    {
        // Sent back by SchedulesController with an error: start from what was searched.
        // The home page search arrives with the same names in the address.
        $old = fn (string $key) => is_scalar($value = old($key, request()->query($key))) ? (string) $value : '';

        $this->type = $old('type');
        $this->origin = $old('origin');
        $this->destination = $old('destination');
        $this->departDate = $old('depart_date');
        $this->returnDate = $old('return_date');
        $this->passengers = $old('passenger');
        $this->sanitise();

        // Open on the month of the departure, if that day can still be booked
        $this->month = substr($this->departDate ?? $this->month, 0, 7);
    }

    public function updated(): void
    {
        $this->sanitise();
    }

    public function showMonth(string $month): void
    {
        $this->month = $month;
        $this->sanitise();
    }

    public function clearDates(): void
    {
        $this->departDate = $this->returnDate = null;
        $this->resetErrorBag('date');
    }

    // One way: the day is the departure. Round trip: departure, then return, then start over.
    public function pickDay(string $date): void
    {
        $returning = $this->leg() === 'return';
        [$from, $to] = $this->legPorts();
        $this->resetErrorBag('date');

        if ($from === '' || $to === '') {
            $this->addError('date', 'Choose where you are sailing from and to, then pick a day.');
        } elseif (! $this->selectable($from, $to, $date) || ($returning && $date < $this->departDate)) {
            $this->addError('date', 'There are no sailings to book on that day. Pick a day that shows a fare.');
        } elseif ($returning) {
            $this->returnDate = $date;
        } else {
            $this->departDate = $date;
            $this->returnDate = null;
        }

        if (! $this->getErrorBag()->has('date')) {
            $this->month = substr($date, 0, 7);
        }
    }

    // Which date the next click on the calendar sets
    private function leg(): string
    {
        return $this->type === 'Round Trip' && $this->departDate && ! $this->returnDate ? 'return' : 'depart';
    }

    // [from, to] of the leg the calendar is showing
    private function legPorts(): array
    {
        return $this->leg() === 'return' ? [$this->destination, $this->origin] : [$this->origin, $this->destination];
    }

    private function today(): string
    {
        return Carbon::today('Asia/Manila')->toDateString();
    }

    // Forces every property back to something the page itself could have produced
    private function sanitise(): void
    {
        $routes = $this->routes();
        $this->resetErrorBag('date');

        $this->type = $this->type === 'Round Trip' ? 'Round Trip' : 'One Way';
        // Same limit SchedulesController::search enforces
        $this->passengers = max(1, min(Setting::get('max_passengers'), (int) $this->passengers));

        if (! isset($routes[$this->origin])) {
            $this->origin = '';
        }
        $reachable = array_keys($routes[$this->origin] ?? []);
        if (! in_array($this->destination, $reachable, true)) {
            // A port with a single route needs no second choice
            $this->destination = count($reachable) === 1 ? $reachable[0] : '';
        }

        $first = substr($this->today(), 0, 7);
        $last = Carbon::parse($first . '-01')->addMonths(self::MONTHS_AHEAD)->format('Y-m');
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $this->month)) {
            $this->month = $first;
        }
        $this->month = max($first, min($last, $this->month));

        if (! $this->selectable($this->origin, $this->destination, $this->departDate)) {
            $this->departDate = $this->returnDate = null;
        }
        if ($this->type !== 'Round Trip' || $this->returnDate < $this->departDate
            || ! $this->selectable($this->destination, $this->origin, $this->returnDate)) {
            $this->returnDate = null;
        }
    }

    // A real day, today or later, with a sailing that has not left yet on that route
    private function selectable(string $from, string $to, ?string $date): bool
    {
        return $from !== '' && $to !== ''
            && is_string($date) && preg_match('/^(\d{4})-(\d\d)-(\d\d)$/', $date, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])
            && $date >= $this->today()
            && isset($this->days($from, $to, substr($date, 0, 7))[$date]);
    }

    // [port name => location]
    private function ports(): array
    {
        return $this->memo['ports'] ??= Ports::orderBy('id')->pluck('location', 'name')->all();
    }

    // Sailings that can still be booked: the same ones the sailings list offers
    private function sailings()
    {
        return Schedules::openOnline()->reorder();
    }

    // [origin => [destination => crossing time and lowest fare]] for every pair of known ports with a sailing still to leave
    private function routes(): array
    {
        if (! isset($this->memo['routes'])) {
            $ports = $this->ports();
            $legs = $this->sailings()
                ->leftJoin('fares', 'fares.ferry_id', '=', 'schedules.ferry_id')
                ->groupBy('departure_port', 'arrival_port', 'departure_time', 'arrival_time')
                ->orderBy('departure_port')->orderBy('arrival_port')
                ->selectRaw('departure_port, arrival_port, departure_time, arrival_time, MIN(fares.price) as fare')
                ->toBase()->get()
                ->filter(fn ($leg) => isset($ports[$leg->departure_port], $ports[$leg->arrival_port]) && $leg->departure_port !== $leg->arrival_port);

            $this->memo['routes'] = $legs->groupBy(['departure_port', 'arrival_port'])->map(fn ($to) => $to->map(function ($legs) {
                $minutes = $legs->map(function ($leg) {
                    $minutes = intdiv(strtotime($leg->arrival_time) - strtotime($leg->departure_time), 60);

                    return $minutes > 0 ? $minutes : $minutes + 1440;   // arrives the next morning
                });
                $times = [NextSailings::duration($minutes->min()), NextSailings::duration($minutes->max())];
                $fare = $legs->min('fare');

                return ['crossing' => implode(' to ', array_unique($times)), 'fare' => $fare === null ? null : $this->peso((float) $fare)];
            }))->toArray();
        }

        return $this->memo['routes'];
    }

    private function peso(float $fare): string
    {
        return '₱' . number_format($fare, $fare == floor($fare) ? 0 : 2);
    }

    // One row per day: sailings still to leave, the lowest fare among their ferries, their departure times.
    // An empty port means "any port".
    private function dayQuery(string $from, string $to)
    {
        return $this->sailings()
            ->leftJoin('fares', 'fares.ferry_id', '=', 'schedules.ferry_id')
            ->when($from !== '', fn ($query) => $query->where('departure_port', $from))
            ->when($to !== '', fn ($query) => $query->where('arrival_port', $to))
            ->groupBy('departure_date')
            ->orderBy('departure_date')
            ->selectRaw('departure_date as sail_day, COUNT(DISTINCT schedules.id) as sailings, MIN(fares.price) as fare, GROUP_CONCAT(DISTINCT departure_time) as times')
            ->toBase();
    }

    private function dayRows($rows): array
    {
        return $rows->mapWithKeys(fn ($row) => [substr($row->sail_day, 0, 10) => [
            'sailings' => (int) $row->sailings,
            'fare' => $row->fare === null ? null : (float) $row->fare,
            'times' => collect(explode(',', $row->times))->sort()->values()->all(),
        ]])->all();
    }

    // [Y-m-d => day] for one route and month, from a single grouped query
    private function days(string $from, string $to, string $month): array
    {
        return $this->memo["$from|$to|$month"] ??= $this->dayRows(
            $this->dayQuery($from, $to)
                ->whereBetween('departure_date', [$month . '-01', Carbon::parse($month . '-01')->endOfMonth()->toDateString()])
                ->get()
        );
    }

    public function render()
    {
        $today = $this->today();
        $ports = $this->ports();
        $routes = $this->routes();
        $returning = $this->leg() === 'return';
        [$from, $to] = $this->legPorts();
        $routeChosen = $from !== '' && $to !== '';
        $place = fn (string $port) => $ports[$port] ?? '';

        // Earliest day the next click may take
        $floor = $returning ? $this->departDate : $today;
        $days = array_filter($this->days($from, $to, $this->month), fn ($date) => $date >= $floor, ARRAY_FILTER_USE_KEY);

        // Marking the lowest fare says nothing when every day costs the same
        $fares = array_filter(array_column($days, 'fare'), fn ($fare) => $fare !== null);
        $lowest = count(array_unique($fares)) > 1 ? min($fares) : null;

        $clock = fn (string $time) => Carbon::parse($time)->format('g:i A');
        $count = fn (int $n) => $n . ($n === 1 ? ' sailing' : ' sailings');
        $why = match (true) {
            ! $routeChosen => 'Choose where you are sailing from and to, then pick a day.',
            $returning => 'There are no sailings back on that day.',
            default => 'There are no sailings on that day.',
        };

        $first = Carbon::parse($this->month . '-01');
        $weeks = [];
        $week = array_fill(0, $first->dayOfWeek, null);
        for ($day = $first->copy(); $day->month === $first->month; $day->addDay()) {
            $date = $day->toDateString();
            $info = $days[$date] ?? null;
            $picked = match ($date) {
                $this->departDate => 'your departure day',
                $this->returnDate => 'your return day',
                default => null,
            };

            $week[] = [
                'date' => $date,
                'day' => $day->day,
                'info' => $info,
                'fare' => $info && $info['fare'] !== null ? $this->peso($info['fare']) : null,
                'open' => $info && $routeChosen,
                'today' => $date === $today,
                'low' => $info && $lowest !== null && $info['fare'] === $lowest,
                'picked' => (bool) $picked,
                'band' => match (true) {
                    ! $this->returnDate || $this->returnDate === $this->departDate => '',
                    $date === $this->departDate => 'start',
                    $date === $this->returnDate => 'end',
                    $date > $this->departDate && $date < $this->returnDate => 'mid',
                    default => '',
                },
                'why' => $date < $today ? 'That day has passed.' : ($returning && $date < $floor ? 'Your return cannot be before you leave.' : $why),
                'label' => implode(', ', array_filter([
                    $day->format('l, F j'),
                    $info ? $count($info['sailings']) : 'no sailings',
                    $info && $info['fare'] !== null ? 'from ' . str_replace('₱', '', $this->peso($info['fare'])) . ' pesos' : null,
                    $date === $today ? 'today' : null,
                    $picked,
                ])),
                // Where each sailing sits on the cell's midnight-to-midnight track, in percent
                'marks' => array_map(fn ($time) => round((strtotime("1970-01-01 $time UTC") % 86400) / 864, 1), $info['times'] ?? []),
                'tip' => $info
                    ? $day->format('D, M j') . ': ' . (count($info['times']) > 4
                            ? $count($info['sailings']) . ', first at ' . $clock($info['times'][0])
                            : 'sails ' . implode(', ', array_map($clock, $info['times'])))
                        . ($info['fare'] !== null ? ', from ₱ ' . number_format($info['fare'], 2) : '')
                    : null,
            ];

            if (count($week) === 7) {
                // Weeks that are over would only be rows of dead days
                if ($date >= $today) {
                    $weeks[] = $week;
                }
                $week = [];
            }
        }
        if ($week) {
            $weeks[] = array_pad($week, 7, null);
        }

        // Where Tab lands in the grid: the chosen day, else today, else the first day that sails
        $inMonth = fn (?string $date) => $date && str_starts_with($date, $this->month) ? $date : null;
        $focus = $inMonth($this->returnDate) ?? $inMonth($this->departDate) ?? $inMonth($today) ?? array_key_first($days) ?? $this->month . '-01';

        // The next few days that sail on this leg, whatever month they fall in
        $soon = [];
        if ($routeChosen) {
            foreach ($this->dayRows($this->dayQuery($from, $to)->where('departure_date', '>=', $floor)->limit(5)->get()) as $date => $info) {
                $soon[] = [
                    'date' => $date,
                    'name' => match ($date) {
                        $today => 'Today',
                        Carbon::parse($today)->addDay()->toDateString() => 'Tomorrow',
                        default => Carbon::parse($date)->format('D, M j'),
                    },
                    'fare' => $info['fare'] !== null ? $this->peso($info['fare']) : null,
                    'picked' => $date === ($returning ? $this->returnDate : $this->departDate),
                ];
            }
        }

        $short = fn (?string $date) => $date ? Carbon::parse($date)->format('D, M j') : '';
        $nights = $this->returnDate ? Carbon::parse($this->departDate)->diffInDays(Carbon::parse($this->returnDate)) : 0;
        $stay = match ($nights) {
            0 => 'back the same day',
            1 => '1 night',
            default => $nights . ' nights',
        };
        $dates = match (true) {
            ! $this->departDate => '',
            $this->type === 'One Way' => $short($this->departDate),
            ! $this->returnDate => $short($this->departDate) . ' → return day to pick',
            default => $short($this->departDate) . ' → ' . $short($this->returnDate) . ', ' . $stay,
        };

        [$headline, $subline] = match (true) {
            $this->origin === '' => ['When are you sailing?', 'These are the days with sailings on any route. Choose your ports to pick one.'],
            $this->destination === '' => ['Sailings from ' . $place($this->origin), 'Choose where you are going to pick a day.'],
            ! $this->departDate => ['Pick your departure day', $place($this->origin) . ' to ' . $place($this->destination)],
            $returning => ['Now pick your return day', 'Leaving ' . $short($this->departDate) . '. These are the sailings back from ' . $place($this->destination) . '.'],
            $this->type === 'One Way' => [$short($this->departDate), 'One way, ' . $place($this->origin) . ' to ' . $place($this->destination)],
            default => [$short($this->departDate) . ' → ' . $short($this->returnDate), ucfirst($stay) . ', ' . $place($this->origin) . ' to ' . $place($this->destination) . ' and back'],
        };

        $limit = [substr($today, 0, 7), Carbon::parse($today)->startOfMonth()->addMonths(self::MONTHS_AHEAD)->format('Y-m')];

        return view('livewire.trip-search', [
            'ports' => $ports,
            // What the port menus know; the browser builds them, so choosing never waits for a request
            'places' => collect($ports)->map(fn ($city, $name) => ['name' => $name, 'city' => $city, 'sails' => $routes[$name] ?? []])->values()->all(),
            'returning' => $returning,
            'routeChosen' => $routeChosen,
            'days' => $days,
            'weeks' => $weeks,
            'focus' => $focus,
            'soon' => $soon,
            'title' => $first->format('F Y'),
            // First day and last month the arrow keys can reach
            'limit' => [Carbon::parse($today)->startOfWeek(Carbon::SUNDAY)->toDateString(), $limit[1]],
            'prev' => $this->month > $limit[0] ? $first->copy()->subMonth()->format('Y-m') : null,
            'next' => $this->month < $limit[1] ? $first->copy()->addMonth()->format('Y-m') : null,
            'headline' => $headline,
            'subline' => $subline,
            'dates' => $dates,
            'lowest' => $lowest,
            // What the search still needs, shown in place of the button's label; null once it can run
            'reason' => match (true) {
                $this->origin === '' => 'Choose a departure port',
                $this->destination === '' => 'Choose a destination',
                ! $this->departDate => 'Pick a departure day',
                $returning => 'Pick a return day',
                default => null,
            },
        ]);
    }
}
