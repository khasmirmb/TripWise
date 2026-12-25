<?php

namespace App\Http\Controllers;

use App\Models\DiscountCheck;
use App\Models\Passenger;
use App\Services\DiscountDesk;
use App\Services\IdScan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** The picture of an ID that proves a discounted fare: uploaded on the passenger form, looked at by staff. */
class IdCheckController extends Controller
{
    /** A new picture, or the one sent before read again for another name or fare. */
    public function check(Request $request, IdScan $scan, int $passenger)
    {
        $data = $this->claim($request, $passenger);
        $request->validate([
            // Judged by its content. The size in pixels is limited because a small file can hold a huge picture
            'photo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:8192', 'dimensions:min_width=200,min_height=100,max_width=9000,max_height=9000'],
        ], ['photo.*' => 'Use a clear JPG, PNG or WEBP photo of at most 8 MB.']);

        $check = DiscountCheck::mine()[$passenger] ?? null;
        $disk = Storage::disk('local');

        if ($photo = $request->file('photo')) {
            $path = $photo->store(DiscountCheck::FOLDER, 'local'); // a random name; the ending follows the content
            abort_unless($path, 500);

            if ($check && ! $check->passenger_id && $check->dropPicture()) {
                $check->delete();
            }

            $check = new DiscountCheck(['visitor' => DiscountCheck::visitor(), 'place' => $passenger, 'path' => $path]);
        } else {
            // A claim that belongs to a booking is not the form's to change any more
            abort_unless($check?->path && ! $check->passenger_id && $disk->exists($check->path), 422, 'Choose a photo of the ID first.');
        }

        // Saved before the scan, so a picture is never left without a row that knows when to delete it
        $check->fill($data + ['state' => DiscountCheck::UNREAD, 'kind_seen' => false])->save();
        $read = $scan->check($disk->path($check->path), $data['first_name'], $data['last_name'], $data['type']);
        $check->update(['state' => $read['found'] ? DiscountCheck::MATCHED : DiscountCheck::UNREAD, 'kind_seen' => $read['kind']]);

        return response()->json(['state' => $check->state]);
    }

    /** "Ask our staff to check it." */
    public function staff(Request $request, int $passenger)
    {
        $data = $this->claim($request, $passenger);
        $check = DiscountCheck::mine()[$passenger] ?? null;
        abort_unless($check?->path, 422, 'Choose a photo of the ID first.');

        if ($check->state === DiscountCheck::UNREAD) {
            $check->update($data + ['state' => DiscountCheck::WAITING]);
        }

        return response()->json(['state' => $check->state]);
    }

    /** Which passenger claims what; only while a booking is being made. */
    private function claim(Request $request, int $passenger): array
    {
        abort_unless(DiscountCheck::ready() && $passenger >= 1 && $passenger <= (int) session('passenger'), 404);

        $data = $request->validate([
            'firstname' => 'required|string|max:255',
            'lastname' => 'required|string|max:255',
            'fare_type' => ['required', 'string', Rule::in(array_keys(array_filter(Passenger::discounts())))],
        ], ['firstname.required' => 'Fill in the name first.', 'lastname.required' => 'Fill in the name first.']);

        return ['first_name' => $data['firstname'], 'last_name' => $data['lastname'], 'type' => $data['fare_type']];
    }

    /** The picture, for staff only (route: can:bookings). Nothing on the way may keep a copy. */
    public function photo(int $check)
    {
        abort_unless(DiscountCheck::ready(), 404);

        $path = DiscountCheck::findOrFail($check)->path;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, 'id', [
            'Cache-Control' => 'no-store, private, max-age=0',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'",
            'X-Robots-Tag' => 'noindex',
        ]);
    }

    /** From an opened booking: give a passenger a discount, or take it away. */
    public function decide(Request $request, int $passenger)
    {
        abort_unless(DiscountCheck::ready(), 404);

        $data = $request->validate([
            'fare' => ['required', 'string', Rule::in(array_keys(Passenger::FARE_TYPES))],
            'reason' => 'required|string|max:200',
        ], ['reason.required' => 'Write a short reason. It is kept with your name.']);

        $person = Passenger::findOrFail($passenger);

        try {
            $said = ['success', $data['fare'] === 'Regular' ? DiscountDesk::remove($person, $data['reason']) : DiscountDesk::apply($person, $data['fare'], $data['reason'])];
        } catch (\DomainException $e) {
            $said = ['error', $e->getMessage()];
        }

        return redirect()->route('admin.booking', ['booking' => $person->booking_id])->with(...$said);
    }
}
