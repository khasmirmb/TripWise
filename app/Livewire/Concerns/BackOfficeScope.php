<?php

namespace App\Livewire\Concerns;

use Livewire\Attributes\Locked;

/**
 * For components shared by the admin and staff back office: `scope` says which side embeds
 * the component, and only a signed-in user of that same role may mount it or call it.
 */
trait BackOfficeScope
{
    #[Locked]
    public string $scope = '';

    // Livewire runs this after mount() and after every hydrate, so the first render and every action/poll is authorised
    public function bootedBackOfficeScope(): void
    {
        abort_unless(
            in_array($this->scope, ['admin', 'staff'], true) && auth()->user()?->type === $this->scope,
            403
        );
    }
}
