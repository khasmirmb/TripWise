<?php

namespace App\Livewire;

use App\Livewire\Concerns\BackOfficeTable;
use App\Models\Booking;
use App\Models\Message;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

class MessagesInbox extends Component
{
    use BackOfficeTable;

    #[Url]
    public string $search = '';

    #[Url]
    public string $filter = ''; // '' = all, 'unread', 'read'

    #[Locked]
    public ?int $openId = null;

    // The open message was unread: it keeps its place among the unread ones while it is being read
    #[Locked]
    public bool $fresh = false;

    protected function ability(): string
    {
        return 'messages';
    }

    public function open(int $id): void
    {
        $message = Message::findOrFail($id);

        $this->fresh = ! $message->read;
        $this->openId = $id;

        $message->update(['read' => true]);
    }

    // These two act on the open message, so the browser never names the one to change
    public function markUnread(): void
    {
        Message::whereKey($this->openId)->update(['read' => false]);
        $this->close();
    }

    public function delete(): void
    {
        Message::whereKey($this->openId)->delete();
        $this->close();
    }

    // Only on request: opening a message marks it read
    public function next(): void
    {
        if ($id = Message::where('read', false)->latest()->latest('id')->value('id')) {
            $this->open($id);
        }
    }

    /** Bookings whose reference is written in the message, then those made with the sender's address. */
    private function bookingsOf(Message $message): Collection
    {
        preg_match_all('/\b[A-Za-z0-9]{4}-[A-Za-z0-9]{11}\b/', "$message->subject $message->message", $references);

        $bookings = Booking::with('schedule', 'contactPerson')->latest();

        return (clone $bookings)->whereIn('reference_number', array_slice($references[0], 0, 5))->get()
            ->concat($bookings->whereRelation('contactPerson', 'email', $message->email)->limit(3)->get())
            ->unique('id')->take(4);
    }

    // Phones show one pane at a time: this goes back to the list
    public function close(): void
    {
        $this->reset('openId', 'fresh');
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'filter');
        $this->resetPage();
    }

    public function render()
    {
        $query = Message::query();

        foreach ($this->words($this->search) as $word) {
            $query->where(fn ($q) => $q
                ->where('email', 'like', "%$word%")
                ->orWhere('subject', 'like', "%$word%")
                ->orWhere('message', 'like', "%$word%"));
        }

        // The filters count what the search found
        $unread = (clone $query)->where('read', false)->count();
        $counts = ['' => (clone $query)->count(), 'unread' => $unread];
        $counts['read'] = $counts[''] - $unread;

        $held = $this->fresh ? $this->openId : 0;

        if ($this->filter === 'unread') {
            $query->where(fn ($q) => $q->where('read', false)->orWhere('id', $held));
        } elseif ($this->filter === 'read') {
            $query->where('read', true);
        }

        $opened = $this->openId ? Message::find($this->openId) : null;

        return view('livewire.messages-inbox', [
            'messages' => $this->paged($query
                ->orderByRaw('case when messages.read = 0 or messages.id = ? then 0 else 1 end', [$held])
                ->latest()->latest('id')),
            'counts' => $counts,
            'opened' => $opened,
            // What the desk already knows about this address
            'others' => $opened
                ? Message::where('email', $opened->email)->where('id', '!=', $opened->id)->latest()->limit(3)->get()
                : collect(),
            'bookings' => $opened && auth()->user()->can('bookings') ? $this->bookingsOf($opened) : collect(),
            'waiting' => Message::where('read', false)->count(),
        ]);
    }
}
