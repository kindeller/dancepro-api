@if($assignment->acknowledgement_status !== 'acknowledged' && filled($assignment->acknowledgement_changes))
<section class="changes-review" aria-label="Changes to review">
    <strong>Changes to review</strong>
    <ul>
        @foreach(collect($assignment->acknowledgement_changes)->sortBy(fn ($change, $key) => match ($key) { 'date' => 0, 'period' => 1, 'arrival' => 2, 'start' => 3, 'finish' => 4, default => 5 }) as $change)
            <li><span class="change-label">{{ $change['label'] }}:</span> @if($change['before'] !== null)<span class="change-before">{{ $change['before'] }}</span> <span aria-label="changed to">→</span> @endif<strong>{{ $change['after'] }}</strong></li>
        @endforeach
    </ul>
</section>
@endif
