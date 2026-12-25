<?php

namespace App\Http\Controllers;

use App\Models\Accommodation;
use App\Models\CargoRate;
use App\Models\Fares;
use App\Models\Ferries;
use App\Services\CargoSpace;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * A ferry, the drawing of its decks and its fares are one form, saved in one transaction. A fare is one
 * accommodation class; its seats are counted on the drawing. Seats belong to a sailing from the day it is scheduled, so nothing here touches
 * the sailings that already exist.
 */
class AdminFerryController extends Controller
{
    public function addFerryForm()
    {
        return view('admin.ferries.crud.add-ferry', $this->form());
    }

    public function editFerryForm(Ferries $ferry)
    {
        return view('admin.ferries.crud.edit-ferry', ['ferry' => $ferry] + $this->form($ferry));
    }

    public function createFerry(Request $request)
    {
        return $this->save($request, new Ferries());
    }

    public function updateFerry(Request $request, Ferries $ferry)
    {
        return $this->save($request, $ferry);
    }

    // The old single-fare dialogs posted to these two; fares are saved with the ferry form now
    public function addFare(Request $request)
    {
        return redirect()->route('admin.ferry.edit', $request->integer('ferry_id'));
    }

    public function fareEdit(Request $request)
    {
        return $this->addFare($request);
    }

    // Delete one class: its fare and its seats on the drawing
    public function fareDelete($id)
    {
        $photos = [];

        $error = DB::transaction(function () use ($id, &$photos) {
            $fare = Fares::with('ferries')->findOrFail($id);
            $ferry = Ferries::lockForUpdate()->find($fare->ferry_id);

            if ($problem = $fare->deleteProblem()) {
                return $problem;
            }

            if ($ferry->fares()->count() === 1) {
                return 'A ferry needs at least one class. Add another one first.';
            }

            $photos = $this->photosOf($fare);
            $this->store($ferry, $ferry->drawingWithout($fare->type));
            $fare->delete();
            $ferry->update(['capacity' => $ferry->fares()->sum('seats')]);
        });

        File::delete($photos);

        return $error ? back()->with('error', $error) : back()->with('success', 'Class removed.');
    }

    public function deleteFerry(Ferries $ferry)
    {
        $upcoming = $ferry->schedules()->upcoming()->count();

        if ($upcoming) {
            return back()->with('error', "{$ferry->name} has {$upcoming} upcoming " . Str::plural('sailing', $upcoming) . '. Move or delete them first, then delete the ferry.');
        }

        // Past sailings carry the bookings and payments made for them
        if ($ferry->schedules()->exists()) {
            return back()->with('error', "{$ferry->name} cannot be deleted: its past sailings are part of the booking records.");
        }

        $photos = [];

        DB::transaction(function () use ($ferry, &$photos) {
            $photos = array_map(fn ($file) => public_path("ferries/{$file}"), array_filter([$ferry->image, $ferry->upper, $ferry->middle, $ferry->lower]));

            foreach ($ferry->fares as $fare) {
                array_push($photos, ...$this->photosOf($fare));
            }

            $ferry->fares()->delete();
            $ferry->delete();
        });

        File::delete($photos);

        return back()->with('success', 'Ferry deleted successfully.');
    }

    // Until the database update has run only the seat counts are kept
    private function store(Ferries $ferry, ?array $drawing): void
    {
        if (Ferries::canDraw()) {
            $ferry->decks = $drawing;
        }
    }

    private function photosOf(Fares $fare): array
    {
        return array_map(fn ($file) => public_path("ferries/{$file}"), array_values(array_filter([$fare->fare_image1, $fare->fare_image2, $fare->fare_image3])));
    }

