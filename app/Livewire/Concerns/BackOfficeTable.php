<?php

namespace App\Livewire\Concerns;

use Livewire\Attributes\Locked;
use Livewire\WithPagination;

/**
 * Shared by the back-office list components: role check, pagination, page reset on filter change.
 */
trait BackOfficeTable
{
    use WithPagination;

    #[Locked]
    public string $scope = 'admin';

    // Livewire runs this after mount() and after every hydrate, so the first render and every action/poll is authorised
    public function bootedBackOfficeTable(): void
    {
        abort_unless(in_array($this->scope, $this->scopes(), true) && auth()->user()?->type === $this->scope, 403);
    }

    /** Roles that may use the component; admin-only components override this. */
    protected function scopes(): array
    {
        return ['admin', 'staff'];
    }

    public function updatedBackOfficeTable(string $name): void
    {
        if (! str_starts_with($name, 'paginators')) {
            $this->resetPage();
        }
    }

    /** Search words (max 5) so "juan cruz" matches first + last name columns. */
    protected function words(string $search): array
    {
        return array_slice(preg_split('/\s+/', mb_substr($search, 0, 100), -1, PREG_SPLIT_NO_EMPTY), 0, 5);
    }
}
