{{--
	*Wiederherstellungscodes*: shown once, right after the first code
	([[TwoFactorSetupController::store]]). Each signs in once where the app is
	not at hand. Nothing shows them again; the dashboard makes a new set.

	**New, no legacy page**: the article and button of the login page.
--}}
<x-layout.site title="Wiederherstellungscodes" auth secret>
	<x-layout.article>
		<x-slot:aside>
			<h1 class="hidden font-bold text-teal sm:block">Wiederherstellungscodes</h1>
		</x-slot:aside>

		<x-ui.toast variant="success">Die Zwei-Faktor-Anmeldung ist eingerichtet.</x-ui.toast>

		<p class="mb-16 lg:mb-32">
			Bewahre diese Codes an einem sicheren Ort auf, etwa in Deinem Passwort-Manager. Jeder
			meldet Dich einmal an, wenn Deine App nicht zur Hand ist. Sie werden nur jetzt
			angezeigt.
		</p>

		<ul class="mb-32 font-mono text-lg font-bold text-teal sm:text-xl">
			@foreach ($codes as $code)
				<li>{{ $code }}</li>
			@endforeach
		</ul>

		<x-ui.button href="{{ $next }}" class="w-full">Weiter</x-ui.button>
	</x-layout.article>
</x-layout.site>
