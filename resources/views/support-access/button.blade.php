@if($account && $account->is_active && ! $account->merged_into_user_id && auth()->user()?->canAccessAdmin() && ! auth()->user()->is($account) && ! request()->attributes->has('support_session'))
@if(config('security.support_access.require_reason'))
<a class="button secondary" href="{{ route('support-access.create', $account) }}">Act as</a>
@else
<form method="post" action="{{ route('support-access.store', $account) }}" style="display:inline-flex;margin:0">@csrf<button type="submit" class="button secondary">Act as</button></form>
@endif
@endif
