{{-- wire:poll: new contact-form messages show up without a reload.
     List and reading pane from 1024px; below that one at a time. The open message is drawn as the same
     postcard the customer wrote it on (contact page). --}}
@php
    $focus = 'focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary';
    $filtered = trim($search) !== '' || $filter !== '';
    $stripes = ['#d7263d', '#f2b705', '#1b9e5a', '#1769c2', '#e8590c'];
    // Stored in UTC; the terminal reads Manila time
    $local = fn ($message) => $message->created_at?->timezone('Asia/Manila');
    $when = fn ($message) => $local($message)?->format($local($message)->isToday() ? 'g:i A' : ($local($message)->isCurrentYear() ? 'M j' : 'M j, Y'));
@endphp
<div class="space-y-8" wire:poll.10s>
    <x-bo.page title="Messages" :lede="$counts['unread'] > 0
        ? trans_choice('{1} One message is waiting to be read.|[2,*] :count messages are waiting to be read.', $counts['unread'])
        : 'Postcards from the contact page land here. Everything is read.'" />

    <div class="bo-bar {{ $opened ? 'max-lg:!hidden' : '' }}">
        <label class="relative block w-full sm:w-80">
            <span class="sr-only">Search messages</span>
            <svg class="pointer-events-none absolute left-3.5 top-1/2 size-5 -translate-y-1/2 text-base-content/50" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" /></svg>
            <input type="search" wire:model.live.debounce.300ms="search" maxlength="100" class="input w-full !pl-11" placeholder="Sender, subject or words">
        </label>
        <x-bo.segmented name="filter" aria-label="Which messages" wire:model.live="filter" :options="[
            '' => 'All ' . number_format($counts['']),
            'unread' => 'Unread ' . number_format($counts['unread']),
            'read' => 'Read ' . number_format($counts['read']),
        ]" />
        <span wire:loading.delay wire:target="search,filter" class="loading loading-spinner loading-sm mb-3 text-primary" role="status" aria-label="Loading"></span>
    </div>

    @if ($messages->isEmpty() && ! $opened)
        @if ($filtered)
            <x-bo.empty :title="$filter === 'unread' && trim($search) === '' ? 'Nothing left to read' : 'No messages match'" text="Try other words, or go back to the whole inbox.">
                <button type="button" class="btn btn-outline" wire:click="clearFilters">Show all messages</button>
            </x-bo.empty>
        @else
            <x-bo.empty title="No messages yet" text="When someone writes through the contact page, their message lands here within seconds." />
        @endif
    @else
        <div class="grid items-start gap-6 lg:grid-cols-[minmax(0,22rem)_minmax(0,1fr)] xl:grid-cols-[minmax(0,26rem)_minmax(0,1fr)] xl:gap-8">
            {{-- List --}}
            <section class="{{ $opened ? 'hidden lg:block' : '' }} min-w-0" aria-label="Inbox" x-data x-on:keydown.down.prevent="$focus.within($root).next()" x-on:keydown.up.prevent="$focus.within($root).previous()">
                @if ($messages->isEmpty())
                    <p class="rounded-2xl border-2 border-dashed border-base-300 p-6 text-base-content/70">Nothing else here. <button type="button" class="font-semibold text-base-content underline underline-offset-4 {{ $focus }}" wire:click="clearFilters">Show all messages</button></p>
                @else
                    {{-- Two lines a message, unread ones first --}}
                    <ul class="bo-rows" data-list>
                        @foreach ($messages as $message)
                            <li wire:key="message-{{ $message->id }}">
                                <button type="button" wire:click="open({{ $message->id }})" aria-pressed="{{ $opened?->id === $message->id ? 'true' : 'false' }}" class="bo-row grid-cols-[.625rem_minmax(0,1fr)_auto]">
                                    <span class="row-span-2 size-2.5 rounded-full {{ $message->read ? '' : 'bg-primary' }}" aria-hidden="true"></span>
                                    <span class="truncate {{ $message->read ? 'text-base-content/80' : 'font-bold' }}">@unless ($message->read)<span class="sr-only">Unread: </span>@endunless{{ $message->subject }}</span>
                                    @if (! $message->read && ($days = (int) $message->created_at?->diffInDays()) > 0)
                                        <span class="text-sm font-semibold tabular-nums">Waiting {{ $days }} {{ Str::plural('day', $days) }}</span>
                                    @else
                                        <span class="text-sm tabular-nums text-base-content/60">{{ $when($message) }}</span>
                                    @endif
                                    <span class="col-span-2 col-start-2 truncate text-sm text-base-content/70">{{ $message->email }}</span>
                                </button>
                            </li>
                        @endforeach
                    </ul>
                @endif
                @include('livewire.fleet.pagination', ['paginator' => $messages])
            </section>

            {{-- Reading pane --}}
            <section class="{{ $opened ? '' : 'hidden lg:block' }} bo-beside min-w-0" aria-label="Open message"
                x-data x-init="new ResizeObserver(() => document.documentElement.style.setProperty('--beside', $el.offsetHeight + 'px')).observe($el)">
                @if ($opened)
                    <div class="mb-4 flex flex-wrap items-center justify-between gap-3 {{ $waiting > 0 ? '' : 'lg:hidden' }}">
                    <button type="button" wire:click="close" class="btn btn-outline lg:hidden">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="size-4" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5 8.25 12l7.5-7.5" /></svg>
                        All messages
                    </button>
                    @if ($waiting > 0)
                        <button type="button" wire:click="next" wire:loading.attr="disabled" class="btn btn-outline lg:ml-auto">Next unread, {{ number_format($waiting) }} left</button>
                    @endif
                    </div>

                    {{-- Phones: who and when, then the text, then the buttons. From 1280px the address side of the card sits on the right --}}
                    <article wire:key="reading-{{ $opened->id }}" wire:loading.class="opacity-50" wire:target="open,next"
                        class="grid rounded-3xl border-2 border-base-300 bg-base-100 transition-opacity duration-150 xl:grid-cols-[minmax(0,1fr)_18rem] xl:grid-rows-[1fr_auto]">
                        <div class="flex min-w-0 items-start justify-between gap-4 border-b-2 border-dashed border-base-300 p-5 sm:px-8 xl:col-start-2 xl:border-b-0 xl:border-l-2 xl:p-6">
                            <div class="min-w-0 space-y-4">
                                <div class="min-w-0" x-data="{ copied: false }">
                                    <p class="text-sm font-semibold text-base-content/60">Reply to</p>
                                    <p class="break-words font-semibold">{{ $opened->email }}</p>
                                    <button type="button" class="min-h-11 text-sm font-semibold underline decoration-base-content/30 decoration-2 underline-offset-4 hover:decoration-base-content {{ $focus }}"
                                        x-show="navigator.clipboard" x-on:click="navigator.clipboard.writeText(@js($opened->email)).then(() => { copied = true; setTimeout(() => copied = false, 2000) })">
                                        <span aria-live="polite" x-text="copied ? 'Copied' : 'Copy address'">Copy address</span>
                                    </button>
                                </div>
                                <div>
                                    <p class="text-sm font-semibold text-base-content/60">Received</p>
                                    <p class="font-semibold tabular-nums">{{ $local($opened)?->format('D, M j, g:i A') }}</p>
                                    <p class="text-sm text-base-content/70">{{ $opened->created_at?->diffForHumans() }}</p>
                                </div>
                            </div>
                            {{-- The stamp from the contact page --}}
                            <span class="flex h-16 w-[3.25rem] shrink-0 rotate-3 flex-col border-4 border-dotted border-base-100 outline outline-1 outline-base-300" aria-hidden="true">
                                @foreach ($stripes as $stripe)
                                    <span class="flex-1" style="background:{{ $stripe }}"></span>
                                @endforeach
                            </span>
                        </div>

                        <div class="min-w-0 p-5 sm:p-8 lg:min-h-[20rem] xl:col-start-1 xl:row-span-2 xl:row-start-1 xl:min-h-[28rem]">
                            <h2 class="break-words font-display text-3xl font-extrabold leading-tight tracking-tight">{{ $opened->subject }}</h2>
                            <div class="mt-5 max-w-[65ch] whitespace-pre-line break-words text-lg leading-relaxed">{{ $opened->message }}</div>
                        </div>

                        <div class="grid gap-3 border-t-2 border-dashed border-base-300 p-5 sm:grid-cols-3 sm:px-8 xl:col-start-2 xl:grid-cols-1 xl:border-l-2 xl:border-t-0 xl:p-6">
                            <a class="btn btn-primary" href="{{ $opened->replyLink() }}">Reply by email</a>
                            <button type="button" class="btn btn-outline" wire:click="markUnread" wire:loading.attr="disabled">Mark as unread</button>
                            <button type="button" class="btn btn-outline btn-error" onclick="document.getElementById('delete-message').showModal()">Delete message</button>
                        </div>
                    </article>

                    @if ($bookings->isNotEmpty() || $others->isNotEmpty())
                        <div class="mt-6 grid gap-6 md:grid-cols-2">
                            @if ($bookings->isNotEmpty())
                                <div class="min-w-0">
                                    <h3 class="font-display text-xl font-bold">Their bookings</h3>
                                    <ul class="mt-3 space-y-3">
                                        @foreach ($bookings as $booking)
                                            <li>
                                                <a href="{{ route('admin.booking', ['search' => $booking->reference_number]) }}" class="block rounded-2xl border-2 border-base-300 bg-base-100 p-4 transition duration-150 ease-out hover:-translate-y-0.5 hover:border-base-content/50 active:scale-[.98] motion-reduce:transition-none {{ $focus }}">
                                                    <span class="flex items-center justify-between gap-3">
                                                        <span class="truncate font-display text-lg font-bold">{{ $booking->schedule?->departure_port }} to {{ $booking->schedule?->arrival_port }}</span>
                                                        @include('admin.components.status', ['status' => $booking->status])
                                                    </span>
                                                    <span class="mt-0.5 block truncate text-sm tabular-nums text-base-content/70">{{ $booking->schedule?->departsAt()->format('M j, g:i A') }}, {{ $booking->reference_number }}</span>
                                                    @if (strcasecmp((string) $booking->contactPerson?->email, $opened->email) !== 0)
                                                        <span class="mt-1 block text-sm font-semibold">Named in the message, but booked with another email. Check who is asking.</span>
                                                    @endif
                                                </a>
                                            </li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endif
                            @if ($others->isNotEmpty())
                                <div class="min-w-0">
                                    <h3 class="font-display text-xl font-bold">Other messages from them</h3>
                                    <ul class="mt-3 space-y-3">
                                        @foreach ($others as $other)
                                            <li wire:key="other-{{ $other->id }}">
                                                <button type="button" wire:click="open({{ $other->id }})" class="block w-full rounded-2xl border-2 border-base-300 bg-base-100 p-4 text-left transition duration-150 ease-out hover:-translate-y-0.5 hover:border-base-content/50 active:scale-[.98] motion-reduce:transition-none {{ $focus }}">
                                                    <span class="block truncate font-display text-lg font-bold">{{ $other->subject }}</span>
                                                    <span class="mt-0.5 block text-sm tabular-nums text-base-content/70">{{ $when($other) }}{{ $other->read ? '' : ', not read yet' }}</span>
                                                </button>
                                            </li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endif
                        </div>
                    @endif
                @else
                    <div class="grid min-h-[26rem] place-content-center gap-1 rounded-3xl border-2 border-dashed border-base-300 px-6 py-14 text-center">
                        <p class="font-display text-2xl font-bold">Pick a message to read it</p>
                        <p class="text-base-content/70">Opening one marks it as read.</p>
                        @if ($waiting > 0)
                            <button type="button" wire:click="next" wire:loading.attr="disabled" class="btn btn-outline mx-auto mt-4">Open the newest unread</button>
                        @endif
                    </div>
                @endif
            </section>
        </div>
    @endif

    <x-bo.dialog id="delete-message" title="Delete this message?">
        <p class="text-base-content/70">It leaves the inbox for everyone and cannot be brought back.</p>
        <div class="modal-action">
            <button type="button" class="btn btn-outline" onclick="this.closest('dialog').close()">Keep it</button>
            <button type="button" class="btn btn-outline btn-error" wire:click="delete" onclick="this.closest('dialog').close()">Delete message</button>
        </div>
    </x-bo.dialog>
</div>
