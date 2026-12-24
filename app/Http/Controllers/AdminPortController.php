<?php

namespace App\Http\Controllers;

use App\Models\Ports;
use App\Models\Schedules;
use Illuminate\Http\Request;

class AdminPortController extends Controller
{
    // Add Port
    public function addPort(Request $request)
    {
        // Validate the incoming request data
        $validatedData = $request->validate([
            'name' => 'required|string|max:255',
            'location' => 'required|string|max:255|exists:cities,city',
        ]);

        if ($validatedData) {
            // Create a new Fare record
            $port = new Ports();
            $port->name = $request->name;
            $port->location = $request->location;
    
            // Save the port to the database
            $port->save();
    
            return redirect()->back()->with('success', 'Port added successfully');
        } else {
            return redirect()->back()->withErrors($validatedData)->withInput();
        }

    }

    // Delete Port
    public function deletePort(Ports $port)
    {
        // Schedules reference ports by name, so a deleted port would leave them pointing at nothing
        if (Schedules::where('departure_port', $port->name)->orWhere('arrival_port', $port->name)->exists()) {
            return back()->with('error', 'Cannot delete the port as it still has associated schedules');
        }

        // Delete the port
        $port->delete();
    
        // Redirect to a success page or return a success message
        return back()->with('success', 'Port deleted successfully.');
    }

    // Edit Port
    public function editPort(Request $request)
    {
        // Validate the form data
        $validatedData = $request->validate([
            'id' => 'required|numeric',
            'name' => 'required|string|max:255',
            'location' => 'required|string|max:255|exists:cities,city',
        ]);

        if ($validatedData) {
            // Retrieve the fare based on the ferry_id
            $port = Ports::where('id', $request->id)->first();

            if ($port) {
                // Schedules reference ports by name, keep them in sync on rename
                if ($port->name !== $request->name) {
                    Schedules::where('departure_port', $port->name)->update(['departure_port' => $request->name]);
                    Schedules::where('arrival_port', $port->name)->update(['arrival_port' => $request->name]);
                }

                // Update the port record
                $port->name = $request->name;
                $port->location = $request->location;

                // Save the changes
                $port->save();

                return redirect()->back()->with('success', 'Port updated successfully');
            } else {
                return redirect()->back()->with('error', 'Port not found');
            }
        } else {
            return redirect()->back()->withErrors($validatedData)->withInput();
        }
    }
}
