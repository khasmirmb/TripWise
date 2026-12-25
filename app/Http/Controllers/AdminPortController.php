<?php

namespace App\Http\Controllers;

use App\Models\Ports;
use App\Models\Schedules;
use App\Support\PortTowns;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminPortController extends Controller
{
    // Add Port
    public function addPort(Request $request)
    {
        $port = $this->save($request);

        return redirect()->route('admin.port', ['port' => $port->id])->with('success', "{$port->name} was added.");
    }

    // Edit Port
    public function editPort(Request $request)
    {
        $port = $this->save($request, (int) $request->validate(['id' => 'required|integer|exists:ports,id'])['id']);

        return redirect()->route('admin.port', ['port' => $port->id])->with('success', "{$port->name} was saved.");
    }

    // Delete Port
    public function deletePort(Ports $port)
    {
        // Schedules reference ports by name, so a deleted port would leave them pointing at nothing
        $sailings = Schedules::where('departure_port', $port->name)->orWhere('arrival_port', $port->name)->count();

        if ($sailings > 0) {
            return back()->with('error', "{$port->name} cannot be deleted: {$sailings} schedules, past or coming, use it.");
        }

        if (Ports::ready() && $port->routes()->exists()) {
            return back()->with('error', "{$port->name} still has routes. Edit it and remove them first, then delete it.");
        }

        if (Ports::ready() && $from = Ports::whereHas('routes', fn ($route) => $route->whereKey($port->id))->pluck('name')->join(', ', ' and ')) {
            return back()->with('error', "There is still a route to {$port->name} from {$from}. Remove it there first, then delete the port.");
        }

        $port->delete();

        if ($port->photo) {
            File::delete(public_path("ports/{$port->photo}"));
        }

        return redirect()->route('admin.port')->with('success', "{$port->name} was deleted.");
    }

    private function save(Request $request, ?int $id = null): Ports
    {
        $data = $this->validated($request, $id);
        $routes = Ports::ready() && $request->has('routes') ? $this->routes($data['routes'] ?? [], $id) : null;
        $fields = Arr::except($data, ['routes', 'photo']);

        // Before the migration there is no column to keep a photo in
        if ($file = Ports::ready() ? $request->file('photo') : null) {
            $fields['photo'] = Str::slug($data['name'], '_') . '_' . $file->hashName();
            $file->move(public_path('ports'), $fields['photo']);
        }

        $old = null;

        try {
            $port = DB::transaction(function () use ($id, $data, $fields, $routes, &$old) {
                $port = $id ? Ports::lockForUpdate()->findOrFail($id) : new Ports();
                $old = $port->photo;

                $fields['location'] = PortTowns::city($data['location']);

                // Schedules store the port's name as text: a rename has to reach every one of them, or none
                if ($id && $port->name !== $fields['name']) {
                    foreach (['departure_port', 'arrival_port'] as $column) {
                        Schedules::where($column, $port->name)->update([$column => $fields['name']]);
                    }
                }

                $port->fill($fields)->save();

                if ($routes !== null) {
                    $this->saveRoutes($port, $routes);
                }

                return $port;
            });
        } catch (\Throwable $e) {
            if ($file) {
                File::delete(public_path('ports/' . $fields['photo']));
            }

            throw $e;
        }

        if ($file && $old) {
            File::delete(public_path("ports/{$old}"));
        }

        return $port;
    }

    private function saveRoutes(Ports $port, array $routes): void
    {
        foreach ($port->routes()->get()->except(array_keys($routes)) as $dropped) {
            $sailings = Schedules::upcoming()->where('departure_port', $port->name)->where('arrival_port', $dropped->name)->count();

            if ($sailings > 0) {
                throw ValidationException::withMessages(['routes' => "{$sailings} " . Str::plural('sailing', $sailings) . " to {$dropped->name} " . ($sailings === 1 ? 'is' : 'are')
                    . ' still coming up. Switch that route off instead: it then takes no new sailings.']);
            }
        }

        $port->routes()->sync(array_map(fn ($route) => Arr::except($route, 'both'), $routes));

        foreach (Ports::findMany(array_keys(array_filter($routes, fn ($route) => $route['both']))) as $other) {
            $other->routes()->syncWithoutDetaching([$port->id => Arr::except($routes[$other->id], 'both')]);
        }
    }

    /** The posted routes, keyed by the port they go to, as pivot values plus "both" (also save the way back). */
    private function routes(array $posted, ?int $id): array
    {
        $known = Ports::whereIn('id', array_keys($posted))->pluck('name', 'id');
        $routes = $errors = [];

        foreach ($posted as $to => $route) {
            $minutes = (int) $route['hours'] * 60 + (int) $route['minutes'];

            if ($to === $id) {
                $errors["routes.$to"] = 'A route cannot go to the port it starts from.';
            } elseif (! isset($known[$to])) {
                $errors["routes.$to"] = 'One of the destinations no longer exists. Reload the page.';
            } elseif ($minutes === 0) {
                $errors["routes.$to"] = "Say how long the crossing to {$known[$to]} takes.";
            }

            $routes[$to] = [
                'crossing_minutes' => $minutes,
                'is_active' => filter_var($route['open'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'both' => filter_var($route['both'] ?? false, FILTER_VALIDATE_BOOLEAN),
            ];
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return $routes;
    }

    private function validated(Request $request, ?int $id): array
    {
        $rules = [
            // Unique across all cities, not only its own: the name is the only thing a schedule knows a port by
            'name' => ['required', 'string', 'max:255', Rule::unique('ports')->ignore($id)],
            // Any town: one that has no row in cities yet gets it, see PortTowns::city()
            'location' => ['required', 'string', 'max:255', "regex:~^\pL[\pL\pM\pN .,'’()/-]+$~u"],
        ];

        if (Ports::ready()) {
            $rules += [
                'photo' => 'nullable|image|mimes:jpeg,png,jpg|max:5120',
                'address' => 'nullable|string|max:255',
                'phone' => ['nullable', 'string', 'max:40', 'regex:~^[0-9+()./ -]+$~'],
                'opening_hours' => 'nullable|string|max:120',
                'checkin_minutes' => 'nullable|integer|min:0|max:600',
                'notes' => 'nullable|string|max:1000',
                'map_url' => 'nullable|url:http,https|max:500',
                'is_active' => 'sometimes|boolean',
                'routes' => 'nullable|array|max:200',
                'routes.*.hours' => 'required|integer|min:0|max:99',
                'routes.*.minutes' => 'required|integer|min:0|max:59',
                'routes.*.open' => 'nullable|boolean',
                'routes.*.both' => 'nullable|boolean',
            ];
        }

        if (Ports::hasPositions()) {
            // The Philippines and the water around it, which is what the map shows
            $rules += [
                'latitude' => 'nullable|required_with:longitude|numeric|between:4,21.5',
                'longitude' => 'nullable|required_with:latitude|numeric|between:116,127.5',
            ];
        }

        return $request->validate($rules, [
            'name.required' => 'Give the port a name.',
            'name.unique' => 'There is already a port with this name. Schedules find a port by its name, so each one must be different.',
            'location.required' => 'Choose the city or town the port is in, or type a new one.',
            'location.regex' => 'The name of a city or town has only letters, numbers and simple punctuation.',
            'phone.regex' => 'Use digits, spaces and + ( ) - / only.',
            'map_url.url' => 'Paste the full link, starting with https://',
            'latitude.required_with' => 'A place on the map needs both numbers.',
            'longitude.required_with' => 'A place on the map needs both numbers.',
            'latitude.between' => 'The Philippines lies between latitude :min and :max.',
            'longitude.between' => 'The Philippines lies between longitude :min and :max.',
        ], [
            'routes.*.hours' => 'hours',
            'routes.*.minutes' => 'minutes',
            'checkin_minutes' => 'check-in time',
        ]);
    }
}
