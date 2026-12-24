{{-- Closes the <main> opened by admin.partials.header and renders the sidebar (admin and staff).
     The header binds the navigation it built: group => [[label, route, routeIs patterns, icon, badge?]]. --}}
@php
    $user = auth()->user();
    $role = $user?->type === 'admin' ? 'admin' : 'staff';
    $backOfficeNav = app('backoffice.nav');

    // Heroicons outline paths (the ship is the project's own ferry glyph)
    $icons = [
        'home' => 'm2.25 12 8.954-8.955c.44-.439 1.152-.439 1.591 0L21.75 12M4.5 9.75v10.125c0 .621.504 1.125 1.125 1.125H9.75v-4.875c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21h4.125c.621 0 1.125-.504 1.125-1.125V9.75M8.25 21h8.25',
        'ticket' => 'M16.5 6v.75m0 3v.75m0 3v.75m0 3V18m-9-5.25h5.25M7.5 15h3M3.375 5.25c-.621 0-1.125.504-1.125 1.125v3.026a2.999 2.999 0 0 1 0 5.198v3.026c0 .621.504 1.125 1.125 1.125h17.25c.621 0 1.125-.504 1.125-1.125v-3.026a2.999 2.999 0 0 1 0-5.198V6.375c0-.621-.504-1.125-1.125-1.125H3.375Z',
        'qr' => 'M3.75 4.875c0-.621.504-1.125 1.125-1.125h4.5c.621 0 1.125.504 1.125 1.125v4.5c0 .621-.504 1.125-1.125 1.125h-4.5A1.125 1.125 0 0 1 3.75 9.375v-4.5ZM3.75 14.625c0-.621.504-1.125 1.125-1.125h4.5c.621 0 1.125.504 1.125 1.125v4.5c0 .621-.504 1.125-1.125 1.125h-4.5a1.125 1.125 0 0 1-1.125-1.125v-4.5ZM13.5 4.875c0-.621.504-1.125 1.125-1.125h4.5c.621 0 1.125.504 1.125 1.125v4.5c0 .621-.504 1.125-1.125 1.125h-4.5A1.125 1.125 0 0 1 13.5 9.375v-4.5ZM6.75 6.75h.75v.75h-.75v-.75ZM6.75 16.5h.75v.75h-.75v-.75ZM16.5 6.75h.75v.75h-.75v-.75ZM13.5 13.5h.75v.75h-.75v-.75ZM13.5 19.5h.75v.75h-.75v-.75ZM19.5 13.5h.75v.75h-.75v-.75ZM19.5 19.5h.75v.75h-.75v-.75ZM16.5 16.5h.75v.75h-.75v-.75Z',
        'calendar' => 'M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5',
        'ship' => 'M21.63 14.66l-.41 1.86C20.51 19.72 18 22 14.38 22H9.62C6 22 3.49 19.72 2.78 16.52l-.41-1.86c-.2-.91.34-1.94 1.21-2.29L5 11.8l5.51-2.21a4.05 4.05 0 0 1 2.98 0L19 11.8l1.42.57c.87.35 1.41 1.38 1.21 2.29ZM19 11.8V8c0-1.65-1.35-3-3-3H8C6.35 5 5 6.35 5 8v3.8M14.5 5V3c0-.55-.45-1-1-1h-3c-.55 0-1 .45-1 1v2',
        'pin' => 'M15 10.5a3 3 0 1 1-6 0 3 3 0 0 1 6 0ZM19.5 10.5c0 7.142-7.5 11.25-7.5 11.25S4.5 17.642 4.5 10.5a7.5 7.5 0 1 1 15 0Z',
        'banknotes' => 'M2.25 18.75a60.07 60.07 0 0 1 15.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75M3.75 4.5v.75A.75.75 0 0 1 3 6h-.75m0 0v-.375c0-.621.504-1.125 1.125-1.125H20.25M2.25 6v9m18-10.5v.75c0 .414.336.75.75.75h.75m-1.5-1.5h.375c.621 0 1.125.504 1.125 1.125v9.75c0 .621-.504 1.125-1.125 1.125h-.375m1.5-1.5H21a.75.75 0 0 0-.75.75v.75m0 0H3.75m0 0h-.375a1.125 1.125 0 0 1-1.125-1.125V15m1.5 1.5v-.75A.75.75 0 0 0 3 15h-.75M15 10.5a3 3 0 1 1-6 0 3 3 0 0 1 6 0Zm3 0h.008v.008H18V10.5Zm-12 0h.008v.008H6V10.5Z',
        'users' => 'M15 19.128a9.38 9.38 0 0 0 2.625.372 9.337 9.337 0 0 0 4.121-.952 4.125 4.125 0 0 0-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 0 1 8.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0 1 11.964-3.07M12 6.375a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0Zm8.25 2.25a2.625 2.625 0 1 1-5.25 0 2.625 2.625 0 0 1 5.25 0Z',
        'phone' => 'M2.25 6.75c0 8.284 6.716 15 15 15h2.25a2.25 2.25 0 0 0 2.25-2.25v-1.372c0-.516-.351-.966-.852-1.091l-4.423-1.106c-.44-.11-.902.055-1.173.417l-.97 1.293c-.282.376-.769.542-1.21.38a12.035 12.035 0 0 1-7.143-7.143c-.162-.441.004-.928.38-1.21l1.293-.97c.363-.271.527-.734.417-1.173L6.963 3.102a1.125 1.125 0 0 0-1.091-.852H4.5A2.25 2.25 0 0 0 2.25 4.5v2.25Z',
        'user' => 'M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.501 20.118a7.5 7.5 0 0 1 14.998 0A17.933 17.933 0 0 1 12 21.75c-2.676 0-5.216-.584-7.499-1.632Z',
        'shield' => 'M9 12.75 11.25 15 15 9.75m-3-7.036A11.959 11.959 0 0 1 3.598 6 11.99 11.99 0 0 0 3 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285Z',
        'envelope' => 'M21.75 6.75v10.5a2.25 2.25 0 0 1-2.25 2.25h-15a2.25 2.25 0 0 1-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0 0 19.5 4.5h-15a2.25 2.25 0 0 0-2.25 2.25m19.5 0v.243a2.25 2.25 0 0 1-1.07 1.916l-7.5 4.615a2.25 2.25 0 0 1-2.36 0L3.32 8.91a2.25 2.25 0 0 1-1.07-1.916V6.75',
        'settings' => 'M10.5 6h9.75M10.5 6a1.5 1.5 0 1 1-3 0m3 0a1.5 1.5 0 1 0-3 0M3.75 6H7.5m3 12h9.75m-9.75 0a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m-3.75 0H7.5m9-6h3.75m-3.75 0a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m-9.75 0h9.75',
    ];

    $vinta = ['#d7263d', '#f2b705', '#1b9e5a', '#1769c2', '#e8590c'];
    $focus = 'focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-neutral-content';
    $name = trim(ucfirst((string) $user?->firstname) . ' ' . ucfirst((string) $user?->lastname));
