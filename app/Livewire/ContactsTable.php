<?php

namespace App\Livewire;

use App\Livewire\Concerns\BackOfficeTable;
use App\Models\ContactPerson;
use Livewire\Attributes\Url;
use Livewire\Component;

class ContactsTable extends Component
{
    use BackOfficeTable;

    #[Url]
    public string $search = '';

    public function render()
    {
        $query = ContactPerson::withCount('bookings');

        foreach ($this->words($this->search) as $word) {
            $query->where(fn ($q) => $q
                ->where('name', 'like', "%$word%")
                ->orWhere('email', 'like', "%$word%")
                ->orWhere('phone', 'like', "%$word%")
                ->orWhere('address', 'like', "%$word%"));
        }

        return view('livewire.contacts-table', [
            'contacts' => $query->latest()->latest('id')->paginate(10),
        ]);
    }
}
