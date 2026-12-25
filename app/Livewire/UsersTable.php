<?php

namespace App\Livewire;

use App\Livewire\Concerns\BackOfficeTable;
use App\Models\User;
use Livewire\Attributes\Url;
use Livewire\Component;

/** The team: people grouped by job, and what each job can do. */
class UsersTable extends Component
{
    use BackOfficeTable;

    #[Url(except: '')]
    public string $search = '';

    /** A key of User::ROLES (users.type), or '' for every role. */
    #[Url(except: '')]
    public string $role = '';

    protected function ability(): string
    {
        return 'users';
    }

    public function clear(): void
    {
        $this->reset('search', 'role');
        $this->resetPage();
    }

    public function render()
    {
        $query = User::query();

        foreach ($this->words($this->search) as $word) {
            $query->where(fn ($q) => $q
                ->where('firstname', 'like', "%$word%")
                ->orWhere('lastname', 'like', "%$word%")
                ->orWhere('phone_number', 'like', "%$word%")
                ->orWhere('email', 'like', "%$word%"));
        }

        $counts = $query->clone()->toBase()->selectRaw('type, count(*) as people')->groupBy('type')->pluck('people', 'type');

        $picked = isset(User::ROLES[$this->role]) ? (int) $this->role : null;

        // Administrators first, then the order of User::ROLES
        $users = $this->paged($query->when($picked !== null, fn ($q) => $q->where('type', $picked))
            ->orderByRaw('type = 1 desc')->orderBy('type')->orderBy('firstname')->orderBy('lastname')->orderBy('id'));

        $groups = $users->getCollection()->toBase()->groupBy('type');

        return view('livewire.users-table', [
            'counts' => $counts,
            'users' => $users,
            'picked' => $picked,
            // A picked job is shown even when nobody has it
            'groups' => $groups->isEmpty() && $picked !== null && $this->search === '' ? collect([$picked => collect()]) : $groups,
        ]);
    }
}
