{{-- QR check-in, shared by admin and staff --}}
@include('admin.partials.header')

    @php
        $scope = auth()->user()->type;
    @endphp

    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="font-display text-2xl font-bold">Scan QR</h1>
    </div>

    @include('admin.components.flash')

    <div class="grid gap-6 lg:grid-cols-2">
        <section class="card border border-base-300 bg-base-100">
            <div class="card-body gap-4">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 class="card-title">Camera</h2>
                    <button type="button" id="qr-switch" class="btn btn-outline btn-sm hidden">Switch camera</button>
                </div>
                <div id="qr-reader" class="mx-auto w-full max-w-md overflow-hidden rounded-box border border-base-300 bg-base-200 empty:hidden"></div>
                <p id="qr-status" class="text-sm text-base-content/70" role="status">Starting the camera…</p>
            </div>
        </section>

        <section class="card border border-base-300 bg-base-100">
            <form action="{{ route($scope . '.check.booking') }}" method="POST" id="scan-form" class="card-body gap-4">
                @csrf
                <div>
                    <h2 class="card-title">Reference number</h2>
                    <p class="text-sm text-base-content/70">Filled in by the scanner. You can also type the reference printed on the e-ticket.</p>
                </div>
                <label class="form-control w-full">
                    <div class="label"><span class="label-text">Booking reference number</span></div>
                    <input type="text" id="reference" name="reference" value="{{ old('reference') }}" required autocomplete="off" @class(['input input-bordered w-full font-mono', 'input-error' => $errors->has('reference')])>
                    @error('reference') <p class="text-error text-sm mt-1">{{ $message }}</p> @enderror
                </label>
                <div class="card-actions justify-end">
                    <button type="submit" class="btn btn-primary">Check booking</button>
                </div>
            </form>
        </section>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>
    <script>
        (function () {
            var status = document.getElementById('qr-status');
            var switchButton = document.getElementById('qr-switch');
            var manual = ' Type the reference number instead.';

            if (!window.Html5Qrcode) {
                status.textContent = 'The scanner could not be loaded.' + manual;
                return;
            }

            var scanner = new Html5Qrcode('qr-reader');
            var facing = 'environment'; // back camera first: tickets are scanned, not selfies
            var submitted = false;

            function onScan(text) {
                if (submitted) {
                    return;
                }
                submitted = true;
                document.getElementById('reference').value = text;
                scanner.stop().catch(function () {}).then(function () {
                    document.getElementById('scan-form').submit();
                });
            }

            function start() {
                return scanner.start({ facingMode: facing }, { fps: 10, qrbox: { width: 240, height: 240 } }, onScan, function () {})
                    .then(function () {
                        status.textContent = 'Point the camera at the QR code on the e-ticket.';
                        switchButton.classList.remove('hidden');
                    })
                    .catch(function () {
                        status.textContent = 'The camera is unavailable or permission was denied.' + manual;
                    });
            }

            switchButton.addEventListener('click', function () {
                facing = facing === 'environment' ? 'user' : 'environment';
                scanner.stop().catch(function () {}).then(start);
            });

            start();
        })();
    </script>

@include('admin.partials.footer')
