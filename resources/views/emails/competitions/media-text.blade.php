{!! html_entity_decode(strip_tags(str_replace(['</p>', '</h1>', '</h2>', '</blockquote>'], "\n\n", view('emails.competitions.media-content', get_defined_vars())->render()))) !!}
Open gallery: {{ $open }}
Help: {{ $help }}
Create an account: {{ $account }}
@if($unsubscribe)Unsubscribe: {{ $unsubscribe }}@endif
@if($audience === 'organiser')
Event link: {{ $organiser['join'] }}
QR code: {{ $organiser['qr'] }}
Top Pics: {{ $organiser['top_pics'] }}
Media licences: {{ $licences }}
@endif
