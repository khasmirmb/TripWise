<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class Ports extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'location', 'photo', 'address', 'phone', 'opening_hours', 'checkin_minutes', 'notes', 'map_url', 'latitude', 'longitude', 'is_active'];

    protected $casts = ['is_active' => 'boolean', 'checkin_minutes' => 'integer', 'latitude' => 'float', 'longitude' => 'float'];

    /** The licensed photos of public/images that really show the place, by city: [file, what it shows, credit]. */
    const PHOTOS = [
        'Zamboanga City' => ['images/bg-booking.jpg', 'Zamboanga City and Great Santa Cruz Island from the Basilan Strait', 'Ralff Nestor Nacor, CC BY-SA 4.0'],
        'Lamitan' => ['images/place2.jpg', 'A ferry on its way to Basilan Island', 'Aldous Mariano Cariño, CC BY-SA 4.0'],
        'Isabela' => ['images/place2.jpg', 'A ferry on its way to Basilan Island', 'Aldous Mariano Cariño, CC BY-SA 4.0'],
    ];

    /** Remembered once true; see ready(). */
    public static bool $ready = false;

    /**
     * False until the migration with port details and port_routes has been run. Until then a port is a name and
     * a city, its other attributes read as null, and every port is a destination of every other.
     */
    public static function ready(): bool
    {
        return static::$ready = static::$ready || Schema::hasTable('port_routes');
    }

    /** Remembered once true; see hasPositions(). */
    public static bool $positions = false;

    /** False until the migration with latitude and longitude has been run; before that no port has a place on the map. */
    public static function hasPositions(): bool
    {
        return static::$positions = static::$positions || Schema::hasColumn('ports', 'latitude');
    }

    /** The routes that start here,switched off ones too: ports with pivot crossing_minutes and is_active. */
    public function routes(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'port_routes', 'from_port_id', 'to_port_id')
            ->withPivot('crossing_minutes', 'is_active')->withTimestamps();
    }

    /** A closed port takes no new sailings. Those already on the timetable stay. */
    public function isClosed(): bool
    {
        return $this->is_active === false;
    }

    /**
     * Where a NEW sailing may go, for all ports in two queries: [from name => [to name => crossing minutes]].
     * Closed ports and switched off routes are left out. Minutes are null before the migration.
     */
    public static function network(): array
    {
        $names = static::orderBy('name')->get()->reject->isClosed()->pluck('name', 'id');

        if (! static::ready()) {
            return $names->mapWithKeys(fn ($from) => [$from => $names->reject(fn ($to) => $to === $from)->mapWithKeys(fn ($to) => [$to => null])->all()])->all();
        }

        $routes = DB::table('port_routes')->where('is_active', true)->get()->groupBy('from_port_id');

        return $names->mapWithKeys(fn ($from, $id) => [$from => ($routes[$id] ?? collect())
            ->filter(fn ($route) => isset($names[$route->to_port_id]))
            ->mapWithKeys(fn ($route) => [$names[$route->to_port_id] => (int) $route->crossing_minutes])
            ->sortKeys()->all()])->all();
    }

    /** This port's row of network(): [to name => crossing minutes]. */
    public function destinations(): array
    {
        return static::network()[$this->name] ?? [];
    }

    /** The port's own photo, or a licensed one of its city: [url, what it shows, credit or null]. Null when there is none. */
    public function picture(): ?array
    {
        if ($this->photo) {
            return [asset('ports/' . $this->photo), $this->name, null];
        }

        [$file, $shows, $credit] = self::PHOTOS[$this->location] ?? [null, null, null];

        return $file ? [asset($file), $shows, $credit] : null;
    }

    /** "Zamboanga Port" reads better as "Zamboanga" next to a time. */
    public static function place(string $name): string
    {
        return trim(Str::replaceLast('Port', '', $name)) ?: $name;
    }

    /** The crossings still on the timetable (of one port, by name), one row per ferry, direction and departure time. */
    public static function crossings(?string $port = null): Collection
    {
        return Schedules::upcoming()->reorder()
            ->when($port, fn ($query) => $query->where(fn ($query) => $query->where('departure_port', $port)->orWhere('arrival_port', $port)))
            ->select('ferry_id', 'departure_port', 'arrival_port', 'departure_time', 'arrival_time')
            ->distinct()->orderBy('departure_time')
            ->toBase()->get();
    }
}
