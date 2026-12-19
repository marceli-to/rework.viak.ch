{{--
	*Zwei-Faktor-Anmeldung einrichten*: the link for an admin whose role rests
	([[TwoFactorSetupLinkMail]]). New, no legacy counterpart; laid out as
	`mail/user/invite.blade.php` is.
--}}
@component('mail::message')
<h1>Zwei-Faktor-Anmeldung</h1>
<p>Guten Tag {{ $user->first_name }} {{ $user->last_name }}</p>
<p>Seit dem Stichtag braucht ein Admin-Konto der Visualisierungs-Akademie eine Zwei-Faktor-Anmeldung. Bis Du sie eingerichtet hast, ruhen Deine Admin-Rechte; Dein Konto bleibt, wie es ist.</p>
<p>Mit diesem Link richtest Du sie ein. Er gilt {{ $minutes }} Minuten und nur, solange Du im selben Browser angemeldet bist:</p>
<p class="py-2x"><a href="{{ $setupUrl }}" class="button button-primary">Zwei-Faktor-Anmeldung einrichten</a></p>
<p>Hast Du Dich nicht eben angemeldet? Dann kennt jemand Dein Passwort. Ändere es über «Passwort vergessen?» und gib uns Bescheid.</p>
<p><small>Sollte der Button nicht funktionieren, kopier bitte die untenstehende URL und füge sie in die Adresszeile Deines Browsers ein:<br><span class="break-all">{{ $setupUrl }}</span></small></p>
@include('mail.partials.signature')
@endcomponent
