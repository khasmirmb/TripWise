<?php

namespace App\Livewire\Concerns;

use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Url;
use Livewire\WithPagination;

/**
 * Shared by the back-office list components: access check, pagination, page reset on filter change.
 * List with $this->paged($query) and draw the pages with livewire.fleet.pagination.
 */
trait BackOfficeTable
{
    use BackOfficeScope, WithPagination;

    public static array $rowChoices = [20, 50, 100];

    /** Rows per page: one choice for every list, kept while the person is signed in. */
    public int $rows = 20;

    public function mountBackOfficeTable(): void
    {
        $this->rows = session('rows', $this->rows);
    }

    /** A filter goes back to page 1; opening a row or a dialog does not. What the address keeps is a filter. */
    public function updatedBackOfficeTable(string $name): void
    {
        $property = strtok($name, '.');

        if ($property === 'rows') {
            // The number comes from the browser: nobody asks for 100,000 rows at once
            $this->rows = in_array($this->rows, self::$rowChoices, true) ? $this->rows : 20;
            session(['rows' => $this->rows]);
            $this->resetPage();
        } elseif (property_exists($this, $property) && (new \ReflectionProperty($this, $property))->getAttributes(Url::class)) {
            $this->resetPage();
        }
    }

    /** One page of the list. Past its end (rows were deleted, or an old link) it is the last page, never an empty one. */
    protected function paged($query): LengthAwarePaginator
    {
        $list = $query->paginate($this->rows);

        if ($list->isEmpty() && $list->currentPage() > 1) {
            $this->setPage($list->lastPage());
            $list = $query->paginate($this->rows);
        }

        return $list;
    }

    /** Search words (max 5) so "juan cruz" matches first + last name columns. */
    protected function words(string $search): array
    {
        return array_slice(preg_split('/\s+/', mb_substr($search, 0, 100), -1, PREG_SPLIT_NO_EMPTY), 0, 5);
    }
}
