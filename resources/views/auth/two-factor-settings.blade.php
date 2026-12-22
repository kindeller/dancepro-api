@extends('layouts.auth', ['title' => 'Account security'])
@section('content')
<h1>Account security</h1>
@if(!config('security.two_factor.enabled'))
    <p>Two-factor authentication is not currently available. Your account still requires your email address and password to sign in.</p>
@elseif($user->two_factor_confirmed_at && $recoveryCodes)
    <h2>Save your recovery codes</h2>
    <p>Store these codes somewhere private before continuing. Each works once if you lose access to your authenticator. You won't see this list again.</p>
    <div class="message">
        @foreach($recoveryCodes as $code)
            <div><code>{{ $code }}</code></div>
        @endforeach
    </div>
@elseif($user->two_factor_confirmed_at)
    <p><strong>Two-factor authentication is active.</strong> You will use your authenticator app each time you sign in.</p>
    <form method="POST" action="{{ route('two-factor.recovery-codes') }}">@csrf<label>Current password<input type="password" name="current_password" required></label><button>Generate new recovery codes</button></form>
    <hr style="margin:22px 0;border:0;border-top:1px solid var(--line)">
    <form method="POST" action="{{ route('two-factor.disable') }}">@csrf @method('DELETE')<label>Current password<input type="password" name="current_password" required></label><button style="background:#68767d">Disable two-factor authentication</button></form>
@elseif($user->two_factor_secret)
    <p>Scan this QR code once with your authenticator app. If you already scanned it, enter the current six-digit code for DancePro.</p>
    <img src="{{ $qrCode }}" alt="Two-factor authenticator QR code" style="display:block;width:240px;max-width:100%;margin:14px auto">
    <p>Manual setup key: <code style="word-break:break-all">{{ $user->two_factor_secret }}</code></p>
    <form method="POST" action="{{ route('two-factor.confirm') }}">@csrf<label>Six-digit code<input name="code" inputmode="numeric" pattern="[0-9]{3} ?[0-9]{3}" autocomplete="one-time-code" required></label><button>Confirm and enable</button></form>
@else
    <p>Add an authenticator app to protect the personal and financial information in your account.</p>
    <form method="POST" action="{{ route('two-factor.begin') }}">@csrf<label>Confirm your password<input type="password" name="current_password" autocomplete="current-password" required></label><button>Set up two-factor authentication</button></form>
@endif
@if(config('security.two_factor.enabled') && config('security.two_factor.enforced') && !$user->two_factor_confirmed_at)
    <p>Finish setup to access your account.</p>
    <form method="POST" action="{{ route('logout') }}">
        @csrf
        <button style="background:#68767d">Sign out</button>
    </form>
@else
    <a href="{{ route($user->homeRouteName()) }}" style="display:block;margin-top:18px;padding:12px;background:var(--ink);color:white;border-radius:4px;font-weight:700">
        {{ $user->canAccessAdmin() ? 'Continue to Dashboard' : 'Back to DancePro' }}
    </a>
@endif
@endsection
