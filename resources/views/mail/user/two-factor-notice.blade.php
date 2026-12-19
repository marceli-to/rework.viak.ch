{{--
	*Zwei-Faktor-Anmeldung eingerichtet / ausgeschaltet* ([[TwoFactorNoticeMail]]):
	what the account's own address is told on every change of its second
	factor. New, no legacy counterpart; laid out as
	`mail/user/two-factor-setup.blade.php` is.
--}}
@component('mail::message')
<h1>Zwei-Faktor-Anmeldung {{ $enabled ? 'eingerichtet' : 'ausgeschaltet' }}</h1>
<p>Guten Tag {{ $user->first_name }} {{ $user->last_name }}</p>
@if ($enabled)
<p>Am {{ $when }} Uhr wurde für Dein Konto bei der Visualisierungs-Akademie eine Zwei-Faktor-Anmeldung eingerichtet. Beim Anmelden brauchst Du ab jetzt zusätzlich einen Code aus Deiner App.</p>
@else
<p>Am {{ $when }} Uhr wurde für Dein Konto bei der Visualisierungs-Akademie die Zwei-Faktor-Anmeldung ausgeschaltet. Beim Anmelden genügt wieder das Passwort.</p>
@endif
<p>Warst Du das nicht? Dann kennt jemand Dein Passwort. Ändere es über «Passwort vergessen?» und gib uns Bescheid.</p>
@include('mail.partials.signature')
@endcomponent
