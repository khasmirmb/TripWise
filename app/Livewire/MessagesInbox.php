<?php

namespace App\Livewire;

use App\Livewire\Concerns\BackOfficeTable;
use App\Models\Message;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

class MessagesInbox extends Component
{
    use BackOfficeTable;

    #[Url]
    public string $search = '';

    #[Url]
    public string $filter = ''; // '' = all, 'unread'

    #[Locked]
    public ?int $openId = null;

    protected function scopes(): array
    {
        return ['admin'];
    }

    public function open(int $id): void
    {
        Message::whereKey($id)->update(['read' => true]);
        $this->openId = $id;
    }

    public function delete(int $id): void
    {
        Message::whereKey($id)->delete();

        if ($this->openId === $id) {
            $this->openId = null;
        }
    }

    // Phones show one pane at a time: this goes back to the list
    public function close(): void
    {
        $this->openId = null;
    }

    public function render()
    {
        $query = Message::query()->when($this->filter === 'unread', fn ($q) => $q->where('read', false));

        foreach ($this->words($this->search) as $word) {
            $query->where(fn ($q) => $q
                ->where('email', 'like', "%$word%")
                ->orWhere('subject', 'like', "%$word%")
                ->orWhere('message', 'like', "%$word%"));
        }

        return view('livewire.messages-inbox', [
            'messages' => $query->latest()->latest('id')->paginate(10),
            'unread' => Message::where('read', false)->count(),
            'opened' => $this->openId ? Message::find($this->openId) : null,
        ]);
    }
}
