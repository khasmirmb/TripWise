<?php

namespace App\Http\Controllers;

use App\Models\Accommodation;
use App\Models\CargoRate;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Admin > Settings: seat classes, and vehicle and cargo rates. Each has its own error bag, named after its dialog. */
class FaresController extends Controller
{
    public function addAccommodation(Request $request)
    {
        $data = $request->validateWithBag('accommodation', ['name' => $this->className()]);

        Accommodation::create(['acc_type' => $data['name']]);

        return back()->with('success', "{$data['name']} added. You can now give a ferry a {$data['name']} fare.");
    }

    // Fares, seats and passengers carry the class by name, so a rename moves all of them or none
    public function editAccommodation(Request $request)
    {
        $data = $request->validateWithBag('accommodation', [
            'id' => 'required|integer|exists:accommodations,id',
            'name' => $this->className($request->integer('id')),
        ]);

        $error = DB::transaction(function () use ($data) {
            $class = Accommodation::lockForUpdate()->findOrFail($data['id']);
            $old = $class->acc_type;

            // A name off the list can still be on old fares or tickets; taking it would merge two classes
            if (mb_strtolower($old) !== mb_strtolower($data['name']) && Accommodation::isUsed($data['name'])) {
                return "Older fares or tickets already use the name {$data['name']}. Choose another one.";
            }

            foreach (Accommodation::USED_IN as $table => $column) {
                DB::table($table)->where($column, $old)->update([$column => $data['name']]);
            }

            $class->update(['acc_type' => $data['name']]);
        });

        return $error
            ? back()->withInput()->withErrors(['name' => $error], 'accommodation')
            : back()->with('success', "Class renamed to {$data['name']} on its fares, seats and tickets.");
    }

    public function deleteAcommodation(Accommodation $accommodation)
    {
        if (Accommodation::isUsed($accommodation->acc_type)) {
            return back()->with('error', "{$accommodation->acc_type} is still used by fares, seats or passengers, so it cannot be deleted.");
        }

        $accommodation->delete();

        return back()->with('success', "{$accommodation->acc_type} deleted.");
    }

    /** Bookings keep their own copy of the name, price and size, so an old one does not change. */
    public function deleteCargoRate(CargoRate $rate)
    {
        $rate->delete();

        return back()->with('success', "{$rate->name} deleted. Bookings that carry it keep it.");
    }

    /** The usual vehicles and cargo with example prices, for a list that is still empty. */
    public function starterCargoRates()
    {
        abort_unless(CargoRate::ready(), 404);

        if (CargoRate::exists()) {
            return back()->with('error', 'There are rates already. Use Add a rate for a new one.');
        }

        app(\Database\Seeders\CargoRates::class)->run();

        return back()->with('success', 'Usual list added with example prices. Press Edit on each one to set your own.');
    }

    public function addCargoRate(Request $request)
    {
        abort_unless(CargoRate::ready(), 404);

        $rate = CargoRate::create($request->validateWithBag('cargoRate', [
            'category' => ['required', Rule::in(array_keys(CargoRate::CATEGORIES))],
        ] + $this->rateRules()));

        return back()->with('success', "{$rate->name} added. Customers can book it now.");
    }

    public function editCargoRate(Request $request)
    {
        abort_unless(CargoRate::ready(), 404);

        // The on/off switch on the list sends no name or price, so it cannot put back an old one
        $data = $request->validateWithBag('cargoRate', [
            'id' => 'required|integer|exists:cargo_rates,id',
            'category' => ['sometimes', Rule::in(array_keys(CargoRate::CATEGORIES))],
        ] +($request->hasAny('name', 'price') ? $this->rateRules($request->integer('id')) : []));

        $rate = CargoRate::findOrFail($data['id']);
        $rate->update(['is_active' => $request->boolean('is_active')] + $data);

        return back()->with('success', "{$rate->name} saved. " . ($rate->is_active ? 'Customers can book it.' : 'It is no longer offered.'));
    }

    private function rateRules(?int $except = null): array
    {
        return [
            'name' => ['bail', 'required', 'string', 'max:80', $this->unused('cargo_rates', 'name', $except)],
            'price' => 'required|numeric|decimal:0,2|gt:0|max:99999999.99',
        ] + (CargoRate::hasLimits() ? [
            'deck_spaces' => 'exclude_if:category,cargo|sometimes|numeric|decimal:0,2|min:0.25|max:20',
            'weight_kg' => 'sometimes|integer|min:0|max:100000',
            'wheels' => 'exclude_if:category,cargo|sometimes|integer|min:1|max:30',
            'needs_plate' => 'exclude_if:category,cargo|sometimes|boolean',
            'note' => 'nullable|string|max:120',
            'max_quantity' => 'nullable|integer|min:1|max:' . CargoRate::MAX_PER_BOOKING,
        ] : []);
    }

    // Seat numbers start with the first letter and photo file names contain the class: plain names only
    private function className(?int $except = null): array
    {
        return ['bail', 'required', 'string', 'max:40', 'regex:/^[A-Za-z][\pL\pN \-]*$/u', $this->unused('accommodations', 'acc_type', $except)];
    }

    // Rule::unique is case-sensitive on some databases; "economy" next to "Economy" is a mistake on all of them
    private function unused(string $table, string $column, ?int $except): Closure
    {
        return function ($attribute, $value, $fail) use ($table, $column, $except) {
            $taken = DB::table($table)
                ->whereRaw("lower($column) = ?", [mb_strtolower($value)])
                ->when($except, fn ($query) => $query->where('id', '!=', $except))
                ->exists();

            if ($taken) {
                $fail("There is already one called $value.");
            }
        };
    }
}
