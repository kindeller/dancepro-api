@extends('layouts.admin', ['title'=>'Media-ready messages','heading'=>'Media-ready messages','subheading'=>$event->name])
@push('styles')<style>.media-message-preview h1{font-size:26px;line-height:1.2}.media-message-preview h2{font-size:21px}.media-message-preview p,.media-message-preview blockquote{overflow-wrap:anywhere}.media-delivery-table{overflow-x:auto}.media-delivery-table td{overflow-wrap:anywhere}.media-message-preview blockquote{margin:16px 0;border-left:4px solid var(--brand);padding:12px 16px;background:var(--soft)}</style>@endpush
@section('content')
@include('admin.tracking._task-bar',['bar'=>$trackerBar])
<div class="card" style="padding:24px">
<h2>Review &amp; send</h2><p>Send once the competition has concluded and all required photos and videos are available. The first send saves the recipient group. Retry sends only failed deliveries using the reviewed wording and current event link.</p>
@if(!$readiness['ready'])<ul>@foreach($readiness['blockers'] as $blocker)<li>{{ $blocker }}</li>@endforeach</ul>@endif
@if($recipients->isEmpty())<p>Add an organiser email in Event details or wait for event registrations before sending.</p>@endif
<p>{{ $recipients->where('audience','guest')->count() }} guests · {{ $recipients->where('audience','account')->count() }} accounts · {{ $recipients->where('audience','organiser')->count() }} organiser contacts. Account email preferences are respected; account notifications remain available.</p>
<details style="margin:16px 0"><summary>{{ $deliveries->isEmpty() ? 'Recipients' : 'Saved recipient group' }} · {{ $recipients->count() }}</summary><div class="media-delivery-table"><table style="width:100%"><thead><tr><th>Recipient</th><th>Version</th></tr></thead><tbody>@foreach($recipients as $recipient)<tr><td>{{ $recipient['email'] }}</td><td>{{ ucfirst($recipient['audience']) }}</td></tr>@endforeach</tbody></table></div></details>
@foreach($previews as $audience=>$preview)<details class="media-message-preview" style="margin:16px 0;border:1px solid #dce6eb;padding:16px;border-radius:8px"><summary>{{ ucfirst($audience) }} message preview</summary>@include('emails.competitions.media-content',$preview)<p>Private QR and Top Pics links are generated for the organiser when sending. Promo artwork can be added later.</p></details>@endforeach
<form method="POST" action="{{ route('admin.competition-media-communications.send',$event) }}">@csrf
<input type="hidden" name="digest" value="{{ $digest }}"><label for="spiel">Event wording for the organiser to share</label>
<textarea id="spiel" name="spiel" rows="4" style="display:block;width:100%;margin:12px 0;font:inherit" maxlength="3000" required>{{ old('spiel',$previews['organiser']['organiser']['spiel']) }}</textarea>
<button class="button" @disabled(!$readiness['ready'] || $recipients->isEmpty() || ($deliveries->isNotEmpty() && !$deliveries->contains('status', 'failed')))>{{ $deliveries->isEmpty()?'Send media-ready messages':'Retry failed deliveries' }}</button></form>
@if($deliveries->isNotEmpty())<h2>Delivery status</h2><p>Saved recipient group. “Sent” includes account notifications where email is disabled. Unsubscribed guests are marked “Skipped”.</p><div class="media-delivery-table"><table style="width:100%"><thead><tr><th>Recipient</th><th>Version</th><th>Status</th></tr></thead><tbody>@foreach($deliveries as $delivery)<tr><td>{{ $delivery->email }}</td><td>{{ ucfirst($delivery->audience) }}</td><td>{{ ucfirst($delivery->status) }}@if($delivery->error)<br>{{ $delivery->error }}@endif</td></tr>@endforeach</tbody></table></div>@endif
</div>
@include('admin.tracking._return-position')
@endsection
