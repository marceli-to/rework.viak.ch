{{--
	*Zwei-Faktor-Anmeldung einrichten*: behind the mailed link
	([[TwoFactorSetupController::show]]). The QR code for the app, the key to
	type in where a camera is not at hand, and the first code.

	**New, no legacy page**: the article, field and button of the login page.
	The QR code is Fortify's own SVG, black on white, on a white square so it
	scans on the page's background as well.
--}}
<x-layout.site title="Zwei-Faktor-Anmeldung einrichten" auth secret>
	<x-layout.article>
		<x-slot:aside>
			<h1 class="hidden font-bold text-teal sm:block">Zwei-Faktor-Anmeldung einrichten</h1>
		</x-slot:aside>

		@if ($errors->any())
			<x-ui.toast>Es ist ein Fehler aufgetreten.</x-ui.toast>
		@endif

		<p class="mb-16 lg:mb-32">
			Scanne den Code mit einer Authenticator-App, etwa Google Authenticator, Microsoft
			Authenticator oder 1Password.
		</p>

		<div class="mb-16 inline-block bg-white p-16 lg:mb-32">{!! $qrCode !!}</div>

		<p class="mb-32">
			Ohne Kamera gibst Du in der App diesen Schlüssel ein:<br>
			<strong class="break-all font-mono">{{ $secret }}</strong>
		</p>

		<form method="POST" action="{{ route('two-factor.setup.store') }}" class="mb-16 lg:mb-32">
			@csrf

			<x-form.field name="code" label="Code aus der App" required
				inputmode="numeric" autocomplete="one-time-code" maxlength="10" />

			<x-ui.button type="submit" class="w-full">Bestätigen</x-ui.button>
		</form>
	</x-layout.article>
</x-layout.site>
