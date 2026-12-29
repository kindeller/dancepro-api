<h1>{{ $opening ? 'Welcome — your gallery is opening!' : 'Your event media is ready!' }}</h1>
<p>{{ $audience === 'organiser' ? 'Thank you for a wonderful event and for your ongoing support of DancePro.' : 'Thank you for being part of '.$event->name.'. We’re delighted to help you keep these dance memories.' }}</p>
@if($opening)
<p>We’ve started uploading media from <strong>{{ $event->name }}</strong>. Photos become available section by section as they are checked and ready. You can start browsing and ordering the available sections now.</p>
<p>Photo checks, equipment, internet speed and processing can affect turnaround time. All event media will be ready to order from <strong>24 hours after the competition concludes</strong>. If your section is not visible yet, please come back as more media is added.</p>
@else
<p>All required media for <strong>{{ $event->name }}</strong> is uploaded and ready to view and order. Purchase your favourites and download your available files immediately.</p>
@endif
@if($audience === 'account')
<p>If this event is not in your account yet, <a href="{{ $organiser['join'] }}">add the event here</a> using the organiser’s access code.</p>
<h2>Find everything in My Media</h2><p><strong>My Events</strong> opens the whole competition, organised by days, sections and competitors. <strong>Recommended competition media</strong> helps you find routines matching your dancers and studio; you can still browse the full event for other routines.</p>
<p>Your purchased photos and videos are in <strong>My Gallery</strong>, with large previews and download controls. Your receipts and order details are in <strong>My Orders</strong>. Download your files and keep your own backup.</p>
@elseif($audience === 'guest')
<h2>New to DancePro? You’re welcome here</h2><p>Open the gallery below, enter your email and the event access code supplied by the organiser, then choose the day, section and competitor or routine. You can browse and order without an account.</p>
<h2>Choose the media that suits you</h2><p>Available products include individual photos, the full video of a routine and a photo &amp; video package. The gallery shows the products and prices available for each routine. During uploads, a package can include a video that is still pending: the photos are available first and we’ll notify you when your purchased video is ready.</p>
<p>Gallery previews may have watermarks. Purchased full-resolution photos do not. After payment, follow your order’s download link and save a backup of your files.</p>
<p>A free <a href="{{ $account }}">DancePro account</a> keeps your events in My Events, purchases in My Gallery and order details in My Orders. Add your dancers and studio to help find recommended routines. Use your purchase email when creating an account so your orders can be linked.</p>
@else
<h2>Share the event with dancers and families</h2><p><a href="{{ $organiser['join'] }}">Event access and account link</a> — families can create an account or add this competition to their existing account. They can also choose guest browsing.</p>
<p><a href="{{ $organiser['qr'] }}">Download the event QR code</a> to include in your email, event page or social post.</p>
<blockquote style="overflow-wrap:anywhere">{{ $organiser['spiel'] }}</blockquote>
<h2>Your event’s Top Pics</h2><p><a href="{{ $organiser['top_pics'] }}">Open and download the Top Pics album</a>. This private link contains selections from this event only.</p>
<p>Copyright remains with DancePro Photography &amp; Video. Promotional use must follow your event’s booking or licence agreement. Where attribution is required, credit DancePro Photography &amp; Video, www.dancepro.com.au or @DanceProPhoto. Please respect performers’ privacy and contact us if the permitted use is unclear. <a href="{{ $licences }}">Read media licence information</a>.</p>
@endif
<p><a href="{{ $open }}" style="display:inline-block;background:#0aa0db;color:#fff;padding:13px 19px;border-radius:7px;font-weight:700;text-decoration:none">{{ $audience === 'account' ? 'Open My Events' : 'Open the event gallery' }}</a></p>
<p>For step-by-step help with access, products, ordering and downloading, visit <a href="{{ $help }}">DancePro Help</a>. We’re happy to help if you get stuck.</p>
@if($unsubscribe)<p style="font-size:12px"><a href="{{ $unsubscribe }}">Unsubscribe from this event’s updates</a>.</p>@endif
