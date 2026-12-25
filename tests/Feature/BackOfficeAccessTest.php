<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BackOfficeAccessTest extends TestCase
{
    use RefreshDatabase;

    /** Every page behind a sidebar entry and the ability its route asks for. */
    private const PAGES = [
        'admin.home' => 'office',
        'admin.booking' => 'bookings',
        'admin.discounts' => 'bookings',
        'admin.record.payment' => 'payments|collect', // either one opens it
        'admin.scan' => 'scan',
        'admin.boarding' => 'scan',
        'admin.cargo' => 'cargo',
        'admin.schedule' => 'schedules',
        'admin.ferry' => 'fleet',
        'admin.port' => 'fleet',
        'admin.record.passenger' => 'passengers',
        'admin.record.contact' => 'contacts',
        'admin.message' => 'messages',
        'admin.user' => 'users',
        'admin.settings' => 'settings',
    ];

    /** Written out by hand, so a change to User::ROLES or to the sidebar has to be made here on purpose. */
    private const SIDEBARS = [
        'admin' => ['Dashboard', 'Bookings', 'Discounts', 'Payments', 'Scan tickets', 'Boarding lists', 'Vehicles and cargo', 'Schedules', 'Ferries', 'Ports', 'Passengers', 'Contacts', 'Messages', 'Team and roles', 'Settings'],
        'supervisor' => ['Dashboard', 'Bookings', 'Discounts', 'Payments', 'Scan tickets', 'Boarding lists', 'Vehicles and cargo', 'Schedules', 'Passengers', 'Contacts'],
        'ticketing' => ['Dashboard', 'Bookings', 'Discounts', 'Payments', 'Schedules', 'Passengers', 'Contacts'],
        'boarding' => ['Dashboard', 'Scan tickets', 'Boarding lists', 'Schedules', 'Passengers'],
        'cargo' => ['Dashboard', 'Vehicles and cargo', 'Schedules'],
        'operations' => ['Dashboard', 'Vehicles and cargo', 'Schedules', 'Ferries', 'Ports', 'Passengers'],
        'finance' => ['Dashboard', 'Payments', 'Contacts'],
        'support' => ['Dashboard', 'Bookings', 'Discounts', 'Schedules', 'Passengers', 'Contacts', 'Messages'],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite(); // the pages are checked, not the build
    }

    public static function roles(): array
    {
        return collect(User::ROLES)->mapWithKeys(fn ($role, $type) => [$role['key'] => [$type]])->all();
    }

    private function user(int $type): User
    {
        return User::factory()->create(['type' => $type]);
    }

    private function opens(User $user, string $abilities): bool
    {
        return $abilities === 'office' || collect(explode('|', $abilities))->contains(fn ($ability) => $user->may($ability));
    }

    /** The shell on its own, so an unfinished page cannot hide a broken sidebar. */
    private function shell(User $user): \DOMXPath
    {
        $this->actingAs($user);
        $html = view('admin.partials.header')->render() . view('admin.partials.footer')->render();

        $document = new \DOMDocument();
        @$document->loadHTML('<?xml encoding="utf-8"?>' . $html);

        return new \DOMXPath($document);
    }

    /** @dataProvider roles */
    public function test_the_sidebar_lists_exactly_the_pages_of_the_role(int $type): void
    {
        $role = User::ROLES[$type];
        $page = $this->shell($user = $this->user($type));
        $texts = fn (string $query) => array_map(fn ($node) => trim($node->textContent), iterator_to_array($page->query($query)));

        $this->assertSame(self::SIDEBARS[$role['key']], $texts('//*[@id="backoffice-menu"]//nav//a//*[contains(@class, "bo-tip")]'));

        $links = array_map(fn ($node) => $node->getAttribute('href'), iterator_to_array($page->query('//*[@id="backoffice-menu"]//nav//a')));
        $allowed = array_keys(array_filter(self::PAGES, fn ($abilities) => $this->opens($user, $abilities)));
        $this->assertEqualsCanonicalizing(array_map(fn ($name) => route($name), $allowed), $links);

        $this->assertContains($role['label'], $texts('//*[contains(@class, "bo-person")]//p'));
        $this->assertSame($user->may('bookings') ? 1 : 0, $page->query('//*[@id="quick-find"]')->length);
    }

    /** @dataProvider roles */
    public function test_every_page_answers_what_the_role_allows(int $type): void
    {
        $this->actingAs($user = $this->user($type));

        foreach (self::PAGES as $name => $abilities) {
            $expected = $this->opens($user, $abilities) ? 200 : 403;

            $this->assertSame($expected, $this->get(route($name))->status(), "$name for " . $user->role()['key']);
        }
    }

    public function test_the_door_is_closed_to_guests_and_to_accounts_without_a_role(): void
    {
        $this->get('/admin')->assertRedirect(route('login'));

        // Home would send this account straight back here, so the page has to offer the way out
        $this->actingAs($this->user(99))->get('/admin')->assertForbidden()
            ->assertSee('no role yet')
            ->assertSee('action="' . route('logout') . '"', false);
    }

    public function test_every_role_signs_in_at_the_crew_entrance_and_lands_on_the_dashboard(): void
    {
        $this->get('/login')->assertOk()->assertSee('Staff sign in')->assertSee('Today at the port')
            ->assertSee('name="email"', false)->assertSee('name="password"', false)->assertSee('name="remember"', false);

        foreach (array_keys(User::ROLES) as $type) {
            $user = $this->user($type);

            $this->from('/login')->post('/login', ['email' => $user->email, 'password' => 'wrong'])
                ->assertRedirect('/login')->assertSessionHasErrors('email');
            $this->assertGuest();

            $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('admin.home'));
            $this->assertAuthenticatedAs($user);
            $this->post('/logout');
        }
    }

    public function test_the_sign_in_board_shows_the_last_ferry_that_left_and_the_ones_to_come(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-25 10:00', 'Asia/Manila'));
        $sail = fn ($date, $time, $from, $status = 'In Progress') => \App\Models\Schedules::factory()->create([
            'departure_date' => $date, 'arrival_date' => $date, 'departure_time' => $time, 'arrival_time' => '23:00',
            'departure_port' => $from, 'schedule_status' => $status,
        ]);

        $sail('2026-12-25', '06:00', 'Aport');
        $sail('2026-12-25', '08:00', 'Bport');
        $cancelled = $sail('2026-12-25', '14:00', 'Cport', 'Canceled');
        $sail('2026-12-25', '16:00', 'Dport');
        $sail('2026-12-26', '07:15', 'Eport');

        \Livewire\Livewire::test(\App\Livewire\PortBoard::class)
            ->assertDontSee('Aport')->assertSeeInOrder(['Bport', 'Departed', 'Cport', 'Cancelled', 'Dport'])
            ->assertDontSee('Eport');

        // After the last one the board says when the next one leaves
        $this->travelTo(\Carbon\Carbon::parse('2026-12-25 18:00', 'Asia/Manila'));
        \Livewire\Livewire::test(\App\Livewire\PortBoard::class)->assertSee('The next sailing is tomorrow.')->assertSee('7:15');

        \App\Models\Schedules::query()->delete();
        \Livewire\Livewire::test(\App\Livewire\PortBoard::class)->assertSee('No sailings are on the timetable yet.');
    }

    public function test_an_unknown_address_leads_staff_back_to_the_dashboard(): void
    {
        $this->get('/no-such-page')->assertNotFound()->assertSee('No ferry sails to this address.');

        $this->actingAs($this->user(4))->get('/no-such-page')->assertNotFound()->assertSee('Back to the dashboard');
    }

    public function test_a_refused_page_says_which_role_is_missing_it_and_leads_back_to_the_dashboard(): void
    {
        $this->actingAs($this->user(4))->get(route('admin.settings'))
            ->assertForbidden()
            ->assertSee('Cargo officer')
            ->assertSee('href="' . route('admin.home') . '"', false);
    }

    public function test_every_error_page_renders_for_guests_and_for_staff(): void
    {
        foreach ([403, 404, 419, 429, 500] as $code) {
            \Illuminate\Support\Facades\Route::middleware('web')->get("/_error/$code", fn () => abort($code));
        }

        foreach ([403, 419, 429, 500] as $code) {
            $this->get("/_error/$code")->assertStatus($code)->assertSee('href="' . url('/') . '"', false);
        }

        $this->actingAs($this->user(4));

        foreach ([403, 404, 419, 429, 500] as $code) {
            $this->get("/_error/$code")->assertStatus($code)->assertSee('href="' . route('admin.home') . '"', false);
        }
    }
}
