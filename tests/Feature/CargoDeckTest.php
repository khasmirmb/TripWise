<?php

namespace Tests\Feature;

use App\Livewire\CargoDeck;
use App\Models\Booking;
use App\Models\BookingCargo;
use App\Models\ContactPerson;
use App\Models\Ferries;
use App\Models\Payment;
use App\Models\Schedules;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

class CargoDeckTest extends TestCase
{
    use RefreshDatabase;

    private Ferries $ferry;
    private Schedules $sailing;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(Carbon::parse('2027-01-10 09:00', 'Asia/Manila'));

        $this->ferry = Ferries::factory()->create(['name' => 'MV Test', 'vehicle_capacity' => 5]);
        $this->sailing = $this->sailing('2027-01-11');
        $this->actingAs(User::factory()->create(['type' => 4]));
    }

    private function sailing(string $date): Schedules
    {
        return Schedules::factory()->create(['ferry_id' => $this->ferry->id, 'departure_date' => $date, 'arrival_date' => $date])->fresh();
    }

    private function line(array $cargo = [], string $status = 'Paid', ?Schedules $on = null, string $method = 'Otc'): BookingCargo
    {
        $payment = Payment::create([
            'payment_amount' => 1500, 'depart_total' => 0, 'return_total' => 0, 'discount_total' => 0,
            'service_total' => 0, 'payment_method' => $method, 'payment_status' => $status,
        ]);
        $contact = ContactPerson::create(['name' => 'Juan Cruz', 'phone' => '09123456789', 'email' => 'juan@example.com', 'address' => 'Zamboanga']);
        $booking = Booking::create([
            'schedule_id' => ($on ?? $this->sailing)->id, 'contact_person_id' => $contact->id, 'payment_id' => $payment->id,
            'trip_type' => 'One Way', 'status' => $status, 'reference_number' => Booking::newReference(),
        ]);

        return $booking->cargo()->create($cargo + ['name' => 'Car / sedan', 'category' => 'vehicle', 'unit_price' => 1500, 'quantity' => 1, 'details' => 'ABC 1234'])->fresh();
    }

    private function deck()
    {
        return Livewire::test(CargoDeck::class, ['sailing' => (string) $this->sailing->id]);
    }

    public function test_only_roles_with_the_cargo_ability_get_in(): void
    {
        $line = $this->line();

        foreach (User::ROLES as $type => $role) {
            $allowed = $role['key'] === 'admin' || in_array('cargo', $role['can'], true);
            $this->actingAs(User::factory()->create(['type' => $type]))
                ->get(route('admin.cargo'))->assertStatus($allowed ? 200 : 403);
        }

        // An open page stops working when the role is taken away
        $user = User::factory()->create(['type' => 4]);
        $page = Livewire::actingAs($user)->test(CargoDeck::class);
        $user->forceFill(['type' => 6])->save();
        $page->call('markLoaded', $line->id)->assertForbidden();
        $this->assertNull($line->fresh()->loaded_at);
    }

    public function test_it_opens_on_the_next_departure_with_vehicles(): void
    {
        $this->line(['name' => 'Box', 'category' => 'cargo']);
        $later = $this->sailing('2027-01-13');
        $this->line([], 'Paid', $later);

        Livewire::test(CargoDeck::class)->assertSet('sailing', (string) $later->id)
            ->call('showDay', '2027-01-11')->assertSet('sailing', (string) $this->sailing->id);
    }

    public function test_counts_places_and_loaded_against_expected(): void
    {
        $two = $this->line(['quantity' => 2, 'details' => 'AAA 111, BBB 222']);
        $this->line(['name' => 'Motorcycle', 'details' => 'MC 77'], 'Pending');
        $this->line(['details' => 'LAPSED 1'], 'Pending', null, 'Gcash')->booking->forceFill(['created_at' => now()->subHour()])->save();
        $this->line(['details' => 'GONE 1'], 'Canceled');
        $this->line(['name' => 'Sack', 'category' => 'cargo', 'quantity' => 4, 'details' => 'Rice']);

        $page = $this->deck()->call('markLoaded', $two->id)
            ->assertHasNoErrors()
            ->assertViewHas('free', 2)
            ->assertViewHas('tally', fn ($t) => $t['vehicle'] == ['label' => 'Vehicles', 'loaded' => 2, 'expected' => 2, 'unpaid' => 1]
                && $t['cargo'] == ['label' => 'Cargo', 'loaded' => 0, 'expected' => 4, 'unpaid' => 0])
            ->assertSee('AAA 111')->assertSee('BBB 222')->assertSee('MC 77')->assertSee('Juan Cruz')
            ->assertDontSee('LAPSED 1')->assertDontSee('GONE 1');

        // The drawing has one place per vehicle and one per free space
        $html = $page->html();
        $this->assertSame([2, 1, 2], array_map(fn ($k) => substr_count($html, "data-place=\"$k\""), ['loaded', 'unpaid', 'free']));
        $this->assertSame(3, BookingCargo::vehiclesOn($this->sailing->id));
    }

    public function test_loading_happens_once_and_can_be_undone(): void
    {
        $line = $this->line();

        $this->deck()->call('markLoaded', $line->id)->assertHasNoErrors();
        $first = $line->fresh()->loaded_at;
        $this->assertNotNull($first);

        $this->travel(5)->minutes();
        $page = $this->deck()->call('markLoaded', $line->id)->assertHasErrors('load')->assertSee('already marked as loaded');
        $this->assertEquals($first, $line->fresh()->loaded_at);

        $page->set('waiting', true)->assertSee('Everything paid for is on board');
        $page->call('undoLoaded', $line->id)->assertHasNoErrors()->assertSee('ABC 1234')->assertDontSee('Everything paid for is on board');
        $this->assertNull($line->fresh()->loaded_at);
        $page->call('undoLoaded', $line->id)->assertHasErrors('load');
    }

    public function test_unpaid_cancelled_departed_and_foreign_lines_are_refused(): void
    {
        $unpaid = $this->line([], 'Pending');
        $this->deck()->call('markLoaded', $unpaid->id)->assertHasErrors('load')->assertSee('is not paid yet');

        $foreign = $this->line([], 'Paid', $this->sailing('2027-01-12'));
        $this->deck()->call('markLoaded', $foreign->id)->assertHasErrors('load');

        $paid = $this->line();
        $loaded = $this->line(['loaded_at' => now()]);
        $this->travelTo(Carbon::parse('2027-01-11 07:30', 'Asia/Manila'));
        $this->deck()->assertSee('1 paid item not loaded yet, and the ferry leaves in 30 min');
        $this->sailing->update(['schedule_status' => 'Canceled']);
        $this->deck()->call('markLoaded', $paid->id)->assertHasErrors('load');

        $this->sailing->update(['schedule_status' => 'In Progress']);
        $this->travelTo(Carbon::parse('2027-01-11 08:01', 'Asia/Manila'));
        $this->deck()->call('markLoaded', $paid->id)->assertHasErrors('load')->assertSee('This sailing is closed');
        $this->deck()->call('undoLoaded', $loaded->id)->assertHasErrors('load');

        $this->assertNull($unpaid->fresh()->loaded_at);
        $this->assertNull($foreign->fresh()->loaded_at);
        $this->assertNull($paid->fresh()->loaded_at);
        $this->assertNotNull($loaded->fresh()->loaded_at);
    }

    public function test_search_by_plate_or_reference_also_finds_other_sailings(): void
    {
        $abc = $this->line();
        $xyz = $this->line(['details' => 'XYZ-999']);
        $other = $this->line(['details' => 'QQQ 555'], 'Paid', $this->sailing('2027-01-12'));
        $ids = fn (...$lines) => fn ($found) => $found->pluck('id')->values()->all() === array_map(fn ($l) => $l->id, $lines);

        $this->deck()
            ->set('search', 'xyz 999')->assertViewHas('found', $ids($xyz))
            ->set('search', $abc->booking->reference_number)->assertViewHas('found', $ids($abc))
            ->set('search', '%')->assertViewHas('found', $ids($abc, $xyz))
            ->set('search', 'qqq555')->assertViewHas('found', $ids())->assertViewHas('elsewhere', $ids($other))->assertSee('Not on this sailing')
            ->call('choose', (string) $other->booking->schedule_id)->assertViewHas('found', $ids($other))
            ->set('search', 'nothing')->assertViewHas('elsewhere', $ids())->assertSee('Clear search');
    }

    public function test_a_vessel_without_a_vehicle_deck_and_an_over_full_deck(): void
    {
        $this->ferry->update(['vehicle_capacity' => 0]);
        $this->deck()->assertSee('MV Test has no cargo deck')->assertDontSee('data-place', false);

        // Bookings made before the capacity was lowered stay visible
        $this->line(['quantity' => 3]);
        $this->ferry->update(['vehicle_capacity' => 1]);
        $this->deck()->assertViewHas('free', 0)->assertSee('2 more booked than this deck holds');
    }

    public function test_spaces_and_weight_are_shown_against_the_limits_and_passing_one_warns(): void
    {
        $this->ferry->forceFill(['deck_max_kg' => 9000, 'vehicle_max_kg' => 7000, 'hold_max_kg' => 400])->save();
        $car = $this->line(['weight_kg' => 1500]);
        $truck = $this->line(['name' => 'Light truck', 'details' => 'TRK 1', 'deck_spaces' => 2, 'weight_kg' => 8000]);
        $this->line(['name' => 'Motorcycle', 'quantity' => 2, 'details' => 'MC 1, MC 2', 'deck_spaces' => .5, 'weight_kg' => 150]);
        $this->line(['name' => 'Sack', 'category' => 'cargo', 'quantity' => 2, 'details' => 'Rice', 'weight_kg' => 50, 'declared_kg' => 90]);

        // 1 + 2 + 2 x 0.5 of 5 spaces; the two motorcycles share one place on the drawing
        $page = $this->deck()->assertViewHas('free', 1)->assertViewHas('cells', fn ($cells) => $cells->sum('span') === 4)
            ->assertSee('0 kg on board, 9,800 of 9,000 kg booked')->assertSee('800 kg over')
            ->assertSee('0 kg on board, 90 of 400 kg booked')
            ->assertSee('Heavier than the 7,000 kg this ferry takes per vehicle');

        $page->call('markLoaded', $truck->id)->assertDontSee('over the limit of')
            ->assertSee('Loading this goes 500 kg over the limit')
            ->call('markLoaded', $car->id)
            ->assertSee('The vehicles on board weigh 9,500 kg, 500 kg over the limit of 9,000 kg.');
    }

    public function test_a_full_boat_takes_no_more_queries_than_a_nearly_empty_one(): void
    {
        $queries = function () {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->deck()->assertOk();

            return count(DB::getQueryLog());
        };

        $this->line();
        $this->line([], 'Pending');
        $few = $queries();

        foreach (range(1, 20) as $i) {
            $this->line(['details' => "P $i"], $i % 2 ? 'Paid' : 'Pending');
        }

        $this->assertSame($few, $queries());
    }

    public function test_it_works_with_no_sailings_at_all(): void
    {
        Schedules::query()->delete();
        $this->get(route('admin.cargo', ['sailing' => 'x']))->assertOk()->assertSee('No sailings in the next two weeks');
    }

    /** Own process: CargoRate::ready() remembers a "yes" for the rest of a process. */
    #[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
    public function test_it_explains_itself_before_the_database_update(): void
    {
        Schema::drop('booking_cargo');
        Schema::drop('cargo_rates');

        $this->get(route('admin.cargo'))->assertOk()->assertSee('The cargo deck opens after the database update')
            ->assertSee('Ask your administrator')->assertDontSee('php artisan migrate');
        Livewire::test(CargoDeck::class)->call('markLoaded', 1)->assertNotFound();
    }
}
