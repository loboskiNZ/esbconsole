<p>You're in!</p>
<p>Thanks for joining us for {{ $showName }}. We're looking forward to having you there.</p>
@if ($whenLabel !== '')
<p>{{ $whenLabel }}</p>
@endif
@if ($placeLabel !== '')
<p>{{ $placeLabel }}</p>
@endif
@if (count($ticketLinks) === 1)
<p><a href="{{ $ticketLinks[0]['view'] }}">View your ticket</a></p>
<p>Keep this handy for the door.</p>
<p><a href="{{ $ticketLinks[0]['download'] }}">Download your ticket</a></p>
@else
@foreach ($ticketLinks as $link)
<p>Ticket {{ $loop->iteration }}</p>
<p><a href="{{ $link['view'] }}">View your ticket</a></p>
<p><a href="{{ $link['download'] }}">Download your ticket</a></p>
@endforeach
<p>Keep this handy for the door.</p>
@endif
<p>See you there.</p>
<p>Ed and the Shadow Boys</p>
