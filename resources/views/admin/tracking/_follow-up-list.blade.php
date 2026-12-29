@if(session('status'))<p class="notice" role="status">{{ session('status') }}</p>@endif
<section class="card card-pad">
<h2>Issues &amp; follow-ups</h2>
<p class="muted">Media issues clear when corrected at their source. Review administrative notes, then mark the follow-up resolved here or in its task. Notification history is separate.</p>
@forelse($workspaceIssues as $issue)
<article style="padding:14px 0;border-top:1px solid var(--line);{{ ($issue['tone'] ?? null) === 'caution' ? 'background:#fff3df;border-left:4px solid #ed9b28;padding-left:12px' : '' }}">
    <div class="toolbar"><a href="{{ $issue['url'] }}"><strong>{{ $issue['label'] }}</strong></a><span class="badge pending">{{ $issue['state'] }}</span></div>
    <small>Responsible: {{ $issue['assignee']?->name ?? 'Unassigned' }}</small>
    @if($issue['date'])<small> · Follow up {{ $issue['date']->format('j M Y') }}</small>@endif
    @if($issue['detail'] ?? null)<p>{{ $issue['detail'] }}</p>@endif
    @if($issue['notes']->first())<p style="white-space:pre-wrap;overflow-wrap:anywhere">{{ $issue['notes']->first()->body }}</p>@endif
    @if($issue['administrative'] && ($issue['taskKey'] ?? null))<form method="POST" action="{{ route('admin.event-tracker.follow-ups.resolve', [$event, $issue['taskKey']]) }}">@csrf @method('PATCH')<button class="secondary">Mark follow-up resolved</button></form>@endif
    <a href="{{ $issue['url'] }}">{{ $issue['administrative'] ? 'Review and resolve follow-up' : 'Resolve at source' }} →</a>
</article>
@empty<p class="muted">No recorded media issues or open task follow-ups.</p>@endforelse
</section>
