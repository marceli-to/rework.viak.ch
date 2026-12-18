@php
	/* The dialog reopens itself when the address it was submitting came back
	   invalid — otherwise the redirect lands on a closed dialog with the errors
	   hidden behind it. Keyed on the form's own fields, so an `invoice_address`
	   error from the step itself does not open it. */
	$addressFields = ['first_name', 'last_name', 'company', 'extra_line', 'street', 'street_no', 'zip', 'city', 'country_code', 'email'];
	$formFailed = $errors->hasAny($addressFields);
@endphp

<x-layout.site title="Mein Warenkorb" auth>
	{{--
		Step 2 of 4, from `frontend/checkout/views/User.vue` and its
		`AddressForm.vue` ([[09-public-site]]).

		**Server-rendered, where legacy made two API calls to draw it.**
		`User.vue` fetches `/api/student` and then `/api/basket` before it can
		show a screen whose every value the server already had — the customer's
		own address, their saved invoice addresses, and which one they picked.
		Here the controller hands all three to the view, and the only JavaScript
		is the checkbox that reveals the picker and the dialog that adds to it.
	--}}

	{{-- Legacy raises this as a toast rather than a field error:
	     `$toast.open({ message: 'Bitte Rechnungsadresse auswählen', type:
	     'error' })`, from its own client-side check. Ours comes back off a
	     redirect, in the same bar. --}}
	@error('invoice_address')
		<x-ui.toast>{{ $message }}</x-ui.toast>
	@enderror

	<article class="relative">
		<aside>
			<h1 class="hidden font-bold text-teal sm:block">Mein Warenkorb</h1>
		</aside>
	</article>

	{{-- `begin_checkout` for Google, once per basket ([[19-conversion-tracking]]). --}}
	<div hidden x-data x-init="$store.basket.beginCheckout()"></div>

	<div class="mt-48 lg:mt-64"
		x-data="{
			separate: {{ $selected || $errors->has('invoice_address') || $formFailed ? 'true' : 'false' }},
			dialog: {{ $formFailed ? 'true' : 'false' }},
		}">

		{{-- Same header as the basket, and the same 1.3 it has to say out loud
		     (`resources/css/README.md`). --}}
		<header class="sm:grid sm:grid-cols-12 sm:gap-16 sm:text-lg lg:gap-40 lg:text-xl">
			<div class="mb-8 sm:col-span-4"><strong class="font-bold">Schritt 2/4</strong></div>
			<div class="mb-8 sm:col-span-8"><h2 class="font-bold">Kontakt</h2></div>
		</header>

		{{--
			`.stacked-list-item` — `%stacked-list` with nothing added, so the
			same rule and rhythm as the basket's rows: 16/8, 32/16 from `sm`, a
			1px black rule, 1.5 then 1.4 on 16/18px type.
		--}}
		<div class="mt-16 border-t border-black pt-8 leading-[1.5] sm:mt-32 sm:pt-16 sm:text-lg sm:leading-[1.4] lg:text-xl">
			<div class="sm:grid sm:grid-cols-12 sm:gap-16 lg:gap-40">
				{{-- *Kursteilnehmer* with a course in the basket; a basket of
				     licences only has no participant, so it is *Adresse*, as on
				     the summary. The RAV passage below follows it. --}}
				<div class="sm:col-span-4"><strong class="font-bold" x-text="$store.basket.items.length ? 'Kursteilnehmer' : 'Adresse'">Kursteilnehmer</strong></div>
				<div class="sm:col-span-8">
					{{-- Legacy prints this through `v-html` from an accessor
					     that builds `<br>`s into a string. Lines here — the
					     same lines ([[UserAddress]]). --}}
					@foreach ($user->addressLines() as $line)
						{{ $line }}@if (! $loop->last)<br>@endif
					@endforeach
				</div>
			</div>
		</div>

		<form method="POST" action="{{ \App\Support\SiteUrl::checkout('address') }}"
			class="mt-16 border-t border-black pt-8 leading-[1.5] sm:mt-32 sm:pt-16 sm:text-lg sm:leading-[1.4] lg:text-xl">
			@csrf

			<div class="sm:grid sm:grid-cols-12 sm:gap-16 lg:gap-40">
				<div class="sm:col-span-4">
					<strong class="font-bold">Rechnungsadresse</strong>

					{{-- `.text-xsmall` is 12/14/16 and sets a size and nothing
					     else, so it inherits the row's line height — which is
					     why no `leading-*` belongs here even though the sizes
					     bring Tailwind's own with them. `mt-4x`.

					     **The phone gets the tablet's 14px** rather than 12
					     (Marcel, 2026-09-22). This is the longest passage on the
					     checkout and the only one a customer has to act on — it
					     tells a RAV client whose address to put in — and a
					     phone is where it is hardest to read. --}}
					{{-- Shortened to VIAK's wording (Oliver, 2026-12-08); legacy's
					     passage was twice as long. --}}
					<p x-show="$store.basket.items.length" class="mt-16 text-md leading-[inherit] lg:text-lg">
						Falls Ihre Kursteilnahme vom RAV bezahlt wird, erfassen Sie als alternative
						Rechnungsadresse die des RAVs, welche die Teilnahme übernimmt. Sie müssen
						die Rechnung nicht bezahlen.
					</p>
				</div>

				<div class="sm:col-span-8">
					{{--
						**Checked means "a different address"** and starts
						unticked: *Alternative Rechnungsadresse erfassen* (Oliver,
						2026-12-08). Legacy's control was inverted, *entspricht
						Teilnehmer-Adresse* ticked by default, ticking it *hid* the
						picker. Most customers never touch it either way: 126 of
						710 bookings use a separate address. The box itself posts
						nothing the server reads; the picked `invoice_address` is
						the answer.
					--}}
					{{-- 24px above it on a phone, where the RAV passage is
					     directly overhead rather than in the column beside it
					     (Marcel, 2026-09-22). At `sm` the two are in different
					     columns and there is nothing to be spaced from. --}}
					<div class="mb-12 max-sm:mt-24">
						<x-form.checkbox id="separate_address" name="separate_address"
							x-bind:checked="separate"
							@change="separate = ! separate">
							<em class="italic">Alternative Rechnungsadresse erfassen</em>
						</x-form.checkbox>
					</div>

					{{--
						`x-if`, not `x-show`. **A hidden `<select>` still posts
						its value** — `display: none` is not `disabled` — so
						unticking *Alternative Rechnungsadresse erfassen* after
						picking an address would have billed the employer anyway. Taking it
						out of the DOM is the version that cannot be wrong.
					--}}
					<template x-if="separate">
						<div>
							@if ($addresses->isNotEmpty())
								<x-form.select
									name="invoice_address"
									placeholder="Bitte wählen..."
									:value="$selected?->uuid"
									:options="$addresses->mapWithKeys(fn ($address) => [$address->uuid => $address->summary()])->all()"
								/>
							@endif

							{{-- `mt-1x sm:mt-3x`, and `.link-underline` is a
							     1px underline 3px down that goes away on
							     hover. --}}
							{{-- `.text-xsmall` again, and the phone again gets the
							     tablet's 14px rather than 12 (Marcel,
							     2026-09-22) — the same call as the RAV passage
							     above, and for the same reason: these two are
							     the only controls in the block and one of them
							     opens a form. --}}
							<div class="mt-4 flex justify-between sm:mt-12">
								{{-- **No plus icon**, where legacy sets a 12px one
								     8px to the left (Marcel, 2026-09-22). The
								     word already says what the control does, and
								     it is the only icon anywhere in the checkout
								     — it read as decoration rather than as
								     meaning. Its Blade component went with it;
								     the set is back to the split
								     `resources/css/README.md` describes. --}}
								<button type="button" @click="dialog = true"
									class="text-md underline decoration-1 underline-offset-[3px] hover:no-underline lg:text-lg">
									Adresse erfassen
								</button>

								{{-- The portal's own address list, which is where
								     this has always meant to go — it pointed at
								     `/dashboard` while there was nothing better
								     ([[09-public-site]]). It leaves the checkout;
								     the session keeps the answers, and *Adresse
								     erfassen* beside it is the way to stay. --}}
								<a href="{{ \App\Support\SiteUrl::customerPortal() }}"
									class="text-md underline decoration-1 underline-offset-[3px] hover:no-underline lg:text-lg">
									Adressen verwalten
								</a>
							</div>
						</div>
					</template>
				</div>
			</div>

			{{--
				*Lizenzen senden an* (#46, [[13-checkout]]), only when the basket
				holds a licence, which only the browser knows: `x-if`, so the
				field is not posted otherwise. Empty means the account's own
				address, which is the placeholder. Kept on the account, so the
				next order asks with the answer filled in.
			--}}
			<template x-if="$store.basket.licences.length">
				<div class="mt-16 border-t border-black pt-8 sm:mt-32 sm:pt-16">
					<div class="sm:grid sm:grid-cols-12 sm:gap-16 lg:gap-40">
						<div class="sm:col-span-4">
							<strong class="font-bold">Lizenzen senden an</strong>
							<p class="mt-16 text-md leading-[inherit] lg:text-lg">
								Leer lassen, wenn die Lizenzen an deine eigene E-Mail-Adresse gehen sollen.
							</p>
						</div>
						<div class="max-sm:mt-24 sm:col-span-8">
							<input type="email" name="licence_email" value="{{ old('licence_email', $user->licence_email) }}"
								placeholder="{{ $user->email }}" autocomplete="email"
								class="block w-full border-b border-black bg-transparent py-4 outline-hidden focus:border-teal">
							@error('licence_email')
								<div class="mt-4 text-md text-danger">{{ $message }}</div>
							@enderror
						</div>
					</div>
				</div>
			</template>

			{{--
				`.stacked-list-footer` again, but with **both** halves this
				time: its `> div` is `span-6`, the first pushed left and the
				second right. `btn-previous` is `btn-next` with the arrow on the
				other side and the span's margin on the other edge.
			--}}
			<footer class="mt-32 grid grid-cols-12 gap-16 border-t-2 border-gray-400 sm:mt-48 lg:gap-40">
				<div class="col-span-6 flex justify-start">
					<a href="{{ \App\Support\SiteUrl::checkout('basket') }}"
						class="flex items-center py-12 leading-none transition-colors hover:text-teal sm:py-16 sm:text-xl lg:text-3xl">
						<x-icon.arrow-left />
						<span class="ml-8 sm:ml-12">Zurück</span>
					</a>
				</div>
				<div class="col-span-6 flex justify-end">
					<button type="submit"
						class="flex items-center py-12 leading-none transition-colors hover:text-teal sm:py-16 sm:text-xl lg:text-3xl">
						<span class="mr-8 sm:mr-12">Weiter</span>
						<x-icon.arrow-right />
					</button>
				</div>
			</footer>
		</form>

		{{--
			*Adresse erfassen*, in `.lightbox` — the bigger overlay, because
			this is a form rather than a question. Inside the step's `x-data`
			so it shares `dialog`; it is `position: fixed`, so where it sits in
			the document does not decide where it appears.

			**A real form post**, where legacy calls `/api/student/address` and
			splices the answer into the select. So the step works the way every
			other form on this site does, a validation error comes back through
			the session, and `StoreAddressRequest` is the same rule set the API
			uses. The new address is selected on return, which is the only
			reason to be typing one here.
		--}}
		<x-ui.lightbox title="Adresse erfassen" show="dialog" close="dialog = false">
			<form method="POST" action="{{ \App\Support\SiteUrl::checkout('address').'/new' }}">
				@csrf

				<div class="sm:grid sm:grid-cols-12 sm:gap-16 lg:gap-40">
					<div class="sm:col-span-6"><x-form.field name="first_name" label="Vorname" /></div>
					<div class="sm:col-span-6"><x-form.field name="last_name" label="Nachname" /></div>
				</div>

				{{-- The same either/or the portal's form states — one
				     [[StoreAddressRequest]] behind both, so one rule to say. --}}
				<x-form.field name="company" label="Firma"
					hint="Vor- und Nachname oder Firma angeben." />

				{{-- Strasse/Nr. and PLZ/Ort are `span-6` with **no breakpoint**
				     in legacy, so they sit side by side on a phone too — unlike
				     Vorname/Nachname above, which are `sm:span-6`. --}}
				{{-- Zusatz and E-Mail are for a RAV's address, which has a
				     Postfach or Scancenter where a street would be, and whose
				     e-mail is printed on the invoice (Oliver, 2026-12-08). Not in
				     legacy; the street is optional since. --}}
				<x-form.field name="extra_line" label="Zusatz" maxlength="70"
					hint="Zum Beispiel Postfach oder Scancenter." />

				<div class="grid grid-cols-12 gap-16 lg:gap-40">
					<div class="col-span-6"><x-form.field name="street" label="Strasse" /></div>
					<div class="col-span-6"><x-form.field name="street_no" label="Nr." maxlength="5" /></div>
				</div>

				<div class="grid grid-cols-12 gap-16 lg:gap-40">
					<div class="col-span-6"><x-form.field name="zip" label="PLZ" required maxlength="10" /></div>
					<div class="col-span-6"><x-form.field name="city" label="Ort" required /></div>
				</div>

				<x-form.select name="country_code" label="Land" required
					:value="old('country_code', 'ch')"
					:options="$countries->mapWithKeys(fn ($country) => [$country->code => $country->name])->all()"
				/>

				<x-form.field name="email" type="email" label="E-Mail"
					hint="Steht auf der Rechnung unter der Adresse." />

				{{--
					`form-group` with `flex direction-column items-center`.

					**Speichern is full width**, measured 566px in a 570px box on
					production — `.btn-primary` extends `%btn-full-width`, and
					`align-items: center` does not stop a `width: 100%` child
					filling its container. Ours shrink-wrapped to its label at
					desktop, because `x-ui.button` is only full width below
					`sm` (Marcel, 2026-09-22).

					*Abbrechen* sits **16px** under it at every width. The markup
					says `mt-4x lg:mt-6x`, but no `lg:` spacing class is ever
					generated in that codebase — measured 16px at 1717px.
				--}}
				<div class="mb-16 flex flex-col items-center lg:mb-32">
					<x-ui.button type="submit" class="w-full">Speichern</x-ui.button>

					<button type="button" @click="dialog = false"
						class="mt-16 text-md underline decoration-1 underline-offset-[3px] hover:no-underline lg:text-lg">
						Abbrechen
					</button>
				</div>
			</form>
		</x-ui.lightbox>
	</div>
</x-layout.site>
