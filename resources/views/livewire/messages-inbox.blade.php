{{-- wire:poll: new contact-form messages show up without a reload.
     Two panes from 1024px (list + reading pane); below that one pane at a time. --}}
@php
    $filtered = $search !== '' || $filter === 'unread';
@endphp
<div class="space-y-6" wire:poll.10s>
    <div>
        <h1 class="font-display text-3xl font-bold tracking-tight">Messages</h1>
        <p class="mt-1 text-base-content/60">
            Sent from the contact form on the public site.
            @if ($unread > 0)
                <span class="font-semibold text-base-content">{{ number_format($unread) }} unread.</span>
            @else
                Everything is read.
            @endif
        </p>
    </div>

    <section class="grid overflow-hidden rounded-2xl border border-base-300 bg-base-100 lg:h-[calc(100vh-15rem)] lg:min-h-[32rem] lg:grid-cols-[minmax(0,24rem)_minmax(0,1fr)]" aria-label="Inbox">
        {{-- List --}}
        <div class="{{ $opened ? 'hidden lg:flex' : 'flex' }} min-h-0 flex-col lg:border-r lg:border-base-300">
            <div class="flex flex-wrap items-center gap-3 border-b border-base-300 p-4">
                @include('admin.components.search', ['placeholder' => 'Sender, subject or message'])
                <div class="bo-seg" role="group" aria-label="Filter messages">
                    <button type="button" wire:click="$set('filter', '')" aria-pressed="{{ $filter === 'unread' ? 'false' : 'true' }}">All</button>
                    <button type="button" wire:click="$set('filter', 'unread')" aria-pressed="{{ $filter === 'unread' ? 'true' : 'false' }}">
                        Unread
                        @if ($unread > 0)
                            <span class="grid h-5 min-w-5 place-items-center rounded-full bg-accent px-1.5 text-xs font-bold tabular-nums text-accent-content">{{ $unread > 99 ? '99+' : $unread }}</span>
                        @endif
                    </button>
                </div>
                <span wire:loading wire:target="search,filter" class="loading loading-spinner loading-sm text-primary" role="status" aria-label="Loading"></span>
            </div>

            @if ($messages->isEmpty())
                <div class="flex flex-1 items-center justify-center">
                    @if ($filtered)
                        @include('admin.components.empty', ['title' => $filter === 'unread' && $search === '' ? 'Nothing unread' : 'No messages match', 'text' => 'Show all messages or try another search.', 'action' => 'Show all messages', 'click' => "\$set('filter', ''); \$set('search', '')"])
                    @else
                        @include('admin.components.empty', ['title' => 'No messages yet', 'text' => 'When someone writes through the contact form, the message lands here within seconds.', 'icon' => 'M21.75 6.75v10.5a2.25 2.25 0 0 1-2.25 2.25h-15a2.25 2.25 0 0 1-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0 0 19.5 4.5h-15a2.25 2.25 0 0 0-2.25 2.25m19.5 0v.243a2.25 2.25 0 0 1-1.07 1.916l-7.5 4.615a2.25 2.25 0 0 1-2.36 0L3.32 8.91a2.25 2.25 0 0 1-1.07-1.916V6.75'])
                    @endif
                </div>
            @else
                <ul class="min-h-0 flex-1 divide-y divide-base-300 overflow-y-auto">
                    @foreach ($messages as $message)
                        @php $current = $opened?->id === $message->id; @endphp
                        <li wire:key="message-{{ $message->id }}">
                            <button type="button" wire:click="open({{ $message->id }})" @if ($current) aria-current="true" @endif
                                class="relative flex w-full gap-3 px-4 py-3.5 text-left transition-colors duration-150 ease-out hover:bg-base-200 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-[-2px] focus-visible:outline-primary {{ $current ? 'bg-base-200' : '' }}">
                                @if ($current)
                                    <span class="absolute inset-y-0 left-0 w-[3px] bg-base-content" aria-hidden="true"></span>
                                @endif
                                {{-- Unread: a teal dot and heavier type --}}
                                <span class="mt-1.5 size-2 shrink-0 rounded-full {{ $message->read ? 'bg-transparent' : 'bg-primary' }}" aria-hidden="true"></span>
                                <span class="min-w-0 flex-1">
                                    <span class="flex items-baseline justify-between gap-3">
                                        <span class="truncate text-sm {{ $message->read ? 'font-medium text-base-content/70' : 'font-bold' }}">{{ $message->email }}</span>
                                        <span class="shrink-0 text-xs tabular-nums text-base-content/60">{{ $message->created_at?->isToday() ? $message->created_at->format('g:i A') : $message->created_at?->format('M j') }}</span>
                                    </span>
                                    <span class="mt-0.5 block truncate text-sm {{ $message->read ? 'text-base-content/70' : 'font-semibold' }}">
                                        @unless ($message->read)<span class="sr-only">Unread: </span>@endunless{{ $message->subject }}
                                    </span>
                                    <span class="mt-0.5 block truncate text-sm text-base-content/60">{{ \Illuminate\Support\Str::limit($message->message, 90) }}</span>
                                </span>
                            </button>
                        </li>
                    @endforeach
                </ul>
            @endif

            @include('livewire.fleet.pagination', ['paginator' => $messages])
        </div>

        {{-- Reading pane --}}
        <div class="{{ $opened ? 'flex' : 'hidden lg:flex' }} min-h-0 flex-col">
            @if ($opened)
                <div class="flex items-center gap-2 border-b border-base-300 p-3 lg:hidden">
                    <button type="button" wire:click="close" class="btn btn-ghost btn-sm">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="size-4" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5 8.25 12l7.5-7.5" /></svg>
                        All messages
                    </button>
                </div>
                <article class="min-h-0 flex-1 overflow-y-auto p-5 lg:p-8" wire:key="reading-{{ $opened->id }}" wire:loading.class="opacity-50" wire:target="open">
                    <h2 class="break-words font-display text-2xl font-bold leading-tight tracking-tight">{{ $opened->subject }}</h2>
                    <p class="mt-2 text-sm text-base-content/60">
                        From <a class="link-hover link font-medium text-base-content" href="mailto:{{ $opened->email }}">{{ $opened->email }}</a>,
                        {{ $opened->created_at?->format('M j, Y · g:i A') }}
                    </p>
                    <div class="mt-6 max-w-[70ch] whitespace-pre-line break-words leading-relaxed">{{ $opened->message }}</div>
                </article>
                <div class="flex flex-wrap items-center justify-end gap-2 border-t border-base-300 p-4">
                    <button type="button" class="btn btn-outline btn-error" wire:click="delete({{ $opened->id }})" wire:confirm="Delete this message? This cannot be undone.">Delete</button>
                    <a class="btn btn-primary" href="mailto:{{ $opened->email }}?subject={{ rawurlencode('Re: ' . $opened->subject) }}">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor" class="size-5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 15 3 9m0 0 6-6M3 9h12a6 6 0 0 1 0 12h-3" /></svg>
                        Reply by email
                    </a>
                </div>
            @else
                <div class="flex flex-1 flex-col items-center justify-center gap-2 px-6 py-14 text-center">
                    <svg class="mb-1 size-10 text-base-content/30" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.25" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M21.75 9v.906a2.25 2.25 0 0 1-1.183 1.981l-6.478 3.488M2.25 9v.906a2.25 2.25 0 0 0 1.183 1.981l6.478 3.488m8.839 2.51-4.66-2.51m0 0-1.023-.55a2.25 2.25 0 0 0-2.134 0l-1.022.55m0 0-4.661 2.51m16.5 1.615a2.25 2.25 0 0 1-2.25 2.25h-15a2.25 2.25 0 0 1-2.25-2.25V8.844a2.25 2.25 0 0 1 1.183-1.981l7.5-4.039a2.25 2.25 0 0 1 2.134 0l7.5 4.039a2.25 2.25 0 0 1 1.183 1.98V19.5Z" /></svg>
                    <p class="font-semibold">{{ $messages->isEmpty() ? 'Nothing to read' : 'Pick a message to read it' }}</p>
                    <p class="max-w-xs text-sm text-base-content/60">{{ $messages->isEmpty() ? 'This pane shows the message you open from the list.' : 'Opening a message marks it as read.' }}</p>
                </div>
            @endif
        </div>
    </section>
</div>
