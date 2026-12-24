<?php

namespace App\Livewire;

use App\Livewire\Concerns\BackOfficeTable;
use App\Models\User;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

class UsersTable extends Component
{
    use BackOfficeTable;

    #[Locked]
    public string $role = 'staff';

    #[Url]
    public string $search = '';

    protected function scopes(): array
    {
        return ['admin'];
    }

    public function render()
    {
        // users.type: 0 = staff, 1 = admin (the model accessor exposes it as 'staff' / 'admin')
        $query = User::where('type', $this->role === 'admin' ? 1 : 0);

        foreach ($this->words($this->search) as $word) {
            $query->where(fn ($q) => $q
                ->where('firstname', 'like', "%$word%")
                ->orWhere('lastname', 'like', "%$word%")
                ->orWhere('phone_number', 'like', "%$word%")
                ->orWhere('email', 'like', "%$word%"));
        }

        return view('livewire.users-table', [
            'users' => $query->orderByDesc('id')->paginate(10),
        ]);
    }
}
