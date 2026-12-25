<?php

namespace App\Http\Controllers;

use App\Models\Social;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SocialController extends Controller
{
    /** Saves every network at once. One left empty is taken off the public site. */
    public function update(Request $request)
    {
        // Only the networks we have an icon for, never arbitrary request keys;
        // http(s) only: these urls are rendered as href on the public footer
        $data = array_filter($request->validateWithBag('socials', array_fill_keys(Social::NETWORKS, 'present|nullable|string|url:http,https|max:255')));

        // socials.url is unique, a duplicate would be a SQL error
        if (count(array_unique(array_map('mb_strtolower', $data))) !== count($data)) {
            return back()->withInput()->with('error', 'Each social link must be different.');
        }

        // Cleared first, so two networks can swap addresses without tripping over the unique url
        DB::transaction(function () use ($data) {
            Social::whereIn('name', Social::NETWORKS)->delete();

            foreach ($data as $name => $url) {
                Social::create(['name' => $name, 'url' => $url]);
            }
        });

        return back()->with('success', 'Social links saved.');
    }
}
