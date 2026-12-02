<p>You're on the guest list.</p>
<p>{{ $guest->guest_name }}</p>
<p>{{ $guest->additionalGuestsLabel() }} · {{ $guest->quantity }} {{ $guest->quantity === 1 ? 'admission' : 'admissions' }}</p>
<p>{{ $showName }}</p>
@if ($whenLabel !== '')
<p>{{ $whenLabel }}</p>
@endif
@if ($placeLabel !== '')
<p>{{ $placeLabel }}</p>
@endif
<p>Give your name at the door.</p>
<p>This admission is complimentary.</p>
<p>Ed and the Shadow Boys</p>
