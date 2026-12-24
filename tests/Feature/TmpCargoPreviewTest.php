<?php

namespace Tests\Feature;

use App\Models\BookingCargo;
use App\Models\CargoRate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** TEMPORARY: dumps the cargo partials to public/_cargo_preview.html for a visual check. */
class TmpCargoPreviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_dump_preview(): void
    {
        $this->seed(\Database\Seeders\CargoRates::class);
        $car = CargoRate::where('name', 'Car / sedan')->first();
        $box = CargoRate::where('name', 'like', 'Box%')->first();

        $empty = (string) $this->withViewErrors([])->view('booking.partials.cargo-fields');

        session()->flashInput(['cargo' => [$car->id => ['quantity' => 1, 'details' => ''], $box->id => ['quantity' => 2, 'details' => 'Rice cooker and clothes']]]);
        request()->setLaravelSession(session()->driver());
        $filled = (string) $this->withViewErrors(["cargo.{$car->id}.details" => 'Enter the plate number for: Car / sedan.'])->view('booking.partials.cargo-fields');

        $lines = CargoRate::priced([$car->id => ['quantity' => 1, 'details' => 'ABC 1234'], $box->id => ['quantity' => 2, 'details' => null]]);
        $list = (string) $this->view('booking.partials.cargo-list', ['lines' => $lines, 'removable' => true]);

        $css = json_decode(file_get_contents(public_path('build/manifest.json')), true)['resources/css/app.css']['file'];

        file_put_contents(public_path('_cargo_preview.html'), <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<script>document.documentElement.dataset.theme = new URLSearchParams(location.search).get('theme') ?? 'light';</script>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,600..800&family=Inter:wght@400;500;600;700&display=swap">
<script>
// other agents rebuild the assets, which renames the CSS file: read its current name
const x = new XMLHttpRequest(); x.open('GET', '/build/manifest.json?' + Date.now(), false); x.send();
document.write('<link rel="stylesheet" href="/build/' + JSON.parse(x.responseText)['resources/css/app.css'].file + '">');
</script>
</head>
<body class="min-h-screen bg-base-200 text-base-content">
<div class="mx-auto max-w-6xl space-y-8 px-4 py-8">
<form class="space-y-5 rounded-3xl border border-base-300 bg-base-100 p-6 sm:p-8" id="a">{$empty}</form>
<form class="space-y-5 rounded-3xl border border-base-300 bg-base-100 p-6 sm:p-8" id="b">{$filled}</form>
<div class="max-w-3xl" id="c">{$list}</div>
</div>
<script src="/livewire/livewire.js" data-csrf="x" data-update-uri="/livewire/update" data-navigate-once="true"></script>
</body>
</html>
HTML);

        $this->assertFileExists(public_path('_cargo_preview.html'));
    }
}
