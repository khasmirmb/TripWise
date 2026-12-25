<?php

namespace App\Livewire\Concerns;

use Illuminate\Support\Facades\Gate;

/** For every back-office component: only a signed-in user whose role has `ability()` may mount or call it. */
trait BackOfficeScope
{
    /** A key of User::ABILITIES, or 'office' for anyone who works here. */
    abstract protected function ability(): string;

    // Livewire runs this after mount() and after every hydrate, so the first render and every action/poll is authorised
    public function bootedBackOfficeScope(): void
    {
        abort_unless(Gate::allows($this->ability()), 403);
    }
}
