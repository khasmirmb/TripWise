{{-- One calendar day as a key you press: its number, the lowest fare and a mark for every sailing, placed by time of day.
     Needs the styles in sailing-day-style once on the page. $tabindex (0 or -1) and
     $cell: date (Y-m-d), day, label (spoken), info (does it sail), fare ("₱150" or null), marks (percent of the day, 0-100),
     tip, open (can it be picked) or why not, today, low (lowest fare in view), picked --}}
<button type="button" class="ts-day" data-date="{{ $cell['date'] }}" tabindex="{{ $tabindex }}"
    aria-label="{{ $cell['label'] }}" aria-pressed="{{ $cell['picked'] ? 'true' : 'false' }}"
    @if ($cell['info']) data-sails data-tip="{{ $cell['tip'] }}" @endif
    @if ($cell['open']) data-open @else aria-disabled="true" data-why="{{ $cell['why'] }}" @endif
    @if ($cell['today']) data-today @endif
    @if ($cell['low']) data-low @endif>
    <span class="ts-num font-display">{{ $cell['day'] }}</span>
    @if ($cell['info'])
        <span class="ts-fare">{{ $cell['fare'] }}</span>
        <span class="ts-track" aria-hidden="true">
            @foreach ($cell['marks'] as $mark)<i style="left:{{ $mark }}%"></i>@endforeach
        </span>
    @endif
</button>
