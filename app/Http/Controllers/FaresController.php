<?php

namespace App\Http\Controllers;

use App\Models\Accommodation;
use App\Models\Booking;
use App\Models\CargoRate;
use App\Models\Fares;
use App\Models\Schedules;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class FaresController extends Controller
{

    public function addAccommodation(Request $request)
    {
        // Validate the incoming request data
        $validatedData = $request->validate([
            'name' => 'required|string|max:255',
        ]);

        if ($validatedData) {
            // Create a new Fare record
            $accommodation = new Accommodation();
            $accommodation->acc_type = $request->name;
    
            // Save the accommodation to the database
            $accommodation->save();
    
            return redirect()->back()->with('success', 'Accommodation added successfully');
        } else {
            return redirect()->back()->withErrors($validatedData)->withInput();
        }
    }

    // Vehicle and cargo rates (Admin > Settings). A rate is switched off, never deleted.
    // Their own error bag keeps a failed rate from being reported as an accommodation error.
    public function addCargoRate(Request $request)
    {
        CargoRate::create($request->validateWithBag('cargoRate', [
            'name' => 'required|string|max:255',
            'category' => ['required', Rule::in(array_keys(CargoRate::CATEGORIES))],
            'price' => 'required|numeric|min:0|max:99999999.99',
        ]));

        return back()->with('success', 'Rate added successfully');
    }

    public function editCargoRate(Request $request)
    {
        $data = $request->validateWithBag('cargoRate', [
            'id' => 'required|exists:cargo_rates,id',
            'name' => 'required|string|max:255',
            'price' => 'required|numeric|min:0|max:99999999.99',
        ]);

        CargoRate::whereKey($data['id'])->update([
            'name' => $data['name'],
            'price' => $data['price'],
            'is_active' => $request->boolean('is_active'),
        ]);

        return back()->with('success', 'Rate updated successfully');
    }

    // Delete Accommodation
    public function deleteAcommodation(Accommodation $accommodation)
    {
        // Delete the port
        $accommodation->delete();
    
        // Redirect to a success page or return a success message
        return back()->with('success', 'Accommodation deleted successfully.');
    }

    // Edit Accommodation
    public function editAccommodation(Request $request)
    {
        // Validate the form data
        $validatedData = $request->validate([
            'id' => 'required|numeric',
            'name' => 'required|string|max:255',
        ]);

        if ($validatedData) {
            
            $accommodation = Accommodation::where('id', $request->id)->first();

            if ($accommodation) {
                // Update the accommodation record
                $accommodation->acc_type = $request->name;

                // Save the changes
                $accommodation->save();

                return redirect()->back()->with('success', 'Accommodation updated successfully');
            } else {
                return redirect()->back()->with('error', 'Accommodation not found');
            }
        } else {
            return redirect()->back()->withErrors($validatedData)->withInput();
        }
    }
}
