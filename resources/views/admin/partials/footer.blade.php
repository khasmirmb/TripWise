{{-- Closes the <main> opened by admin.partials.header and holds the shell's own script --}}
                </main>
            </div>
        </div>

        {{-- Livewire brings Alpine, which the shared controls (components/bo) need on every page, Livewire component or not --}}
        @livewireScripts

        <script>
            (() => {
                const root = document.documentElement;
                const side = document.getElementById('backoffice-menu');
                const page = document.querySelector('[data-page]');
                const toggle = document.querySelector('[data-menu-toggle]');
                const wide = matchMedia('(min-width: 1024px)');

                // One button: opens the sheet on a phone, narrows the menu to icons on a wide screen
                const expanded = () => toggle.setAttribute('aria-expanded', wide.matches ? !root.hasAttribute('data-rail') : root.hasAttribute('data-menu-open'));
                const sheet = (open) => {
                    root.toggleAttribute('data-menu-open', open);
                    page.inert = open;
                    expanded();
                    if (open) side.querySelector('[data-menu-close]').focus();
                };
                const close = () => {
                    if (!root.hasAttribute('data-menu-open')) return;
                    sheet(false);
                    toggle.focus();
                };

                toggle.addEventListener('click', () => {
                    if (!wide.matches) return sheet(true);
                    localStorage.setItem('backoffice-rail', root.toggleAttribute('data-rail') ? '1' : '0');
                    expanded();
                });
                side.querySelector('[data-menu-close]').addEventListener('click', close);
                document.querySelector('[data-menu-scrim]').addEventListener('click', close);
                wide.addEventListener('change', () => sheet(false));
                expanded();

                // The icon rail shows each label beside its icon; the menu scrolls, so the label is placed by hand
                const place = (event) => {
                    const box = event.target.closest?.('a')?.getBoundingClientRect();
                    if (box) side.style.setProperty('--tip-y', `${box.top + box.height / 2}px`);
                };
                side.addEventListener('pointerover', place);
                side.addEventListener('focusin', place);
                side.querySelector('nav [aria-current]')?.scrollIntoView({ block: 'nearest' });

                // Office clock: Manila time, whatever the device is set to
                const clock = document.querySelector('[data-manila-time]');
                const date = document.querySelector('[data-manila-date]');
                const tick = () => {
                    const now = new Date();
                    date.textContent = now.toLocaleDateString('en-US', { timeZone: 'Asia/Manila', weekday: 'short', month: 'short', day: 'numeric' });
                    clock.textContent = now.toLocaleTimeString('en-US', { timeZone: 'Asia/Manila', hour: 'numeric', minute: '2-digit' });
                };
                tick();
                setInterval(tick, 15000);

                // Only roles that may open bookings have the quick find
                const find = document.getElementById('quick-find');
                const phoneFind = document.querySelector('[data-quick-find]');
                phoneFind?.addEventListener('toggle', () => phoneFind.open && phoneFind.querySelector('input').focus());

                document.addEventListener('keydown', (event) => {
                    const typing = event.target.closest?.('input, textarea, select, [contenteditable="true"]');

                    if (event.key === 'Escape') {
                        close();
                        phoneFind?.removeAttribute('open');
                    } else if (event.key === '/' && !typing && find?.offsetParent && !document.querySelector('dialog[open]')) {
                        event.preventDefault();
                        find.focus();
                    }
                });
            })();
        </script>
    </body>
</html>