@endphp
                </main>
            </div>

            <div class="drawer-side z-40">
                <label for="backoffice-drawer" aria-label="Close menu" class="drawer-overlay"></label>

                {{-- Ink in both themes --}}
                <aside class="flex h-full min-h-full w-64 flex-col bg-neutral text-neutral-content">
                    <div class="flex h-16 shrink-0 items-center justify-between gap-2 px-5">
                        <a href="{{ route("$role.home") }}" class="group flex items-center gap-2.5 rounded-lg {{ $focus }}">
                            <svg class="size-8 origin-bottom transition-transform duration-300 ease-out group-hover:-rotate-6" aria-hidden="true"><use href="#tripwise-mark" /></svg>
                            <span class="font-display text-[1.45rem] font-extrabold leading-none tracking-tight">{{ config('app.name', 'TripWise') }}</span>
                        </a>
                        <label for="backoffice-drawer" class="grid size-10 cursor-pointer place-items-center rounded-xl text-neutral-content/70 hover:bg-neutral-content/10 hover:text-neutral-content lg:hidden" aria-label="Close menu">
                            <svg class="size-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" /></svg>
                        </label>
                    </div>

                    <nav aria-label="Main navigation" class="flex-1 space-y-5 overflow-y-auto px-3 pb-4 pt-2">
                        @foreach ($backOfficeNav as $group => $items)
                            <div>
                                <p class="px-3 pb-1.5 text-xs font-medium text-neutral-content/50" id="nav-{{ Str::slug($group) }}">{{ $group }}</p>
                                <ul class="space-y-0.5" aria-labelledby="nav-{{ Str::slug($group) }}">
                                    @foreach ($items as $item)
                                        @php
                                            [$label, $route, $patterns, $icon, $badge] = array_pad($item, 5, null);
                                            $current = request()->routeIs(...$patterns);
                                        @endphp
                                        <li>
                                            <a href="{{ route($route) }}" @if ($current) aria-current="page" @endif
                                                @class([
                                                    'relative flex h-10 items-center gap-3 rounded-xl pl-4 pr-3 text-sm transition-colors duration-150 ease-out ' . $focus,
                                                    'bg-neutral-content font-semibold text-neutral' => $current,
                                                    'font-medium text-neutral-content/70 hover:bg-neutral-content/10 hover:text-neutral-content' => ! $current,
                                                ])>
                                                @if ($current)
                                                    {{-- The vinta sail, folded into a tick --}}
                                                    <span class="absolute inset-y-2 left-1.5 flex w-[3px] flex-col overflow-hidden rounded-full" aria-hidden="true">
                                                        @foreach ($vinta as $colour)
                                                            <span class="flex-1" style="background: {{ $colour }}"></span>
                                                        @endforeach
                                                    </span>
                                                @endif
                                                <svg class="size-5 shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $icons[$icon] }}" /></svg>
                                                <span class="flex-1 truncate">{{ $label }}</span>
                                                @if ($badge)
                                                    <span class="grid h-5 min-w-5 place-items-center rounded-full bg-accent px-1.5 text-xs font-bold tabular-nums text-accent-content">{{ $badge > 99 ? '99+' : $badge }}<span class="sr-only"> unread</span></span>
                                                @endif
                                            </a>
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        @endforeach
                    </nav>

                    <div class="flex shrink-0 items-center gap-3 border-t border-neutral-content/10 p-4">
                        <img src="{{ asset('profile/' . ($user?->image ?: 'default.png')) }}" alt="" class="size-10 shrink-0 rounded-full bg-neutral-content/10 object-cover">
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-semibold" title="{{ $user?->email }}">{{ $name ?: $user?->email }}</p>
                            <p class="text-xs text-neutral-content/60">{{ $role === 'admin' ? 'Administrator' : 'Staff' }}</p>
                        </div>
                        <form action="{{ route('logout') }}" method="POST">
                            @csrf
                            <button type="submit" class="tooltip tooltip-left grid size-10 place-items-center rounded-xl text-neutral-content/70 transition-colors duration-150 ease-out hover:bg-neutral-content/10 hover:text-neutral-content {{ $focus }}" data-tip="Sign out" aria-label="Sign out">
                                <svg class="size-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 9V5.25A2.25 2.25 0 0 0 13.5 3h-6a2.25 2.25 0 0 0-2.25 2.25v13.5A2.25 2.25 0 0 0 7.5 21h6a2.25 2.25 0 0 0 2.25-2.25V15m3 0 3-3m0 0-3-3m3 3H9" /></svg>
                            </button>
                        </form>
                    </div>
                </aside>
            </div>
        </div>

        <script>
            (function () {
                // Office clock: Manila time, whatever the device is set to
                var date = document.querySelector('[data-manila-date]');
                var time = document.querySelector('[data-manila-time]');
                var zone = { timeZone: 'Asia/Manila' };

                function tick() {
                    var now = new Date();
                    date.textContent = now.toLocaleDateString('en-US', Object.assign({ weekday: 'short', month: 'short', day: 'numeric' }, zone));
                    time.textContent = now.toLocaleTimeString('en-US', Object.assign({ hour: 'numeric', minute: '2-digit' }, zone));
                }

                if (date && time) {
                    tick();
                    setInterval(tick, 15000);
                }

                var drawer = document.getElementById('backoffice-drawer');
                var find = document.getElementById('quick-find');
                var phoneFind = document.querySelector('[data-quick-find]');

                phoneFind.addEventListener('toggle', function () {
                    if (phoneFind.open) {
                        phoneFind.querySelector('input').focus();
                    }
                });

                document.addEventListener('keydown', function (event) {
                    var typing = /^(INPUT|TEXTAREA|SELECT)$/.test(event.target.tagName) || event.target.isContentEditable;

                    if (event.key === 'Escape') {
                        drawer.checked = false;
                        phoneFind.open = false;
                    } else if (event.key === '/' && !typing && !document.querySelector('dialog[open]') && find.offsetParent) {
                        event.preventDefault();
                        find.focus();
                    }
                });
            })();
        </script>
    </body>
</html>
