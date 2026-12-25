<?php

namespace Tests\Feature;

use App\Livewire\DiscountChecks;
use App\Livewire\PaymentsTable;
use App\Mail\DiscountDecided;
use App\Models\Booking;
use App\Models\DiscountCheck;
use App\Models\Fares;
use App\Models\Ferries;
use App\Models\Passenger;
use App\Models\Payment;
use App\Models\Ports;
use App\Models\Schedules;
use App\Models\User;
use App\Services\DiscountDesk;
use App\Services\IdScan;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/** The ID behind a senior, PWD or student fare: read by the system, or looked at by staff, and what that does to the money. */
class DiscountCheckTest extends TestCase
{
    use RefreshDatabase;

    private Schedules $out;
    private Schedules $back;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Mail::fake();
        Storage::fake('local');
        Carbon::setTestNow(Carbon::parse('2026-12-25 12:00', 'Asia/Manila'));

        Ports::create(['name' => 'Zamboanga Port', 'location' => 'Zamboanga City']);
        Ports::create(['name' => 'Isabela Port', 'location' => 'Isabela']);
        $ferry = Ferries::factory()->create();
        Fares::create(['ferry_id' => $ferry->id, 'type' => 'Economy', 'price' => 307.50, 'seats' => 40]);
        $sailing = fn ($from, $to, $date) => Schedules::factory()->create([
            'ferry_id' => $ferry->id, 'departure_port' => $from, 'arrival_port' => $to,
            'departure_date' => $date, 'arrival_date' => $date, 'departure_time' => '08:00:00', 'arrival_time' => '10:00:00',
        ]);
        $this->out = $sailing('Zamboanga Port', 'Isabela Port', '2026-12-27');
        $this->back = $sailing('Isabela Port', 'Zamboanga Port', '2026-12-28');
    }

    private function reads(string ...$lines): void
    {
        $this->app->instance(IdScan::class, new class($lines) extends IdScan
        {
            public function __construct(private array $lines)
            {
            }

            protected function words(string $path): array
            {
                return $this->lines;
            }
        });
    }

    /** A real PNG without the gd extension. */
    private function photo(string $name = 'id.png', int $width = 400, int $height = 250): UploadedFile
    {
        $chunk = fn ($type, $data) => pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));

        return UploadedFile::fake()->createWithContent($name, "\x89PNG\r\n\x1a\n" . $chunk('IHDR', pack('NNCCCCC', $width, $height, 8, 0, 0, 0, 0))
            . $chunk('IDAT', gzcompress(str_repeat("\0" . str_repeat("\xff", $width), $height))) . $chunk('IEND', ''));
    }

    private function trip(int $party = 1, bool $round = false): void
    {
        session()->flush();
        session([
            'trip_type' => $round ? 'Round Trip' : 'One Way', 'origin' => 'Zamboanga Port', 'destination' => 'Isabela Port', 'passenger' => $party, 'cargo' => [],
            'dep_sched_id' => $this->out->id, 'dep_sched_type' => 'Economy',
            'ret_sched_id' => $round ? $this->back->id : null, 'ret_sched_type' => $round ? 'Economy' : null,
        ]);
        DiscountCheck::visitor();
    }

    private function upload(int $place = 1, array $with = [])
    {
        return $this->postJson(route('booking.id.check', $place), $with + ['photo' => $this->photo(), 'firstname' => 'Maria', 'lastname' => 'Santos', 'fare_type' => 'Senior']);
    }

    private function details(array $party)
    {
        $form = ['contact-person' => 'Juan Santos', 'phone' => '09561234567', 'email' => 'juan@example.com', 'confirm-email' => 'juan@example.com', 'address' => 'Zamboanga City'];

        foreach ($party as $i => [$first, $birthday, $type]) {
            $x = $i + 1;
            $form += ["firstname{$x}" => $first, "lastname{$x}" => 'Santos', "gender{$x}" => 'Female', "birthday{$x}" => $birthday, "fare_type{$x}" => $type];
        }

        return $this->from('/booking/passenger')->post('/booking/payment', $form);
    }

    private const PAIR = [['Maria', '1950-05-05', 'Senior'], ['Pedro', '1990-01-01', 'Regular']];

    /** Maria's senior claim waits for staff on a counter booking for two. */
    private function claimed(bool $round = false, bool $paid = false): DiscountCheck
    {
        $this->trip(2, $round);
        $this->reads('blurred');
        $this->upload()->assertJson(['state' => 'unread']);
        $this->postJson(route('booking.id.staff', 1), ['firstname' => 'Maria', 'lastname' => 'Santos', 'fare_type' => 'Senior'])->assertJson(['state' => 'waiting']);
        $this->details(self::PAIR)->assertOk();
        $this->post('/booking/process', ['payment_method' => 'counter'])->assertRedirect(route('booking.otc'));

        if ($paid) {
            Payment::query()->update(['payment_status' => 'Paid', 'payment_date' => '2026-12-25']);
            Booking::query()->update(['status' => 'Paid']);
        }

        return DiscountCheck::latest('id')->first();
    }

    private function clerk(int $type = 2): User
    {
        return tap(User::factory()->create(['type' => $type, 'firstname' => 'Ana', 'lastname' => 'Reyes']), fn ($user) => $this->actingAs($user));
    }

    private static function match(string $text, string $first, string $last): bool
    {
        $scan = new class($text) extends IdScan
        {
            public function __construct(private string $text)
            {
            }

            protected function words(string $path): array
            {
                return explode("\n", $this->text);
            }
        };

        return $scan->check('', $first, $last, 'Senior')['found'];
    }

    public function test_the_name_is_found_whatever_the_order_case_accents_or_small_reading_mistakes(): void
    {
        foreach ([
            ['SANTOS, MARIA CLARA R.', 'maria', 'santos'],
            ['PENA, LUZVIMINDA R.', 'Luzviminda', 'Peña'],
            ['PEÑA LUZVIM1NDA', 'Luzviminda', 'Pena'],
            ['JUAN DE LA CRUZ', 'Juan', 'Dela Cruz'],
            ['JUAN DELACRUZ', 'Juan', 'Dela Cruz'],
            ['MA.TERESA DELA CRUZ', 'Ma. Teresa', 'dela Cruz'],
            ['MARIA TERESA DELA CRUZ', 'Ma. Teresa', 'Dela Cruz'],
            ['MA. TERESA DELA CRUZ', 'Maria Teresa', 'Dela Cruz'],
            ['Juan Carlos Reyes', 'Juan Carlos', 'Reyes Jr.'],
            ['Juan Carlos Reyes Jr.', 'Juan', 'Reyes'],
            ["Name\nSANTUS\nGiven names\nGABRIELA", 'Gabriela', 'Santos'],
            ['SANTOSMARIA', 'Maria', 'Santos'],
            ['ANNE-MARIE O\'HARA', 'Anne Marie', 'Ohara'],
        ] as [$text, $first, $last]) {
            $this->assertTrue(self::match($text, $first, $last), "$first $last on: $text");
        }
    }

    public function test_another_person_is_not_a_match(): void
    {
        foreach ([
            ['SANTOS, PEDRO', 'Maria', 'Santos'],
            ['MARIA REYES', 'Maria', 'Santos'],
            ['MARINO SANTOS', 'Marina', 'Santos'],
            ['LEE ANA', 'Ana', 'Lim'],
            ['JUANA CRUZ', 'Juan', 'Cruz'],
            ['JR 1950', 'Jr.', 'Jr.'],
            ['', 'Maria', 'Santos'],
            ['M F 1950', 'M', 'F'],
        ] as [$text, $first, $last]) {
            $this->assertFalse(self::match($text, $first, $last), "$first $last on: $text");
        }
    }

    public function test_a_matched_id_gives_the_discount_at_once_and_nothing_read_is_kept(): void
    {
        $this->trip(2);
        $this->reads('OFFICE FOR SENIOR CITIZENS AFFAIRS', 'SANTOS, MARIA R.', 'ID No. 0158-22');
        $this->upload()->assertOk()->assertExactJson(['state' => 'matched']);

        $check = DiscountCheck::sole();
        $this->assertTrue($check->kind_seen);
        $this->assertStringStartsWith('private-ids/', $check->path);
        Storage::disk('local')->assertExists($check->path);
        $this->assertStringNotContainsString('0158', json_encode($check->getAttributes()));

        $this->details(self::PAIR)->assertOk()->assertSee('Senior citizen, Maria S., 20% off');
        $this->post('/booking/process', ['payment_method' => 'counter']);
        $this->assertEquals([553.5, 61.5], [Payment::sole()->payment_amount, Payment::sole()->discount_total]);
        $this->assertSame([Passenger::orderBy('id')->first()->id, 61.5], [$check->refresh()->passenger_id, $check->amount]);
        $this->assertSame(0, DiscountCheck::waitingCount());
    }

    public function test_no_discount_without_an_id_for_that_name_and_fare(): void
    {
        $this->trip(2);
        $this->details(self::PAIR)->assertSessionHasErrors(['fare_type1' => 'Add a photo of the ID, or choose Regular.']);

        $this->reads('nothing');
        $this->upload()->assertJson(['state' => 'unread']);
        $this->details(self::PAIR)->assertSessionHasErrors(['fare_type1' => 'Take another photo, or ask our staff to check it.']);

        // Read for Maria, then used for somebody else, or for another fare
        $this->reads('MARIA SANTOS');
        $this->upload()->assertJson(['state' => 'matched']);
        $this->details([['Carmen', '1950-05-05', 'Senior'], self::PAIR[1]])->assertSessionHasErrors('fare_type1');
        $this->details([['Maria', '1950-05-05', 'PWD'], self::PAIR[1]])->assertSessionHasErrors('fare_type1');

        // The corrected name is read again from the photo we have
        $this->reads('CARMEN SANTOS');
        $this->upload(with: ['photo' => null, 'firstname' => 'Carmen'])->assertJson(['state' => 'matched']);
        $this->details([['Carmen', '1950-05-05', 'Senior'], self::PAIR[1]])->assertOk();
    }

    public function test_a_waiting_claim_is_booked_at_the_regular_fare_with_the_amount_that_may_come_back(): void
    {
        $check = $this->claimed(round: true);

        $payment = Payment::sole();
        $this->assertEquals([1230, 0], [$payment->payment_amount, $payment->discount_total]);
        $this->assertSame(['Regular'], Passenger::distinct()->pluck('discount_type')->all());
        $this->assertSame(['waiting', 123.0], [$check->state, $check->amount]);

        $this->post(route('booking.manage.find'), ['booking_reference' => Booking::first()->reference_number, 'email' => 'juan@example.com'])->assertOk();
        $this->view('manage.discounts', ['leg' => Booking::first(), 'payment' => $payment])->assertSee('Discount being checked')->assertSee('123.00');
    }

    public function test_one_id_is_one_discount_and_one_trip(): void
    {
        $this->trip(2);
        $this->reads('MARIA SANTOS');
        $this->upload(1);
        $this->upload(2);
        $twin = ['Maria', '1950-05-05', 'Senior'];
        $this->details([$twin, $twin])->assertSessionHasErrors(['fare_type2' => 'This is the same person as passenger 1. One ID gives one discount.']);

        // An online payment that was never made may be tried again with the same ID, and the claim goes along
        $this->details(self::PAIR)->assertOk();
        $this->post('/booking/process', ['payment_method' => 'counter']);
        $check = DiscountCheck::where('place', 1)->first();
        $old = $check->passenger_id;
        $this->assertNotNull($old);
        $this->assertFalse(DiscountCheck::mine()->has(1)); // booked at the counter: used up

        Payment::query()->update(['payment_method' => 'Gcash']);
        $this->details(self::PAIR)->assertOk();
        $this->post('/booking/process', ['payment_method' => 'counter'])->assertRedirect(route('booking.otc'));
        $this->assertNotContains($check->refresh()->passenger_id, [$old, null]);
        $this->assertSame('Senior', $check->passenger->discount_type);
    }

    public function test_the_reader_missing_slow_or_broken_never_stops_the_customer(): void
    {
        $this->trip();
        config(['services.id_scan.node' => 'C:/nowhere/node.exe']);
        $this->upload()->assertOk()->assertJson(['state' => 'unread']);

        Process::fake(fn () => throw new \RuntimeException('The process exceeded the timeout of 20 seconds.'));
        $this->upload()->assertOk()->assertJson(['state' => 'unread']);

        Process::fake(['*' => Process::result('', 'broken', 1)]);
        $this->upload()->assertOk()->assertJson(['state' => 'unread']);
        Process::assertRan(fn ($process) => $process->timeout === 20 && is_array($process->command));

        Process::fake(['*' => Process::result('["MARIA SANTOS"]')]);
        $this->upload()->assertOk()->assertJson(['state' => 'matched']);
    }

    public function test_only_real_pictures_are_taken_and_only_while_booking(): void
    {
        $this->reads('MARIA SANTOS');
        $this->upload()->assertNotFound(); // no trip chosen

        $this->trip();
        $this->upload(2)->assertNotFound(); // one passenger only
        $this->upload(with: ['photo' => UploadedFile::fake()->createWithContent('id.jpg', '<?php echo 1;')])->assertStatus(422);
        $this->upload(with: ['photo' => UploadedFile::fake()->createWithContent('id.png', '<svg xmlns="http://www.w3.org/2000/svg"/>')])->assertStatus(422);
        $this->upload(with: ['photo' => UploadedFile::fake()->create('id.png', 9000, 'image/png')])->assertStatus(422);
        $this->upload(with: ['photo' => $this->photo(width: 20, height: 20)])->assertStatus(422);
        $this->upload(with: ['fare_type' => 'Regular'])->assertStatus(422);
        $this->upload(with: ['photo' => null])->assertStatus(422);
        $this->assertSame([0, []], [DiscountCheck::count(), Storage::disk('local')->allFiles()]);
    }

    public function test_uploads_are_limited_and_a_new_photo_replaces_the_old_one(): void
    {
        $this->trip();
        $this->reads('nothing');

        foreach (range(1, 10) as $i) {
            $this->upload()->assertOk();
        }

        $this->upload()->assertStatus(429);
        $this->assertSame([1, 1], [DiscountCheck::count(), count(Storage::disk('local')->allFiles())]);
    }

    public function test_the_picture_is_for_booking_staff_only_and_is_never_kept_on_the_way(): void
    {
        $check = $this->claimed();
        $url = route('admin.discounts.photo', $check->id);

        $this->get($url)->assertRedirect(route('login')); // the customer, and everyone else
        $this->get('/storage/' . $check->path)->assertNotFound();

        foreach ([3, 4, 5, 6] as $role) { // boarding, cargo, operations, finance
            $this->clerk($role);
            $this->get($url)->assertForbidden();
            $this->get(route('admin.discounts'))->assertForbidden();
        }

        foreach ([0, 1, 2, 7] as $role) {
            $this->clerk($role);
            $response = $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff');
            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        }

        $this->get(route('admin.discounts'))->assertOk()->assertSee('Maria Santos')->assertSee('May 5, 1950');
    }

    public function test_approving_an_unpaid_booking_lowers_its_total(): void
    {
        $check = $this->claimed();
        $this->clerk();

        Livewire::test(DiscountChecks::class)->assertSet('shown', $check->id)->assertSee('Maria Santos')
            ->call('approve', $check->id)->assertSee('Nothing to check');

        $payment = Payment::sole(); // no refund: nothing was paid
        $this->assertEquals([553.5, 61.5, 'Pending'], [$payment->payment_amount, $payment->discount_total, $payment->payment_status]);
        $this->assertSame(['Senior', 'Regular'], Passenger::orderBy('id')->pluck('discount_type')->all());
        $this->assertSame(['approved', 'Ana Reyes'], [$check->refresh()->state, $check->decided_name]);
        Mail::assertSent(DiscountDecided::class, fn ($mail) => $mail->hasTo('juan@example.com') && ! $mail->refund && str_contains($mail->render(), '61.50'));
    }

    public function test_approving_a_paid_round_trip_makes_a_refund_and_the_booking_stays_paid(): void
    {
        $check = $this->claimed(round: true, paid: true);
        $this->clerk();
        Livewire::test(DiscountChecks::class)->call('approve', $check->id);

        [$payment, $refund] = Payment::orderBy('id')->get()->all();
        $this->assertEquals([1107, 123, 'Paid'], [$payment->payment_amount, $payment->discount_total, $payment->payment_status]);
        $this->assertEquals([123, Payment::REFUND_DUE, 0], [$refund->payment_amount, $refund->payment_status, $refund->service_total]);
        $this->assertSame(['Senior citizen, Maria S., 20% off' => 123.0], $payment->discountLines());
        $this->assertSame(2, Passenger::where('discount_type', 'Senior')->count()); // both legs
        $this->assertSame(['Paid'], Booking::distinct()->pluck('status')->all());

        // The payments page gives the reason and the booking it belongs to
        $this->clerk(6);
        Livewire::test(PaymentsTable::class)->set('status', Payment::REFUND_DUE)
            ->assertSee('Senior citizen discount approved after the booking was paid.')->assertSee(Booking::first()->reference_number)
            ->call('markRefunded', $refund->id);
        $this->view('manage.discounts', ['leg' => Booking::first(), 'payment' => $payment])->assertSee('We sent you ₱ 123.00 back.');
    }

    public function test_a_claim_is_answered_only_once(): void
    {
        $check = $this->claimed(paid: true);
        $this->clerk();
        $second = Livewire::test(DiscountChecks::class); // two clerks look at the same claim
        $stale = DiscountCheck::find($check->id);

        DiscountDesk::approve($check);
        $second->call('approve', $check->id)->assertSee('Already approved by Ana Reyes');
        $second->call('refuse', $check->id, 0)->assertSee('Already approved by Ana Reyes');
        $this->assertThrows(fn () => DiscountDesk::approve($stale), \DomainException::class);

        $this->assertSame(2, Payment::count());
        $this->assertEquals(61.5, Payment::where('payment_status', Payment::REFUND_DUE)->sum('payment_amount'));
        $second->call('next')->assertSee('Nothing to check');
        $second->call('approve', 999)->assertStatus(404); // not the claim on screen
    }

    public function test_refusing_keeps_the_regular_fare_deletes_the_picture_and_tells_the_customer_why(): void
    {
        $check = $this->claimed();
        $path = $check->path;
        $this->clerk();
        Livewire::test(DiscountChecks::class)->call('refuse', $check->id)->assertHasErrors('other')
            ->call('refuse', $check->id, 1);

        $this->assertSame(['refused', 'The photo cannot be read.', null], [$check->refresh()->state, $check->reason, $check->path]);
        Storage::disk('local')->assertMissing($path);
        $this->assertEquals(615, Payment::sole()->payment_amount);
        Mail::assertSent(DiscountDecided::class, fn ($mail) => str_contains($mail->render(), 'The photo cannot be read.'));
    }

    public function test_after_departure_or_boarding_only_an_administrator_decides(): void
    {
        $check = $this->claimed(paid: true);
        $passenger = Passenger::orderBy('id')->first();
        $passenger->forceFill(['boarded_at' => now()])->save();
        $this->clerk();
        $this->assertThrows(fn () => DiscountDesk::approve($check), \DomainException::class);

        $passenger->forceFill(['boarded_at' => null])->save();
        Carbon::setTestNow(Carbon::parse('2026-12-27 09:00', 'Asia/Manila'));
        $this->assertThrows(fn () => DiscountDesk::approve($check->fresh()), \DomainException::class);
        $this->assertSame(1, Payment::count());

        $this->clerk(1);
        $this->assertStringContainsString('61.50', DiscountDesk::approve($check->fresh()));
    }

    public function test_a_customer_still_paying_online_is_not_disturbed(): void
    {
        $check = $this->claimed();
        Payment::query()->update(['payment_method' => 'Gcash']);
        $this->clerk();
        $this->assertSame(0, DiscountCheck::waitingCount());
        $this->assertThrows(fn () => DiscountDesk::approve($check), \DomainException::class);
        $this->assertEquals(615, Payment::sole()->payment_amount);

        Payment::query()->update(['payment_status' => 'Paid']);
        Booking::query()->update(['status' => 'Paid']);
        $this->assertSame(1, DiscountCheck::waitingCount());

        Booking::query()->update(['status' => 'Canceled']);
        $this->assertSame(0, DiscountCheck::waitingCount());
        $this->assertThrows(fn () => DiscountDesk::approve($check->fresh()), \DomainException::class);
    }

    public function test_the_desk_gives_and_takes_a_discount_with_a_reason_and_a_name(): void
    {
        $check = $this->claimed();
        $check->delete(); // no ID uploaded
        [$maria, $pedro] = Passenger::orderBy('id')->get()->all();
        $send = fn ($person, $fare, $reason = 'Seen at the counter') => $this->post(route('admin.discounts.decide', $person->id), ['fare' => $fare, 'reason' => $reason]);

        $this->clerk(3);
        $send($maria, 'Senior')->assertForbidden();

        $this->clerk();
        $send($maria, 'Senior', '')->assertSessionHasErrors('reason');
        $send($pedro, 'Senior')->assertSessionHas('error'); // 36 years old
        $send($maria, 'Senior')->assertSessionHas('success');
        $send($maria, 'PWD')->assertSessionHas('error'); // one discount each
        $this->assertEquals([553.5, 61.5], [Payment::sole()->payment_amount, Payment::sole()->discount_total]);
        $this->assertSame(['approved', 'Seen at the counter', 'Ana Reyes'], array_values(DiscountCheck::sole()->only('state', 'reason', 'decided_name')));
        $this->view('admin.discounts.desk', ['booking' => Booking::with('passengers', 'schedule')->first()])->assertSee('approved by Ana Reyes. Seen at the counter');

        $send($maria, 'Regular', 'Wrong passenger')->assertSessionHas('success');
        $this->assertEquals([615, 0], [Payment::sole()->payment_amount, Payment::sole()->discount_total]);
        $this->assertSame('Regular', $maria->refresh()->discount_type);
    }

    public function test_taking_a_discount_from_a_paid_booking(): void
    {
        $check = $this->claimed(paid: true);
        $maria = Passenger::orderBy('id')->first();
        $this->clerk();
        DiscountDesk::approve($check);

        // The refund has not been sent back: it is cancelled and nobody owes anything
        DiscountDesk::remove($maria->fresh(), 'Wrong passenger');
        $this->assertEquals([615, 0], [Payment::first()->payment_amount, Payment::first()->discount_total]);
        $this->assertSame(0, Payment::where('payment_status', Payment::REFUND_DUE)->count());

        // Sent back already: the money has to be taken again, by someone who takes money
        DiscountDesk::apply($maria->fresh(), 'PWD', 'PWD ID seen');
        Payment::where('payment_status', Payment::REFUND_DUE)->update(['payment_status' => 'Refunded']);
        $this->clerk(7);
        $this->assertThrows(fn () => DiscountDesk::remove($maria->fresh(), 'Mistake'), \DomainException::class);
        $this->clerk();
        $this->assertStringContainsString('Take ₱ 61.50', DiscountDesk::remove($maria->fresh(), 'Mistake'));
        $this->assertEquals([61.5], \App\Services\CashDesk::takenToday(auth()->user())->pluck('amount')->all());
        $this->assertEquals([615, 0], [Payment::first()->payment_amount, Payment::first()->discount_total]);
    }

    public function test_pictures_are_deleted_when_they_are_no_longer_needed(): void
    {
        $kept = fn () => count(Storage::disk('local')->allFiles());
        $this->claimed(round: true);
        $this->artisan('app:complete-sailings');
        $this->assertSame(1, $kept());

        // Until the day after the last leg
        Carbon::setTestNow(Carbon::parse('2026-12-28 23:00', 'Asia/Manila'));
        $this->artisan('app:complete-sailings');
        $this->assertSame(1, $kept());
        Carbon::setTestNow(Carbon::parse('2026-12-29 00:10', 'Asia/Manila'));
        $this->artisan('app:complete-sailings');
        $this->assertSame([0, null], [$kept(), DiscountCheck::sole()->path]);

        // A cancelled booking
        Carbon::setTestNow(Carbon::parse('2026-12-25 12:00', 'Asia/Manila'));
        Schedules::query()->update(['schedule_status' => 'In Progress']); // the command completed them
        $this->claimed();
        Booking::query()->update(['status' => 'Canceled']);
        $this->artisan('app:complete-sailings');
        $this->assertSame(0, $kept());

        // Never booked: gone with its row after a day
        $this->trip();
        $this->reads('nothing');
        $this->upload();
        $this->artisan('app:complete-sailings');
        $this->assertSame(1, $kept());
        $this->travel(25)->hours();
        $this->artisan('app:complete-sailings');
        $this->assertSame([0, 0], [$kept(), DiscountCheck::whereNull('passenger_id')->count()]);
    }

    public function test_a_picture_that_cannot_be_deleted_is_tried_again(): void
    {
        $check = $this->claimed();
        Booking::query()->update(['status' => 'Canceled']);
        $disk = \Mockery::mock(Storage::disk('local'))->makePartial();
        $disk->shouldReceive('delete')->once()->andThrow(new \RuntimeException('in use'));
        Storage::set('local', $disk);
        $this->artisan('app:complete-sailings')->assertSuccessful();
        $this->assertNotNull($check->refresh()->path);
    }

    public function test_before_the_migration_the_site_works_as_it_did(): void
    {
        // ready() remembers a yes, so this looks at a fresh copy of the class
        Schema::drop('discount_checks');
        $code = str_replace(['namespace App\Models;', 'use Illuminate\Database\Eloquent\Model;'], ['namespace BeforeMigration;', 'use App\Models\{Booking, Passenger, Payment, Schedules}; use Illuminate\Database\Eloquent\Model;'], file_get_contents(app_path('Models/DiscountCheck.php')));
        eval(substr($code, 5));
        $class = 'BeforeMigration\DiscountCheck';
        $party = [['classification' => 'Senior', 'firstname' => 'Maria', 'lastname' => 'Santos']];

        $this->assertFalse($class::ready());
        $this->assertSame([[], $party, [], 0, 0], [$class::problems($party), $class::priced($party), $class::waitingLines($party, [100]), $class::waitingCount(), $class::purge()]);
        $this->assertTrue($class::mine()->isEmpty() && $class::forPassengers([new Passenger()])->isEmpty());
    }
}
