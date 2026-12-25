<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Livewire\Component;
use Livewire\Livewire;
use Tests\TestCase;

/** The shared back-office controls (resources/views/components/bo) in plain forms and in Livewire. */
class BackOfficeComponentsTest extends TestCase
{
    use RefreshDatabase; // every view shares the social links

    /** Renders a snippet as a page would, with the old input and the errors of a rejected form. */
    private function render(string $blade, array $data = [], array $old = [], array $errors = []): string
    {
        Route::middleware('web')->get('/bo-test', fn () => Blade::render($blade, $data));

        return $this->withSession([
            '_old_input' => $old,
            'errors' => (new ViewErrorBag)->put('default', new MessageBag($errors)),
        ])->get('/bo-test')->assertOk()->getContent();
    }

    /** The one tag that carries name="$name". */
    private function field(string $html, string $name): string
    {
        $this->assertSame(1, preg_match_all('~<(?:input|select)\b[^>]*\bname="' . preg_quote($name, '~') . '"[^>]*>~', $html, $tags), "One field named $name");

        return $tags[0][0];
    }

    public function test_select_posts_a_real_field_and_shows_the_chosen_option(): void
    {
        $html = $this->render('<x-bo.select name="ferry" label="Ferry" hint="Only free ferries" :options="$options" :value="7" placeholder="Choose a ferry" required x-model="ferry" class="sm:col-span-2" />', [
            'options' => [7 => ['label' => 'MV Anata', 'hint' => '64 seats', 'image' => '/ferries/anata.jpg'], 9 => 'MV <b>Two</b>'],
        ]);

        $field = $this->field($html, 'ferry');
        $this->assertStringContainsString('required', $field);
        $this->assertStringContainsString('x-model="ferry"', $field);
        $this->assertStringNotContainsString('sm:col-span-2', $field); // layout classes belong to the wrapper
        $this->assertStringContainsString('sm:col-span-2', $html);
        $this->assertMatchesRegularExpression('~<option value="7" selected[^>]*data-hint="64 seats" data-image="/ferries/anata.jpg">MV Anata</option>~', $html);
        $this->assertStringContainsString('<option value="">Choose a ferry</option>', $html);
        $this->assertStringContainsString('MV &lt;b&gt;Two&lt;/b&gt;', $html);
        $this->assertStringContainsString('Only free ferries', $html);
        $this->assertStringContainsString('role="combobox"', $html);
    }

    public function test_a_rejected_form_gets_its_input_and_errors_back(): void
    {
        $html = $this->render('
            <x-bo.select name="ferry" :options="[7 => \'Anata\', 9 => \'Two\']" :value="7" />
            <x-bo.date name="day" value="2026-01-01" />
            <x-bo.time name="hour" value="08:00:00" />
            <x-bo.number name="seats" :value="10" />
            <x-bo.segmented name="kind" :options="[\'a\' => \'A\', \'b\' => \'B\']" value="a" />
            <x-bo.photo name="image" />
        ', old: ['ferry' => '9', 'day' => '2026-12-26', 'hour' => '20:15', 'seats' => '99', 'kind' => 'b'], errors: [
            'ferry' => 'Bad ferry', 'day' => 'Bad day', 'hour' => 'Bad hour', 'seats' => 'Bad seats', 'kind' => 'Bad kind', 'image' => 'Bad image',
        ]);

        $this->assertMatchesRegularExpression('~<option value="9" selected~', $html);
        $this->assertDoesNotMatchRegularExpression('~<option value="7" selected~', $html);
        $this->assertStringContainsString('value="2026-12-26"', $this->field($html, 'day'));
        $this->assertStringContainsString('Sat, Dec 26, 2026', $html);
        $this->assertStringContainsString('value="20:15"', $this->field($html, 'hour'));
        $this->assertStringContainsString('8:15 PM', $html);
        $this->assertStringContainsString('value="99"', $this->field($html, 'seats'));
        $this->assertMatchesRegularExpression('~value="b" checked~', $html);

