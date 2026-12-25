<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Fee;
use App\Models\Message;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    public function scanTickets()
    {
        return view('admin.scan.scan');
    }

    // The scan form without JavaScript: the TicketScanner component picks the reference up and answers
    public function admincheckBooking(Request $request)
    {
        $request->validate(['reference' => 'required|string']);

        return redirect()->route('admin.scan')->with('reference', $request->input('reference'));
    }

    public function logoUpdate(Request $request)
    {
        $request->validate([
            'picture-upload' => 'bail|required|file|mimes:png|max:2048|dimensions:min_width=64,min_height=64,max_width=2048,max_height=2048',
        ], [
            'picture-upload.mimes' => 'The logo must be a PNG picture.',
            'picture-upload.max' => 'The logo must be 2 MB or smaller.',
            'picture-upload.dimensions' => 'The logo must be between 64 and 2048 pixels wide and high.',
        ]);

        $png = $this->cleanPng($request->file('picture-upload')->getContent());

        if ($png === null) {
            return back()->withErrors(['picture-upload' => 'This PNG is damaged or has something hidden in it. Export it again and retry.']);
        }

        // Written next to the old logo first, then swapped in, so a failed write never leaves the site without one
        $temporary = public_path('logo/' . Str::random(16) . '.tmp');

        if (@file_put_contents($temporary, $png) !== strlen($png) || ! @rename($temporary, public_path('logo/tripwise.png'))) {
            @unlink($temporary);

            return back()->with('error', 'The logo could not be saved, so the old one is still in place. Try again.');
        }

        return back()->with('success', 'Logo saved. Browsers may show the old tab icon for a while.');
    }

    /** The picture without its metadata, or null if the file is broken or carries anything after the picture ends. */
    private function cleanPng(string $bytes): ?string
    {
        $clean = "\x89PNG\r\n\x1a\n";

        if (! str_starts_with($bytes, $clean)) {
            return null;
        }

        for ($at = 8; $at + 12 <= strlen($bytes); $at += $size) {
            $size = unpack('N', $bytes, $at)[1] + 12; // length, type and checksum around the data
            $chunk = substr($bytes, $at, $size);
            $type = substr($chunk, 4, 4);

            if (strlen($chunk) !== $size || pack('N', crc32(substr($chunk, 4, -4))) !== substr($chunk, -4)) {
                return null;
            }

            if (in_array($type, ['IHDR', 'PLTE', 'tRNS', 'gAMA', 'cHRM', 'sRGB', 'pHYs', 'IDAT', 'IEND'], true)) {
                $clean .= $chunk;
            }

            if ($type === 'IEND') {
                return $at + $size === strlen($bytes) ? $clean : null;
            }
        }

        return null;
    }

    public function updateRebookingFee(Request $request)
    {
        $request->validate([
            'rebooking_fee' => 'required|numeric|decimal:0,2|min:0|max:999999.99', // column is decimal(8,2)
        ]);

        $fee = Fee::firstOrNew();
        $fee->rebooking_fee = $request->input('rebooking_fee');
        $fee->save();

        return back()->with('success', 'Rebooking fee saved.');
    }

}