    /**
     * What the form needs: one entry per class the ferry has or could have, and the drawing with every class
     * lettered by its key in that list. After a failed save both show what was posted.
     */
    private function form(?Ferries $ferry = null): array
    {
        $fares = $ferry ? $ferry->fares()->orderBy('id')->get()->keyBy('type') : collect();
        $posted = session()->hasOldInput() ? collect(old('fares'))->keyBy('type') : null;
        $first = ! $posted && $fares->isEmpty();

        // shortcut: a drawing letters its classes a to z, so 26 classes per ferry
        $classes = $fares->keys()->concat(Accommodation::orderBy('id')->pluck('acc_type'))->unique()->take(26)->values()
            ->map(function ($type, $key) use ($fares, $posted, $first) {
                $fare = $fares->get($type);
                $old = $posted?->get($type);

                return [
                    'key' => $key,
                    'id' => $fare?->id,
                    'type' => $type,
                    // A ferry without fares starts with one class to draw
                    'on' => $old !== null || ($fare ? ! in_array($fare->id, (array) old('remove')) : $first && $key === 0),
                    'price' => $old['price'] ?? $fare?->price,
                    'seats' => $fare?->seats,
                    'photos' => [$fare?->fare_image1, $fare?->fare_image2, $fare?->fare_image3],
                    'locked' => $fare?->deleteProblem(),
                ];
            });

        $on = $classes->where('on', true)->pluck('key', 'type');
        $drawn = is_string(old('drawing')) ? Ferries::readDrawing(json_decode(old('drawing'), true), $on->keys()->all()) : null;
        $drawing = is_array($drawn) ? $drawn : ($fares->isEmpty() ? null : $ferry->drawing());
        $drawing ??= ['classes' => $on->keys()->take(1)->all(), 'decks' => [['name' => 'Main deck', 'rows' => Ferries::plainRows(24), 'rooms' => []]]];

        // From its place in the drawing to its key in the form; a class taken off leaves floor behind
        $letters = ['a' => '_'];

        foreach ($drawing['classes'] as $i => $type) {
            $letters[chr(97 + $i)] = $on->has($type) ? chr(97 + $on[$type]) : '_';
        }

        $drawing['decks'] = array_map(fn ($deck) => [
            'name' => $deck['name'],
            'rows' => array_map(fn ($row) => strtr($row, $letters), $deck['rows']),
            'rooms' => array_values(array_filter($deck['rooms'], fn ($room) => $on->has($room['class']))),
        ], $drawing['decks']);

        // The vehicle deck: what was posted, else the ferry's own; [] = none, null = no cargo tables yet
        $posted = is_string(old('vehicle_deck')) ? json_decode(old('vehicle_deck'), true) : null;
        $ours = $ferry?->vehicle_capacity ? CargoSpace::drawing($ferry) : [];
        $valid = is_array($posted) && ! array_filter($posted, fn ($row) => ! is_string($row) || ! preg_match('/\A[VMTX]{1,8}\z/', $row) || strlen($row) !== strlen($posted[0]));

        return [
            'classes' => $classes->all(),
            'drawing' => $drawing,
            'vehicles' => CargoRate::ready() ? ($valid ? $posted : $ours) : null,
            'touched' => $fares->isEmpty() || old('drawing') !== null,
        ];
    }

