{{-- Route and times of one sailing, for the compact ticket. Expects $schedule and $booking --}}
<p class="route">{{ $schedule->departure_port }} to {{ $schedule->arrival_port }}</p>
<p class="when"><span class="strong">{{ $schedule->departsAt()->format('D, j M Y, g:i A') }}</span>, arrives {{ date($schedule->arrival_date === $schedule->departure_date ? 'g:i A' : 'g:i A, D, j M', strtotime("$schedule->arrival_date $schedule->arrival_time")) }}, {{ $schedule->ferries->name }}</p>
@if ($schedule->isOpen() && $booking->status !== 'Canceled')
<p>Be at the port by <span class="strong">{{ $schedule->stepTime('arrive') }}</span>. Boarding <span class="strong">{{ $schedule->stepTime('boarding') }} to {{ $schedule->stepTime('closes') }}</span>.</p>
@endif
