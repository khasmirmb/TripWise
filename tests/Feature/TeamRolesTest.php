<?php

namespace Tests\Feature;

use App\Livewire\UsersTable;
use App\Models\User;
use Database\Seeders\UsersSeeder;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Tests\TestCase;

class TeamRolesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        $this->admin = User::factory()->create(['type' => 1, 'firstname' => 'Ada', 'lastname' => 'Reyes', 'email' => 'ada@example.com']);
    }

    private function input(array $extra = []): array
    {
        return $extra + [
            'firstname' => 'Lito', 'lastname' => 'Santos', 'email' => 'lito@example.com', 'phone' => '09171234567',
            'type' => 2, 'password' => 'harbour-22', 'password_confirmation' => 'harbour-22',
        ];
    }

    private function add(array $extra = [])
    {
        return $this->actingAs($this->admin)->post(route('admin.user.add-process'), $this->input($extra));
    }

    private function edit(User $user, array $extra = [])
    {
        return $this->actingAs($this->admin)->post(route('admin.user.edit-process', $user), $this->input($extra + ['password' => null, 'password_confirmation' => null]));
    }

    private function type(User $user): int
    {
        return (int) $user->fresh()->getRawOriginal('type');
    }

    public function test_an_account_can_be_added_for_every_role(): void
    {
        foreach (User::ROLES as $type => $role) {
            $this->add(['type' => $type, 'email' => "$role[key]@example.com"])->assertRedirect(route('admin.user'))->assertSessionHas('success');

            $this->assertSame($role, User::firstWhere('email', "$role[key]@example.com")->role());
        }
    }

    public function test_only_a_listed_role_is_accepted(): void
    {
        foreach ([null, '', 8, -1, '1.0', 'admin', [1]] as $type) {
            $this->add(['type' => $type])->assertSessionHasErrors('type');
        }

        $this->assertSame(1, User::count());
    }

    public function test_the_role_can_be_changed(): void
    {
        $user = User::factory()->create(['type' => 2]);

        $this->edit($user, ['type' => 5])->assertRedirect(route('admin.user'));

        $this->assertSame(5, $this->type($user));
        $this->assertTrue($user->fresh()->may('fleet'));
        $this->assertFalse($user->fresh()->may('payments'));
    }

    public function test_nobody_can_change_their_own_role_or_delete_themself(): void
    {
        User::factory()->create(['type' => 1]);

        $this->edit($this->admin, ['type' => 0])->assertSessionHasErrors('type');
        $this->actingAs($this->admin)->delete(route('admin.user.delete', $this->admin))->assertSessionHas('error');
        $this->assertSame(1, $this->type($this->admin));

        // The form does not send a role for your own account; everything else is saved
        $this->edit($this->admin, ['type' => null, 'firstname' => 'Adela'])->assertSessionHasErrors('type');
        $input = $this->input(['firstname' => 'Adela', 'password' => null, 'password_confirmation' => null]);
        unset($input['type']);
        $this->post(route('admin.user.edit-process', $this->admin), $input)->assertSessionHasNoErrors();
        $this->assertSame('Adela', $this->admin->fresh()->firstname);
        $this->assertSame(1, $this->type($this->admin));
    }

    public function test_the_last_administrator_can_be_neither_demoted_nor_deleted(): void
    {
        // The other administrator lost the role a moment ago; this request was already past the door
        $stale = User::factory()->create(['type' => 1]);
        User::whereKey($stale->id)->update(['type' => 0]);

        $this->actingAs($stale)->post(route('admin.user.edit-process', $this->admin), $this->input(['type' => 0]))->assertSessionHasErrors('type');
        $this->actingAs($stale)->delete(route('admin.user.delete', $this->admin))->assertSessionHas('error');
        $this->assertSame(1, $this->type($this->admin));

        // With a second one, both are possible
        $second = User::factory()->create(['type' => 1]);
        $this->edit($second, ['type' => 0])->assertSessionHasNoErrors();
        $this->assertSame(0, $this->type($second));
        $this->actingAs($this->admin)->delete(route('admin.user.delete', $second))->assertSessionHas('success');
        $this->assertModelMissing($second);
    }

    public function test_only_administrators_reach_accounts(): void
    {
        $target = User::factory()->create(['type' => 2]);

        foreach (array_keys(User::ROLES) as $type) {
            if ($type === 1) {
                continue;
            }

            $this->actingAs(User::factory()->create(['type' => $type]));

            $this->get(route('admin.user'))->assertForbidden();
            $this->get(route('admin.user.add'))->assertForbidden();
            $this->get(route('admin.user.edit', $target))->assertForbidden();
            $this->post(route('admin.user.add-process'), $this->input())->assertForbidden();
            $this->post(route('admin.user.edit-process', $target), $this->input(['type' => 1]))->assertForbidden();
            $this->delete(route('admin.user.delete', $target))->assertForbidden();
            Livewire::test(UsersTable::class)->assertForbidden();
        }

        $this->assertSame(2, $this->type($target));
    }

    public function test_the_role_is_not_mass_assignable(): void
    {
        $this->assertFalse((new User())->isFillable('type'));
    }

    public function test_phone_and_password_rules_are_the_same_for_a_new_and_an_existing_account(): void
    {
        $user = User::factory()->create(['type' => 2]);

        foreach (['12345', '639171234567', '0917 123 4567', 'none'] as $phone) {
            $this->add(['phone' => $phone])->assertSessionHasErrors('phone');
            $this->edit($user, ['phone' => $phone])->assertSessionHasErrors('phone');
        }

        $short = ['password' => 'short', 'password_confirmation' => 'short'];
        $this->add($short)->assertSessionHasErrors('password');
        $this->edit($user, $short)->assertSessionHasErrors('password');
        $this->add(['password_confirmation' => 'different-1'])->assertSessionHasErrors('password');
        $this->add(['password' => null])->assertSessionHasErrors('password');
        $this->edit($user, ['phone' => null])->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    public function test_email_is_stored_in_lower_case_and_stays_unique_whatever_the_case(): void
    {
        $this->add(['email' => 'Lito@Example.COM'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['email' => 'lito@example.com']);

        $this->add(['email' => 'LITO@example.com'])->assertSessionHasErrors('email');
        $this->edit(User::firstWhere('email', 'lito@example.com'), ['email' => 'ADA@example.com'])->assertSessionHasErrors('email');
        $this->add(['email' => ['x']])->assertSessionHasErrors('email');
    }

    public function test_a_photo_gets_a_random_name_and_replaces_only_the_old_one(): void
    {
        $photo = fn () => UploadedFile::fake()->createWithContent('lito.jpg', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));
        $names = [];

        try {
            $this->add(['image' => $photo()])->assertSessionHasNoErrors();
            $user = User::firstWhere('email', 'lito@example.com');
            $names[] = $first = $user->image;
            $this->assertMatchesRegularExpression('/^\w{40}\.jpg$/', $first);
            $this->assertFileExists(public_path("profile/$first"));

            $this->edit($user, ['image' => $photo()])->assertSessionHasNoErrors();
            $names[] = $second = $user->fresh()->image;
            $this->assertNotSame($first, $second);
            $this->assertFileDoesNotExist(public_path("profile/$first"));
            $this->assertFileExists(public_path("profile/$second"));

            $this->edit($user, ['image' => UploadedFile::fake()->create('shell.php', 1, 'image/png')])->assertSessionHasErrors('image');

            $this->actingAs($this->admin)->delete(route('admin.user.delete', $user));
            $this->assertFileDoesNotExist(public_path("profile/$second"));
        } finally {
            foreach ($names as $name) {
                File::delete(public_path("profile/$name"));
            }
        }

        // The shared stand-in is never removed with an account
        $this->actingAs($this->admin)->delete(route('admin.user.delete', User::factory()->create(['image' => 'default.png'])));
        $this->assertFileExists(public_path('profile/default.png'));
    }

    public function test_a_new_password_ends_remembered_sign_ins_and_keeps_you_signed_in(): void
    {
        $user = User::factory()->create(['type' => 2, 'remember_token' => 'old-token']);
        $this->edit($user, ['password' => 'new-harbour', 'password_confirmation' => 'new-harbour'])->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('new-harbour', $user->fresh()->password));
        $this->assertNotSame('old-token', $user->fresh()->remember_token);

        $input = $this->input(['type' => 1, 'email' => 'ada@example.com']);
        $this->actingAs($this->admin)->post(route('admin.user.edit-process', $this->admin), $input)->assertSessionHasNoErrors();
        $this->get(route('admin.user'))->assertOk();
    }

    public function test_a_new_password_ends_that_users_open_sessions(): void
    {
        Route::middleware(['web', 'auth'])->get('/still-signed-in', fn () => 'yes');
        $user = User::factory()->create(['type' => 2, 'email' => 'lito@example.com']);

        $this->post('/login', ['email' => 'lito@example.com', 'password' => 'password'])->assertRedirect(route('admin.home'));
        $this->get('/still-signed-in')->assertOk();

        User::find($user->id)->forceFill(['password' => Hash::make('new-harbour')])->save();
        $this->app['auth']->forgetGuards();
        $this->get('/still-signed-in')->assertRedirect(route('login'));
    }

    public function test_remember_me_and_sign_out_work(): void
    {
        Route::middleware(['web', 'auth'])->get('/still-signed-in', fn () => 'yes');
        $recaller = Auth::guard()->getRecallerName();

        $response = $this->post('/login', ['email' => 'ada@example.com', 'password' => 'password', 'remember' => 'on']);
        $cookie = $response->assertCookie($recaller)->getCookie($recaller)->getValue();

        $comeBack = function () use ($recaller, $cookie) {
            $this->flushSession();
            $this->app['auth']->forgetGuards();

            return $this->withCookie($recaller, $cookie)->get('/still-signed-in');
        };

        $comeBack()->assertOk();

        // A new password makes the remembered cookie useless
        $this->admin->fresh()->forceFill(['password' => Hash::make('new-harbour')])->save();
        $comeBack()->assertRedirect(route('login'));

        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->withCookie($recaller, 'none')->post('/login', ['email' => 'ada@example.com', 'password' => 'new-harbour'])->assertRedirect(route('admin.home'));
        $this->post('/logout')->assertRedirect('/');
        $this->app['auth']->forgetGuards();
        $this->get('/still-signed-in')->assertRedirect(route('login'));
    }

    public function test_money_abilities_are_split_and_no_type_means_no_role(): void
    {
        $holders = fn (string $ability) => array_keys(array_filter(User::ROLES, fn ($role, $type) => (new User())->forceFill(['type' => $type])->may($ability), ARRAY_FILTER_USE_BOTH));

        $this->assertSame([1, 0, 6], $holders('payments'));
        $this->assertSame([1, 0, 2], $holders('collect'));
        $this->assertSame([1, 0, 6], $holders('refunds'));
        $this->assertNull((new User())->role());
        $this->assertFalse((new User())->may('bookings'));
    }

    public function test_the_list_groups_people_by_role_and_filters(): void
    {
        User::factory()->create(['type' => 3, 'firstname' => 'Bong', 'lastname' => 'Tan', 'email' => 'bong@example.com']);
        User::factory()->create(['type' => 6, 'firstname' => 'Fe', 'lastname' => 'Uy', 'email' => 'fe@example.com']);

        Livewire::actingAs($this->admin)->test(UsersTable::class)
            ->assertViewHas('counts', fn ($counts) => $counts->all() == [1 => 1, 3 => 1, 6 => 1])
            ->assertViewHas('groups', fn ($groups) => $groups->keys()->all() === [1, 3, 6])
            ->assertSee(['Boarding officer', 'Scan tickets and board passengers', 'Bong Tan', 'Fe Uy'])
            ->set('role', '3')
            ->assertSee('Bong Tan')->assertDontSee('fe@example.com')
            ->set('role', '4')
            ->assertSee('Nobody has this job yet')
            ->call('clear')
            ->set('search', 'fe uy')
            ->assertSee('fe@example.com')->assertDontSee('Bong Tan')
            ->set('search', 'nobody-here')
            ->assertSee('Nobody matches')
            ->call('clear')
            ->set('role', 'nonsense')
            ->assertSee('Bong Tan');
    }

    public function test_a_large_team_is_paged(): void
    {
        User::factory()->count(40)->create(['type' => 2]);

        Livewire::actingAs($this->admin)->test(UsersTable::class)
            ->assertViewHas('users', fn ($users) => $users->count() === 20 && $users->total() === 41 && $users->first()->id === $this->admin->id)
            ->assertViewHas('counts', fn ($counts) => $counts->all() == [1 => 1, 2 => 40])
            ->call('gotoPage', 3)
            ->assertViewHas('users', fn ($users) => $users->count() === 1)
            ->set('role', '1')
            ->assertViewHas('users', fn ($users) => $users->total() === 1 && $users->currentPage() === 1);
    }

    public function test_the_pages_and_forms_open(): void
    {
        $user = User::factory()->create(['type' => 4]);
        $this->actingAs($this->admin);

        $this->get(route('admin.user'))->assertOk()->assertSee('Team and roles')->assertSeeLivewire(UsersTable::class);
        $this->get(route('admin.user.add', ['role' => 4]))->assertOk()->assertSee(array_column(User::ROLES, 'label'));
        $this->get(route('admin.user.edit', $user))->assertOk()->assertSee([$user->email, 'Delete this account']);
        $this->get(route('admin.user.edit', $this->admin))->assertOk()->assertSee('You cannot change your own role')->assertDontSee('Delete this account');
        $this->get(route('admin.user.edit', 999))->assertNotFound();
    }

    /** The form's preview must show exactly the menu the role really gets. */
    public function test_the_preview_matches_the_menu_of_every_role(): void
    {
        $menu = function (User $user) {
            $html = new \DOMDocument();
            $this->actingAs($user);
            @$html->loadHTML(view('admin.partials.header')->render());
            $links = (new \DOMXPath($html))->query('//*[@id="backoffice-menu"]//nav//a');

            return collect(iterator_to_array($links))->map(fn ($link) => $link->getAttribute('href'))->all();
        };

        $pages = $this->actingAs($this->admin)->get(route('admin.user.add'))->viewData('pages');
        $everything = $menu($this->admin);
        $this->assertNotEmpty($everything);

        foreach (array_keys(User::ROLES) as $type) {
            $preview = array_values(array_filter($everything, fn ($url) => in_array($type, $pages[$url] ?? [], true)));

            $this->assertSame($menu(User::factory()->create(['type' => $type])), $preview, "Role $type");
        }
    }

    public function test_sign_in_ignores_email_case_and_says_nothing_about_accounts(): void
    {
        $wrong = $this->post('/login', ['email' => 'ada@example.com', 'password' => 'wrong'])->assertSessionHasErrors('email');
        $unknown = $this->post('/login', ['email' => 'ghost@example.com', 'password' => 'wrong'])->assertSessionHasErrors('email');
        $this->assertSame(__('auth.failed'), session('errors')->first('email'));
        $this->assertSame($wrong->getStatusCode(), $unknown->getStatusCode());

        $this->post('/login', ['email' => 'Ada@Example.com', 'password' => 'password'])->assertRedirect(route('admin.home'));
        $this->assertAuthenticatedAs($this->admin);
    }

    public function test_sign_in_is_throttled_per_account_and_per_visitor(): void
    {
        foreach (range(1, 5) as $try) {
            $this->post('/login', ['email' => 'ada@example.com', 'password' => 'wrong']);
        }

        $this->post('/login', ['email' => 'ADA@example.com', 'password' => 'password']);
        $this->assertGuest();

        foreach (range(1, 14) as $i) {
            $this->post('/login', ['email' => "guess$i@example.com", 'password' => 'wrong'])->assertRedirect();
        }

        $this->post('/login', ['email' => 'other@example.com', 'password' => 'wrong'])->assertTooManyRequests();
    }

    public function test_password_reset_works_and_does_not_reveal_accounts(): void
    {
        Notification::fake();

        $this->post('/password/email', ['email' => 'ghost@example.com'])->assertSessionHasNoErrors();
        $answer = session('status');
        $this->post('/password/email', ['email' => 'ADA@example.com'])->assertSessionHasNoErrors();
        $this->assertNotEmpty($answer);
        $this->assertSame($answer, session('status'));

        $token = null;
        Notification::assertSentTo($this->admin, ResetPassword::class, function ($mail) use (&$token) {
            $token = $mail->token;

            return true;
        });

        $new = ['token' => $token, 'password' => 'new-harbour', 'password_confirmation' => 'new-harbour'];
        $this->post('/password/reset', ['email' => 'ghost@example.com'] + $new)->assertSessionHasErrors('email');
        $unknown = session('errors')->first('email');
        $this->post('/password/reset', ['email' => 'ada@example.com', 'token' => 'wrong'] + $new)->assertSessionHasErrors('email');
        $this->assertSame($unknown, session('errors')->first('email'));

        $this->get("/password/reset/$token?email=ada@example.com")->assertOk();
        $this->post('/password/reset', ['email' => 'Ada@example.com'] + $new)->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('new-harbour', $this->admin->fresh()->password));
        $this->assertAuthenticatedAs($this->admin);
    }

    public function test_public_registration_is_unreachable(): void
    {
        $this->assertFalse(Route::has('register'));
        $this->get('/register')->assertNotFound();
        $this->post('/register', $this->input(['type' => 1]));
        $this->assertSame(1, User::count());
        $this->assertEmpty(collect(Route::getRoutes())->filter(fn ($route) => str_contains($route->getActionName(), 'RegisterController')));
    }

    public function test_the_seeder_makes_one_account_per_role_and_can_run_again(): void
    {
        $this->seed(UsersSeeder::class);
        $this->seed(UsersSeeder::class);

        $seeded = User::where('email', 'like', '%@gmail.com')->get();
        $this->assertEqualsCanonicalizing(array_keys(User::ROLES), $seeded->map(fn ($user) => (int) $user->getRawOriginal('type'))->all());
    }
}
