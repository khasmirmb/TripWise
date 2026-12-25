<?php

namespace Tests\Feature;

use Tests\TestCase;

class BirthdayFieldTest extends TestCase
{
    private const FIELD = '<x-birthday name="birthday1" value="1993-04-05" travel="2027-01-10" autofill required class="sm:col-span-3" />';

    public function test_it_posts_the_same_field_and_shows_the_given_value(): void
    {
        $this->withViewErrors([])->blade(self::FIELD)
            ->assertSee('type="date" name="birthday1" value="1993-04-05"', false)
            ->assertSee('data-travel="2027-01-10"', false)
            ->assertSee('autocomplete="bday-month"', false)
            ->assertSee('sm:col-span-3', false)
            ->assertDontSee(' data-invalid ', false)
            ->assertDontSee('<select', false);
    }

    public function test_old_input_wins_and_the_error_is_shown(): void
    {
        $this->app['request']->setLaravelSession($session = $this->app['session.store']);
        $session->flashInput(['birthday1' => '2001-12-31']);

        $this->withViewErrors(['birthday1' => 'The date of birth is not right.'])->blade(self::FIELD)
            ->assertSee('value="2001-12-31"', false)
            ->assertDontSee('value="1993-04-05"', false)
            ->assertSee(' data-invalid ', false)
            ->assertSee('The date of birth is not right.');
    }

    public function test_in_livewire_it_carries_the_property_and_its_error(): void
    {
        $desk = new class extends \Livewire\Component
        {
            public array $party = [['birthday' => '1993-04-05']];

            public function check(): void
            {
                $this->validate(['party.0.birthday' => 'date_format:Y']);
            }

            public function render(): string
            {
                return '<div><x-birthday name="party.0.birthday" wire:model="party.0.birthday" /></div>';
            }
        };

        \Livewire\Livewire::test($desk::class)
            ->assertSeeHtml('value="1993-04-05"')
            ->assertSeeHtml('wire:model="party.0.birthday"')
            ->assertSeeHtml('x-effect="tripBirthday($el, $wire.$get(\'party.0.birthday\'))"')
            ->call('check')
            ->assertSeeHtml(' data-invalid ');
    }

    public function test_the_script_is_there_once_and_junk_is_left_out(): void
    {
        $this->app['request']->setLaravelSession($session = $this->app['session.store']);
        $session->flashInput(['birthday1' => ['junk']]);

        $html = (string) $this->withViewErrors([])->blade(self::FIELD . '<x-birthday name="birthday2" />');

        $this->assertSame(1, substr_count($html, 'window.tripBirthday ='));
        $this->assertSame(2, substr_count($html, 'tripBirthday(document.currentScript'));
        $this->assertStringContainsString('name="birthday1" value=""', $html);
    }
}
