@extends('layouts.public', ['title' => 'Unavailable in support mode'])
@section('content')
<section class="card card-pad"><h1>Unavailable in support mode</h1>
<p>Payments, payment details, security changes and other restricted actions cannot be accessed while acting as another account.</p>
<p>You can continue helping with their profile, galleries and messages, or use Return to admin above.</p>
<a class="button secondary" href="{{ route('customer.media.index') }}">My Media</a></section>
@endsection