        foreach (['ferry', 'day', 'hour', 'seats', 'kind', 'image'] as $name) {
            $this->assertStringContainsString("Bad $name", $html);
        }
        foreach (['ferry', 'day', 'hour', 'seats', 'image'] as $name) {
            $this->assertStringContainsString('aria-invalid="true"', $this->field($html, $name));
        }
    }

    public function test_rows_of_an_array_name_keep_their_own_value_and_error(): void
    {
        $html = $this->render('
            <x-bo.select name="type[]" :options="[\'Aircon\' => \'Aircon\', \'Economy\' => \'Economy\']" value="Economy" error="type.1" />
            <x-bo.number name="price[]" prefix="₱" value="350.50" error="price.0" />
        ', old: ['type' => ['Aircon'], 'price' => ['1']], errors: ['type.1' => 'Listed twice']);

        $this->assertMatchesRegularExpression('~<option value="Economy" selected~', $html);
        $this->assertStringContainsString('value="350.50"', $this->field($html, 'price[]'));
        $this->assertStringContainsString('step="0.01"', $this->field($html, 'price[]'));
        $this->assertStringContainsString('Listed twice', $html);
        $this->assertStringNotContainsString('aria-invalid', $this->field($html, 'price[]'));
    }

    public function test_date_and_time_accept_what_the_database_and_carbon_give(): void
    {
        $html = $this->render('<x-bo.date name="day" :value="$day" :min="$day" max="2027-01-31 00:00:00" required /><x-bo.time name="hour" value="13:07:00" /><x-bo.date name="junk" value="not a date" />', [
            'day' => \Carbon\Carbon::parse('2026-12-26 15:00'),
        ]);

        $day = $this->field($html, 'day');
        foreach (['type="date"', 'value="2026-12-26"', 'min="2026-12-26"', 'max="2027-01-31"', 'required'] as $part) {
            $this->assertStringContainsString($part, $day);
        }
        $this->assertStringContainsString('value="13:07"', $this->field($html, 'hour'));
        $this->assertStringContainsString('value=""', $this->field($html, 'junk'));
    }

    public function test_photo_needs_no_new_file_when_one_is_saved(): void
    {
        $html = $this->render('<x-bo.photo name="a" required accept=".jpg,.png" /><x-bo.photo name="b" required current="/ferries/anata.jpg" />');

        $this->assertStringContainsString('type="file"', $this->field($html, 'a'));
        $this->assertMatchesRegularExpression('~ required~', $this->field($html, 'a'));
        $this->assertDoesNotMatchRegularExpression('~ required~', $this->field($html, 'b'));
        $this->assertStringContainsString('src="/ferries/anata.jpg"', $html);
        $this->assertStringContainsString('JPG or PNG, up to', $html);
    }

    public function test_layout_pieces(): void
    {
        $html = $this->render('
            <x-bo.page title="Bookings" lede="Every ticket."><x-slot:actions><a href="/add">Add booking</a></x-slot:actions></x-bo.page>
            <x-bo.panel title="Fares" hint="One per class.">Rows</x-bo.panel>
            <x-bo.empty title="No sailings" text="Add one."><a href="/new">Add a sailing</a></x-bo.empty>
            <x-bo.dialog id="edit-port" title="Edit port">Form</x-bo.dialog>
        ');

        foreach (['Bookings</h1>', 'Every ticket.', 'Add booking', 'Fares</h2>', 'One per class.', 'No sailings', 'Add a sailing', '<dialog id="edit-port"', 'Edit port</h2>'] as $part) {
            $this->assertStringContainsString($part, $html);
        }
    }

    public function test_status_says_cancelled_and_knows_the_refund_states(): void
    {
        $pill = fn (string $status) => view('admin.components.status', ['status' => $status])->render();

        $this->assertStringContainsString('Cancelled', $pill('Canceled'));
        $this->assertStringContainsString('bg-warning', $pill('Refund due'));
        $this->assertStringNotContainsString('bg-error', $pill('Refunded'));
    }

    public function test_the_behaviour_is_loaded_once_on_a_page_without_livewire(): void
    {
        $html = $this->render('<html><head></head><body><x-bo.date name="a" /><x-bo.date name="b" /><x-bo.dialog id="c" title="C"></x-bo.dialog></body></html>');

        $this->assertSame(1, substr_count($html, "Alpine.data('boField'"));
        $this->assertStringContainsString('livewire', $html);
    }

    public function test_livewire_shows_the_property_and_follows_the_server(): void
    {
        Livewire::test(BoControlsProbe::class)
            ->assertSeeHtml('<option value="1" selected')
            ->assertSee('8:30 AM')
            ->assertSee('Sat, Dec 26, 2026')
            ->call('change')
            ->assertSeeHtml('<option value="3" selected')
            ->assertDontSeeHtml('<option value="1"')
            ->assertSeeHtml('value="2027-02-03"')
            ->assertSeeHtml('value="b" checked')
            ->call('check')
            ->assertHasErrors('form.ferry')
            ->assertSee('Pick another ferry');
    }
}

class BoControlsProbe extends Component
{
    public array $form = ['ferry' => 1, 'day' => '2026-12-26', 'hour' => '08:30', 'seats' => 4, 'kind' => 'a'];

    public array $ferries = [1 => 'One', 2 => 'Two'];

    public function change(): void
    {
        $this->ferries = [3 => 'Three', 4 => 'Four'];
        $this->form = ['ferry' => 3, 'day' => '2027-02-03', 'hour' => '20:15', 'seats' => 9, 'kind' => 'b'];
    }

    public function check(): void
    {
        $this->addError('form.ferry', 'Pick another ferry');
    }

    public function render(): string
    {
        return <<<'BLADE'
            <div>
                <x-bo.select name="ferry" label="Ferry" :options="$ferries" wire:model.live="form.ferry" />
                <x-bo.date name="day" label="Day" wire:model="form.day" />
                <x-bo.time name="hour" label="Hour" wire:model="form.hour" />
                <x-bo.number name="seats" label="Seats" wire:model="form.seats" />
                <x-bo.segmented name="kind" label="Kind" :options="['a' => 'A', 'b' => 'B']" wire:model.live="form.kind" />
                <x-bo.photo name="photo" label="Photo" />
            </div>
        BLADE;
    }
}
