@if(request()->attributes->has('support_session'))
<div role="region" aria-label="Support access" style="position:sticky;top:0;z-index:20000;padding:12px 20px;background:#fff1cf;color:#563f00;border-bottom:2px solid #d6a62d;display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap">
    <div><strong>Acting as {{ auth()->user()->name }}</strong> · {{ auth()->user()->email }}<br><small>Support mode · Changes are audited · Notifications stay unread · Payments and security are blocked · Ends {{ request()->attributes->get('support_session')->expires_at->timezone(config('app.timezone'))->format('g:i a') }}</small></div>
    <form method="post" action="{{ route('support-access.destroy') }}" style="margin:0">@csrf<button type="submit" style="background:#101820;color:#fff;border:0;border-radius:5px;padding:10px 16px;font-weight:700;cursor:pointer">Return to admin</button></form>
</div>
@endif
