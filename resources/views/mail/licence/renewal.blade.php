{{--
	A rental's renewal reminder, sent by hand from the dashboard
	([[RentalRenewalReminder]], #83): the text as the admin left it, which
	starts as `mail/licence/renewal-text`.
--}}
@component('mail::message')
{!! $body !!}
@endcomponent
