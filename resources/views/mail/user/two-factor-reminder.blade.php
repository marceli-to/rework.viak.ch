{{--
	*Zwei-Faktor-Anmeldung* before the switch date ([[TwoFactorReminderMail]]):
	the same text three times, with the lead-in of its kind. New, no legacy
	counterpart; laid out as `mail/user/two-factor-setup.blade.php` is.
--}}
@component('mail::message')
<h1>Zwei-Faktor-Anmeldung</h1>
<p>Guten Tag {{ $user->first_name }} {{ $user->last_name }}</p>
@if ($kind === 'day')
<p>Morgen, am {{ $day }}, ist es so weit: Ab dann braucht ein Admin-Konto der Visualisierungs-Akademie eine Zwei-Faktor-Anmeldung.</p>
@elseif ($kind === 'week')
<p>In einer Woche, am {{ $day }}, ist es so weit: Ab dann braucht ein Admin-Konto der Visualisierungs-Akademie eine Zwei-Faktor-Anmeldung.</p>
@else
<p>Ab {{ $day }} braucht ein Admin-Konto der Visualisierungs-Akademie eine Zwei-Faktor-Anmeldung.</p>
@endif
<p>Richte sie unter Mein Profil ein:</p>
<p class="py-2x"><a href="{{ $profileUrl }}" class="button button-primary">Mein Profil</a></p>
<p>Ohne sie ruhen ab dann Deine Admin-Rechte, bis sie eingerichtet ist; Dein Konto bleibt bestehen.</p>
<p><small>Sollte der Button nicht funktionieren, kopier bitte die untenstehende URL und füge sie in die Adresszeile Deines Browsers ein:<br><span class="break-all">{{ $profileUrl }}</span></small></p>
@include('mail.partials.signature')
@endcomponent
