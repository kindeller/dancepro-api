@extends('layouts.admin', ['title' => 'Act as account', 'heading' => 'Act as account'])
@section('content')
<section class="card card-pad">
    <h2>{{ $account->name }}</h2><p>{{ $account->email }}</p>
    <p>Use this account to investigate a problem or make support corrections. Changes affect the real account and are recorded against you.</p>
    <p>Payment details, checkout, invoices, account security and administrator tools are unavailable. Support access ends after 30 minutes and applies to all tabs in this browser session.</p>
    <form method="post" action="{{ route('support-access.store', $account) }}">
        @csrf
        @if(config('security.support_access.require_reason'))
        <label>Reason for support access<textarea name="reason" required minlength="3" maxlength="500" placeholder="Describe the issue you are helping with">{{ old('reason') }}</textarea></label>
        @endif
        <p><button type="submit">Start support access</button> <a class="button secondary" href="{{ route('admin.customers.index') }}">Cancel</a></p>
    </form>
</section>
<section class="card card-pad" style="margin-top:20px"><h2>Recent support access</h2>
@forelse($history as $session)
<details style="padding:12px 0;border-bottom:1px solid var(--line)"><summary>{{ $session->actor?->name ?? 'Administrator' }} · {{ $session->created_at->format('j M Y, g:i a') }} · {{ $session->ended_at ? 'Ended' : ($session->expires_at->isPast() ? 'Expired' : 'Active') }}</summary>
<p>{{ $session->reason }}</p>
@foreach($session->actions as $action)<p class="muted">{{ $action->created_at->format('j M Y, g:i a') }} · {{ $action->method }} {{ $action->route }} · {{ $action->response_status === 403 ? 'Blocked' : ($action->response_status ? 'Response '.$action->response_status : 'Attempt recorded') }}</p>@endforeach
</details>
@empty<p class="muted">No support sessions recorded for this account.</p>@endforelse
</section>
@endsection
