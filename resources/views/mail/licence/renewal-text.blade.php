{{--
	What a renewal reminder says unless the admin changes it
	([[RentalRenewalReminder::suggestion]]). It opens in the dashboard's editor,
	so only the editor's tags: p, br, strong, ul, li, a ([[MessageHtml]]).
--}}
<p><strong>{{ $title }}</strong></p>
<p>Guten Tag {{ $user->name }}</p>
<p>Deine Jahresmietlizenz läuft am {{ $ends }} ab:</p>
<p>Software: {{ $line }}<br>Bestellung: {{ $number }} vom {{ $ordered }}<br>Gültig bis: {{ $ends }}</p>
<p>Um sie für ein weiteres Jahr zu verlängern, bestellst Du sie einfach wieder bei uns.</p>
<p><a href="{{ $renew }}"><strong>Lizenz verlängern</strong></a></p>
<p>Bei Fragen stehen wir Dir gerne zur Verfügung.</p>
@include('mail.partials.signature')
