<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** What an administrator changed under Settings. The fields and their defaults are in config/site.php. */
class Setting extends Model
{
    protected $primaryKey = 'key';
    protected $keyType = 'string';
    public $incrementing = false;
    protected $fillable = ['key', 'value'];

    /** Folder in public/ for photos uploaded under Settings. */
    const UPLOADS = 'uploads/site';

    /** The saved value of a field in config/site.php, or its default. */
    public static function get(string $key): mixed
    {
        $field = self::field($key);
        $value = self::changed()[$key] ?? $field['default'];

        return match ($field['type']) {
            'toggle' => (bool) $value,
            'number' => (int) $value,
            'percent' => (float) $value,
            default => (string) $value,
        };
    }

    /** Address of a photo field; the default when its file has gone missing. */
    public static function photo(string $key): string
    {
        $path = self::get($key);

        return asset(is_file(public_path($path)) ? $path : self::field($key)['default']);
    }

    /** Address of the uploaded logo. It keeps its filename, so the version makes browsers fetch a new one at once. */
    public static function logoUrl(): string
    {
        return asset('logo/tripwise.png') . '?v=' . @filemtime(public_path('logo/tripwise.png'));
    }

    public static function field(string $key): array
    {
        foreach (config('site.tabs') as $tab) {
            if (isset($tab['fields'][$key])) {
                return $tab['fields'][$key];
            }
        }

        throw new \InvalidArgumentException("There is no setting called $key in config/site.php.");
    }

    /** The last change of a hold_* setting: ['at' => Carbon, 'minutes' => the hold of bookings made before it]; null if it never changed. */
    public static function lastChange(string $key): ?array
    {
        if (! $change = self::changed()["$key.change"] ?? null) {
            return null;
        }

        [$minutes, $at] = explode('@', $change);

        return ['minutes' => (int) $minutes, 'at' => \Carbon\Carbon::createFromTimestamp((int) $at, config('app.timezone'))];
    }

    /** The hold for bookings already made, now that it changes: never shorter than any of them was promised. */
    private static function holdBefore(string $key): int
    {
        $now = self::get($key) * ($key === 'hold_counter_hours' ? 60 : 1);
        $last = self::lastChange($key);

        // Two changes close together, such as a typing mistake put right: bookings from before the first still count
        return $last && $last['at']->copy()->addMinutes($last['minutes'])->isFuture() ? max($now, $last['minutes']) : $now;
    }

    /** Save [key => value]; null goes back to the default. */
    public static function put(array $values): void
    {
        DB::transaction(function () use ($values) {
            // For Booking::insideHold()
            foreach (['hold_online_minutes', 'hold_counter_hours'] as $key) {
                if (array_key_exists($key, $values) && self::get($key) !== (int) ($values[$key] ?? self::field($key)['default'])) {
                    self::updateOrCreate(['key' => "$key.change"], ['value' => self::holdBefore($key) . '@' . now()->timestamp]);
                }
            }

            foreach ($values as $key => $value) {
                $value === null
                    ? self::whereKey($key)->delete()
                    : self::updateOrCreate(['key' => $key], ['value' => is_bool($value) ? (string) (int) $value : (string) $value]);
            }
        });

        app()->forgetInstance('site-settings');
        self::applyToConfig();
    }

    /** The settings Laravel itself, or existing code, reads from config. */
    public static function applyToConfig(): void
    {
        config(['app.name' => self::get('site_name'), 'mail.from.name' => self::get('site_name')]);

        foreach (array_keys(config('services.payment.fees')) as $method) {
            config(["services.payment.fees.$method" => self::get("charge_$method") / 100]);
        }
    }

    /** Read once per request. Empty until the settings table has been migrated. */
    private static function changed(): array
    {
        if (! app()->bound('site-settings')) {
            app()->instance('site-settings', rescue(fn () => self::pluck('value', 'key')->all(), [], false));
        }

        return app('site-settings');
    }
}
