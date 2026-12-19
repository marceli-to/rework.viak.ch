{{--
	*Code eingeben*: the second step of a sign-in with two-factor
	([[ChallengeUnlessTrusted]], [[21-security]], *Two-factor for admins*).

	**New, no legacy page**: drawn as the login page is (`login.blade.php`,
	from `auth/login.blade.php` and `form/_layout.scss`), the same article,
	field, button and helper link, so nothing here is a value of its own.

	The recovery code is a second form behind a `<details>`, not a toggle in
	script: it posts to the same place, and Fortify takes whichever field came.
--}}
<x-layout.site title="Code eingeben" auth>
	<x-layout.article>
		<x-slot:aside>
			<h1 class="hidden font-bold text-teal sm:block">Code eingeben</h1>
		</x-slot:aside>

		@if ($errors->any())
			<x-ui.toast>Es ist ein Fehler aufgetreten.</x-ui.toast>
		@endif

		<p class="mb-32">
			Gib den sechsstelligen Code aus Deiner Authenticator-App ein. Danach bleibst Du in
			diesem Browser 30 Tage lang angemeldet.
		</p>

		<form method="POST" action="{{ route('two-factor.login.store') }}" class="mb-16 lg:mb-32">
			@csrf

			<x-form.field name="code" label="Code" required autofocus
				inputmode="numeric" autocomplete="one-time-code" maxlength="10" />

			<x-ui.button type="submit" class="w-full">Anmelden</x-ui.button>
		</form>

		<details @if ($errors->has('recovery_code')) open @endif>
			<summary class="inline-block cursor-pointer text-md italic hover:underline hover:underline-offset-1 sm:text-lg lg:text-xl">
				App nicht zur Hand? Wiederherstellungscode verwenden
			</summary>

			<form method="POST" action="{{ route('two-factor.login.store') }}" class="mt-16 mb-16 lg:mt-32 lg:mb-32">
				@csrf

				<x-form.field name="recovery_code" label="Wiederherstellungscode" required autocomplete="off" />

				<x-ui.button type="submit" class="w-full">Anmelden</x-ui.button>
			</form>
		</details>
	</x-layout.article>
</x-layout.site>
