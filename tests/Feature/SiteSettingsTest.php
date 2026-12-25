<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Services\PaymentGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SiteSettingsTest extends TestCase
{
    use RefreshDatabase;

    private function user(int $type = 1): User
    {
        return User::factory()->create(['type' => $type]);
    }

    /** What the form of a tab sends when nothing was changed; null leaves a field out. */
    private function form(string $tab, array $changes = []): array
    {
        $values = array_map(fn ($field) => $field['type'] === 'photo' ? null : $field['default'], config("site.tabs.$tab.fields"));

        return array_filter($changes + $values, fn ($value) => $value !== null);
    }

    private function picture(): UploadedFile
    {
        // A copy, because saving moves the file away
        $path = tempnam(sys_get_temp_dir(), 'site');
        copy(public_path('images/bg-booking.jpg'), $path);

        return new UploadedFile($path, '../../evil.php.jpg', 'image/jpeg', null, true);
    }

    public function test_every_field_has_a_working_default_and_a_unique_key(): void
    {
        $keys = [];

        foreach (config('site.tabs') as $tab) {
            foreach ($tab['fields'] as $key => $field) {
                $this->assertNotContains($key, $keys, "$key is defined twice");
                $keys[] = $key;
                $this->assertNotNull(Setting::get($key));

                if ($field['type'] === 'photo') {
                    $this->assertFileExists(public_path($field['default']));
                }
            }
        }
    }

    public function test_only_people_with_the_settings_ability_can_save(): void
    {
        $this->post(route('admin.settings.save', 'home'), $this->form('home'))->assertRedirect(route('login'));
        $this->actingAs($this->user(2))->post(route('admin.settings.save', 'home'), $this->form('home'))->assertForbidden();
        $this->assertSame(0, Setting::count());
    }

    public function test_saved_values_are_used_and_can_go_back_to_the_original(): void
    {
        $this->actingAs($this->user());

        $this->post(route('admin.settings.save', 'home'), $this->form('home', ['hero_title' => 'Cross the strait', 'show_steps' => null]))
            ->assertSessionHasNoErrors()->assertRedirect(route('admin.settings', 'home'));
        $this->assertSame('Cross the strait', Setting::get('hero_title'));
        $this->assertFalse(Setting::get('show_steps'));

        $this->post(route('admin.settings.save', 'home'), $this->form('home', ['reset' => ['hero_title']]))->assertSessionHasNoErrors();
        $this->assertSame(Setting::field('hero_title')['default'], Setting::get('hero_title'));
    }

    public function test_charges_and_the_name_reach_the_code_that_reads_config(): void
    {
        $this->actingAs($this->user());

        $this->post(route('admin.settings.save', 'payments'), $this->form('payments', ['charge_gcash' => '4']))->assertSessionHasNoErrors();
        $this->assertSame(40.0, PaymentGateway::serviceCharge(1000, 'gcash'));

        $this->post(route('admin.settings.save', 'brand'), $this->form('brand', ['site_name' => 'Strait Lines']))->assertSessionHasNoErrors();
        $this->assertSame('Strait Lines', config('app.name'));
    }

    public function test_bad_values_are_refused_and_nothing_is_saved(): void
    {
        $this->actingAs($this->user());

        $this->post(route('admin.settings.save', 'notice'), $this->form('notice', ['notice_link' => 'javascript:alert(1)']))->assertSessionHasErrors('notice_link');
        $this->post(route('admin.settings.save', 'booking'), $this->form('booking', ['hold_online_minutes' => 0]))->assertSessionHasErrors('hold_online_minutes');
        $this->post(route('admin.settings.save', 'discounts'), $this->form('discounts', ['discount_pwd' => 120]))->assertSessionHasErrors('discount_pwd');
        $this->post(route('admin.settings.save', 'payments'), array_filter($this->form('payments'), fn ($key) => ! str_starts_with($key, 'pay_'), ARRAY_FILTER_USE_KEY))->assertSessionHasErrors('pay_counter');
        $this->post('/admin/settings/nothing/save')->assertNotFound();
        $this->assertSame(0, Setting::count());
    }

    public function test_a_photo_is_replaced_and_only_our_own_upload_is_deleted(): void
    {
        $this->actingAs($this->user());
        $save = fn (array $data) => $this->post(route('admin.settings.save', 'photos'), $data);
        $saved = [];

        try {
            $save(['contact_photo' => $this->picture()])->assertSessionHasNoErrors();
            $saved[] = Setting::get('contact_photo');
            $this->assertMatchesRegularExpression('#^uploads/site/contact_photo-\w{16}\.jpg$#', $saved[0]);
            $this->assertFileExists(public_path($saved[0]));

            $save(['contact_photo' => $this->picture()])->assertSessionHasNoErrors();
            $saved[] = Setting::get('contact_photo');
            $this->assertFileDoesNotExist(public_path($saved[0]));

            $save(['reset' => ['contact_photo']])->assertSessionHasNoErrors();
            $this->assertSame('images/bg-booking.jpg', Setting::get('contact_photo'));
            $this->assertFileDoesNotExist(public_path($saved[1]));
            $this->assertFileExists(public_path('images/bg-booking.jpg'));

            $save(['contact_photo' => UploadedFile::fake()->createWithContent('photo.jpg', '<?php echo 1;')])->assertSessionHasErrors('contact_photo');
        } finally {
            // Only uploads: after a failure the list can hold the picture that ships with the site
            File::delete(array_map('public_path', array_filter($saved, fn ($path) => str_starts_with($path, Setting::UPLOADS . '/'))));
        }
    }

    public function test_before_the_table_is_migrated_the_site_shows_the_defaults(): void
    {
        Schema::drop('settings');
        app()->forgetInstance('site-settings');

        $this->assertSame('images/place2.jpg', Setting::get('hero_photo'));
        $this->actingAs($this->user())->from(route('admin.settings', 'home'))
            ->post(route('admin.settings.save', 'home'), $this->form('home'))
            ->assertRedirect(route('admin.settings', 'home'))->assertSessionHas('error');
    }
}
