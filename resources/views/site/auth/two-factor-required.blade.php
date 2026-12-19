{{--
	*Deine Admin-Rechte ruhen*: where an admin without a second factor lands
	from the switch date on ([[TwoFactorSetupController::required]]). The page
	mails the setup link on the way in.

	**New, no legacy page**: drawn as `forgot-password.blade.php` is, a
	paragraph, a toast for the status and one button.
--}}
<x-layout.site title="Zwei-Faktor-Anmeldung" auth>
	<x-layout.article>
		<x-slot:aside>
			<h1 class="hidden font-bold text-teal sm:block">Zwei-Faktor-Anmeldung</h1>
		</x-slot:aside>

		@if (session('status'))
			<x-ui.toast variant="success">{{ session('status') }}</x-ui.toast>
		@endif

		<p class="mb-16 lg:mb-32">
			Ein Admin-Konto braucht seit dem Stichtag eine Zwei-Faktor-Anmeldung. Bis Du sie
			eingerichtet hast, ruhen Deine Admin-Rechte; Dein Konto bleibt, wie es ist.
		</p>

		<p class="mb-32">
			@if ($sent)
				Wir haben Dir eben einen Link an <strong>{{ $email }}</strong> geschickt.
			@else
				Der Link an <strong>{{ $email }}</strong> ist unterwegs.
			@endif
			Öffne ihn in diesem Browser; er gilt eine Stunde.
		</p>

		<form method="POST" action="{{ route('two-factor.resend') }}" class="mb-16 lg:mb-32">
			@csrf

			<x-ui.button type="submit" class="w-full">Link noch einmal senden</x-ui.button>
		</form>
	</x-layout.article>
</x-layout.site>
