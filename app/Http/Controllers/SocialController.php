<?php

namespace App\Http\Controllers;

use App\Models\Social;
use Illuminate\Http\Request;

class SocialController extends Controller
{
    public function update(Request $request)
    {
        // Only the socials that already exist can be updated, not arbitrary request keys
        $names = Social::pluck('name')->all();

        // http(s) only: these urls are rendered as href on the public footer
        $data = $request->validate(array_fill_keys($names, 'required|url:http,https|max:255'));

        // socials.url is unique, a duplicate would be a SQL error
        if (count(array_unique($data)) !== count($data)) {
            return redirect()->back()->withInput()->with('error', 'Each social media link must be different.');
        }

        foreach ($data as $name => $url) {
            Social::where('name', $name)->update(['url' => $url]);
        }

        return redirect()->back()->with('success', 'Social media information updated successfully.');
    }
}
