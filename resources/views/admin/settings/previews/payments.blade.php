{{-- What a ₱1,000 booking costs with each way to pay that is switched on --}}
<p class="mb-3 font-display text-xl font-bold">Paying a ₱ 1,000.00 booking</p>
<ul class="divide-y divide-base-300 rounded-3xl border-2 border-base-content bg-base-100 px-6">
    @foreach ($fields as $key => $item)
        @continue(! str_starts_with($key, 'pay_'))
        @php $charge = 'charge_' . Str::after($key, 'pay_'); @endphp
        <li class="flex items-center justify-between gap-4 py-4" x-show="f.{{ $key }}">
            <span class="min-w-0">
                <span class="block font-semibold">{{ $item['label'] }}</span>
                <span class="block text-sm tabular-nums text-base-content/70" x-text="num('{{ $charge }}') ? peso(num('{{ $charge }}') * 10) + ' charge' : 'No charge'"></span>
            </span>
            <span class="shrink-0 font-display text-2xl font-extrabold tabular-nums tracking-tight" x-text="peso(1000 + num('{{ $charge }}') * 10)"></span>
        </li>
    @endforeach
    <li class="py-6 font-semibold text-error" x-show="! Object.keys(f).some(key => key.startsWith('pay_') && f[key])">Nobody could pay. Leave at least one way switched on.</li>
</ul>