    private function save(Request $request, Ferries $ferry)
    {
        $photo = ['nullable', 'image', 'mimes:jpeg,png,jpg', 'max:5120'];
        $own = Rule::exists('fares', 'id')->where('ferry_id', $ferry->id ?? 0);

        $data = $request->validate(CargoSpace::rules() + [
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:5000',
            'image' => $photo,
            'fares' => 'nullable|array|max:26',
            'fares.*.id' => ['nullable', 'integer', 'distinct', $own],
            'fares.*.type' => 'required|string|max:255|distinct:ignore_case',
            'fares.*.price' => 'required|numeric|min:0|max:99999999.99',
            'fares.*.photo1' => $photo,
            'fares.*.photo2' => $photo,
            'fares.*.photo3' => $photo,
            // Posted only when something was drawn; without it the ferry keeps the seats it has
            'drawing' => 'nullable|string|max:60000',
            'remove' => 'nullable|array',
            'remove.*' => ['integer', $own],
        ], [
            'fares.*.type.distinct' => 'A ferry has one fare per class.',
            'fares.*.id.exists' => 'This fare was removed in the meantime. Reload the page.',
            'remove.*.exists' => 'That fare was already removed. Reload the page.',
        ], [
            'image' => 'vessel photo',
            'fares.*.type' => 'class',
            'fares.*.price' => 'price',
            'fares.*.photo1' => 'photo',
            'fares.*.photo2' => 'photo',
            'fares.*.photo3' => 'photo',
        ]);

        $added = [];
        $replaced = [];

        // Moves a validated upload into place; the old file goes once everything is saved
        $store = function (?UploadedFile $file, ?string $old, string $name) use (&$added, &$replaced) {
            if (! $file) {
                return $old;
            }

            $new = Str::slug($name, '_') . '_' . $file->hashName();
            $file->move(public_path('ferries'), $new);
            $added[] = public_path("ferries/{$new}");

            if ($old) {
                $replaced[] = public_path("ferries/{$old}");
            }

            return $new;
        };

        try {
            DB::transaction(function () use ($data, $ferry, $store, &$replaced) {
                if ($ferry->exists) {
                    Ferries::whereKey($ferry->id)->lockForUpdate()->first();
                }

                $ferry->fill(['name' => $data['name'], 'description' => $data['description'] ?? null]);
                CargoSpace::fill($ferry, $data);
                $ferry->capacity ??= 0;
                $ferry->image = $store($data['image'] ?? null, $ferry->image, $data['name']);

                $ferry->save();

                foreach (Fares::where('ferry_id', $ferry->id)->whereKey($data['remove'] ?? [])->get() as $fare) {
                    if ($problem = $fare->deleteProblem()) {
                        throw ValidationException::withMessages(['fares' => $problem]);
                    }

                    array_push($replaced, ...$this->photosOf($fare));
                    $this->store($ferry, $ferry->drawingWithout($fare->type));
                    $fare->delete();
                }

                $fares = $ferry->fares()->get()->keyBy('id');
                $classes = Accommodation::pluck('acc_type');

                foreach ($data['fares'] ?? [] as $key => $row) {
                    $fare = isset($row['id']) ? $fares->get($row['id']) : new Fares(['ferry_id' => $ferry->id, 'seats' => 0]);

                    if (! $fare) {
                        throw ValidationException::withMessages(["fares.{$key}.type" => 'This fare was removed in the meantime. Reload the page.']);
                    }

                    // The class of a saved fare never changes: tickets and seats are sold under that name
                    if (! $fare->exists) {
                        if (! $classes->contains($row['type'])) {
                            throw ValidationException::withMessages(["fares.{$key}.type" => "{$row['type']} is not one of the accommodation classes in Settings."]);
                        }

                        if ($fares->contains(fn ($other) => Str::lower($other->type) === Str::lower($row['type']))) {
                            throw ValidationException::withMessages(["fares.{$key}.type" => "This ferry already has a {$row['type']} fare."]);
                        }

                        $fare->type = $row['type'];
                    }

                    $fare->price = $row['price'];

                    foreach ([1, 2, 3] as $n) {
                        $fare->{"fare_image{$n}"} = $store($row["photo{$n}"] ?? null, $fare->{"fare_image{$n}"}, "{$data['name']} {$fare->type}");
                    }

                    $fare->save();
                }

                $fares = $ferry->fares()->get();

                if ($fares->isEmpty()) {
                    throw ValidationException::withMessages(['fares' => 'A ferry needs at least one class. Add one and draw its seats.']);
                }

                if (isset($data['drawing'])) {
                    $drawing = Ferries::readDrawing(json_decode($data['drawing'], true), $fares->pluck('type')->all());

                    if (is_string($drawing)) {
                        throw ValidationException::withMessages(['drawing' => $drawing]);
                    }

                    $seats = Ferries::seatsDrawn($drawing);
                    $fares->each(fn ($fare) => $fare->update(['seats' => $seats[$fare->type]]));
                    $this->store($ferry, $drawing);
                } elseif ($empty = $fares->firstWhere('seats', 0)) {
                    throw ValidationException::withMessages(['drawing' => "Draw the {$empty->type} seats first."]);
                }

                $ferry->update(['capacity' => $fares->sum('seats')]);
            });
        } catch (\Throwable $e) {
            File::delete($added);

            throw $e;
        }

        File::delete($replaced);

        return redirect()->route('admin.ferry')->with('success', "{$ferry->name} is saved with {$ferry->capacity} seats."
            . (isset($data['drawing']) && ! Ferries::canDraw() ? ' The seat counts are in use. The drawing itself can be stored once the database update has been run.' : ''));
    }
}
