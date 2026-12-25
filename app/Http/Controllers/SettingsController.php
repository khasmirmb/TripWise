<?php

namespace App\Http\Controllers;

use App\Models\Accommodation;
use App\Models\CargoRate;
use App\Models\Fares;
use App\Models\Fee;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SettingsController extends Controller
{
    public function index(?string $tab = null)
    {
        return view('admin.settings.setting', [
            'tab' => $tab ?? 'brand',
            'canSave' => Schema::hasTable('settings'),
            'fee' => Fee::firstOrNew(),
            'accommodations' => Accommodation::orderBy('acc_type')->get(),
            // Where each class is sold, by its name
            'fares' => Fares::with('ferries')->orderBy('price')->get()->groupBy('type'),
            // null until the cargo migration has been run: the view then leaves the section out
            'cargoRates' => CargoRate::ready() ? CargoRate::orderBy('price')->get()->groupBy('category') : null,
        ]);
    }

    /** Save one tab of config/site.php. `reset[]` names fields that go back to their default. */
    public function save(Request $request, string $tab)
    {
        $fields = config('site.tabs')[$tab]['fields'] ?? abort(404);

        if (! Schema::hasTable('settings')) {
            return back()->withInput()->with('error', 'Settings cannot be saved until the database update has been run (php artisan migrate).');
        }

        $reset = array_intersect(array_keys($fields), (array) $request->input('reset', []));
        $active = array_diff_key($fields, array_flip($reset));
        $data = $request->validate(array_map([$this, 'rules'], $active), [], array_map(fn ($field) => Str::lower($field['label']), $active));

        $values = array_fill_keys($reset, null);

        foreach ($active as $key => $field) {
            if ($field['type'] === 'toggle') {
                $values[$key] = $request->boolean($key);
            } elseif ($field['type'] !== 'photo') {
                $values[$key] = $data[$key] ?? '';
            }
        }

        $ways = array_filter($values, fn ($key) => str_starts_with($key, 'pay_'), ARRAY_FILTER_USE_KEY);

        if ($tab === 'payments' && ! array_filter($ways, fn ($on) => $on ?? true)) {
            throw ValidationException::withMessages(['pay_counter' => 'Leave at least one way to pay switched on.']);
        }

        if ($tab === 'terminal') {
            // Minutes before departure, so each step has to be a smaller number than the one before it
            $minutes = fn ($key) => (int) ($values[$key] ?? $fields[$key]['default']);
            $wrong = array_filter([
                'arrive_minutes' => $minutes('arrive_minutes') > $minutes('checkin_opens_minutes') ? 'Passengers cannot be asked to come before check-in opens.' : null,
                'boarding_opens_minutes' => $minutes('boarding_opens_minutes') > $minutes('arrive_minutes') ? 'Boarding cannot start before passengers have to be at the port.' : null,
                'boarding_closes_minutes' => $minutes('boarding_closes_minutes') >= $minutes('boarding_opens_minutes') ? 'Boarding has to close after it starts, so use fewer minutes than for its start.' : null,
            ]);

            if ($wrong) {
                throw ValidationException::withMessages($wrong);
            }
        }

        $replaced = [];

        foreach ($fields as $key => $field) {
            if ($field['type'] !== 'photo' || (! in_array($key, $reset) && ! $request->hasFile($key))) {
                continue;
            }

            $replaced[] = Setting::get($key);

            if (! in_array($key, $reset)) {
                // Our own name, and an extension read from the content: nothing of the uploaded file's name reaches the disk
                $file = $request->file($key);
                $name = $key . '-' . Str::random(16) . '.' . $file->extension();
                $file->move(public_path(Setting::UPLOADS), $name);
                $values[$key] = Setting::UPLOADS . '/' . $name;
            }
        }

        Setting::put($values);

        // Only once the new ones are saved, and never a picture that came with the site
        foreach ($replaced as $old) {
            if (str_starts_with($old, Setting::UPLOADS . '/')) {
                File::delete(public_path($old));
            }
        }

        return redirect()->route('admin.settings', $tab)->with('success', config('site.tabs')[$tab]['label'] . ' saved.');
    }

    private function rules(array $field): array
    {
        $empty = empty($field['required']) ? 'nullable' : 'required';

        return match ($field['type']) {
            'toggle' => ['nullable', 'boolean'],
            'number' => ['required', 'integer', 'min:' . $field['min'], 'max:' . $field['max']],
            'percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'photo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:8192', 'dimensions:min_width=600,min_height=400,max_width=8000,max_height=8000'],
            'email' => [$empty, 'email', 'max:255'],
            'tel' => [$empty, 'string', 'max:40', 'regex:/^[0-9+() .\/-]+$/'],
            'url' => [$empty, 'url:http,https', 'max:255'],
            'choice' => ['required', Rule::in(array_keys($field['options']))],
            default => [$empty, 'string', 'max:' . ($field['max'] ?? 255)],
        };
    }
}
