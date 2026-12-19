<script setup>
import { computed, onMounted, ref } from 'vue';
import {
	confirmTwoFactor,
	disableTwoFactor,
	forgetTrustedBrowser,
	forgetTrustedBrowsers,
	renewRecoveryCodes,
	startTwoFactor,
} from '@/api/twoFactor';
import Button from '@/components/ui/Button.vue';
import Collapsible from '@/components/ui/Collapsible.vue';
import Field from '@/components/form/Field.vue';
import NoResults from '@/components/ui/NoResults.vue';
import { confirm } from '@/composables/useConfirm';
import { toast } from '@/composables/useToast';
import { useTwoFactor } from '@/composables/useTwoFactor';

/**
 * *Zwei-Faktor-Anmeldung* under *Mein Profil* ([[21-security]], *Two-factor
 * for admins*; [[TwoFactorController]]): the authenticator app, its recovery
 * codes and the browsers that gave a code.
 *
 * Setup is two steps. *Einrichten* asks for a key and shows it as a QR code
 * and as text; nothing is asked at sign-in until the first code **confirms**
 * it. That answer carries the recovery codes, **shown once** — the server keeps
 * them but never returns them again — until the admin says they are saved.
 *
 * Once it is on, new recovery codes and switching it off each ask for a
 * current code. Switching off from the day it is a must makes the admin's
 * rights rest on the spot, so that asks first, and reloads: the server sends
 * the admin to the mailed setup. The status is shared with the banner and the
 * token form ([[useTwoFactor]]).
 *
 * Laid out as [[McpTokens]]: shut, no count, and inside the profile's form, so
 * Enter in a field is caught here instead of saving the profile.
 */
const { status, load, set } = useTwoFactor();

// The key and QR code of a setup that has been started and not yet confirmed.
const setup = ref(null);
// The recovery codes just made, until the admin has saved them.
const codes = ref(null);
// Which question is open under the status: 'codes' or 'off'.
const action = ref(null);
const code = ref('');
const error = ref(null);
const busy = ref(false);

onMounted(() => load());

const required = computed(() => Boolean(status.value?.required));

function ask(which) {
	action.value = action.value === which ? null : which;
	code.value = '';
	error.value = null;
}

/** Runs one call, keeping the code field's error and the button's busy state in one place. */
async function run(call) {
	busy.value = true;
	error.value = null;
	try {
		return await call();
	} catch (problem) {
		error.value = problem.errors?.code?.[0] ?? problem.message;
		return null;
	} finally {
		busy.value = false;
	}
}

async function start() {
	const started = await run(startTwoFactor);
	if (!started) return;
	setup.value = started;
	code.value = '';
}

async function confirmSetup() {
	const answer = await run(() => confirmTwoFactor(code.value));
	if (!answer) return;
	codes.value = answer.recovery_codes;
	set(answer);
	setup.value = null;
	code.value = '';
	toast('Zwei-Faktor-Anmeldung eingerichtet');
}

async function renew() {
	const answer = await run(() => renewRecoveryCodes(code.value));
	if (!answer) return;
	codes.value = answer.recovery_codes;
	set(answer);
	action.value = null;
	code.value = '';
}

async function switchOff() {
	if (required.value) {
		const sure = await confirm(
			'Bitte Ausschalten bestätigen!',
			'Die Zwei-Faktor-Anmeldung ist Pflicht. Schaltest Du sie aus, ruhen Deine Admin-Rechte sofort. Du kommst erst wieder ins Dashboard, wenn Du sie über den Link in einer E-Mail neu eingerichtet hast.',
		);
		if (!sure) return;
	}

	const done = await run(async () => {
		await disableTwoFactor(code.value);
		return true;
	});
	// The server redirects an admin whose rights now rest; one whose rights hold sees the section change.
	if (done) window.location.reload();
}

async function copyCodes() {
	try {
		await navigator.clipboard.writeText(codes.value.join('\n'));
		toast('Codes kopiert');
	} catch {
		toast('Kopieren nicht möglich, bitte die Codes von Hand abschreiben', 'error');
	}
}

async function forget(browser) {
	await forgetTrustedBrowser(browser.id);
	status.value.trusted_browsers = status.value.trusted_browsers.filter((item) => item.id !== browser.id);
	toast('Browser vergessen');
}

async function forgetAll() {
	if (!(await confirm('Bitte Vergessen bestätigen!', 'Bei der nächsten Anmeldung fragt jeder Browser wieder nach einem Code, auch dieser.'))) return;
	await forgetTrustedBrowsers();
	status.value.trusted_browsers = [];
	toast('Alle Browser vergessen');
}
</script>

<template>
	<div class="mt-48 lg:mt-64">
		<Collapsible>
			<template #title>Zwei-Faktor-Anmeldung</template>

			<p class="mt-16 text-md sm:text-lg lg:text-xl">
				Bei der Anmeldung fragen wir zusätzlich nach einem Code aus einer Authenticator-App auf Deinem Telefon (zum Beispiel Google Authenticator, Microsoft Authenticator oder 1Password).
			</p>

			<template v-if="status">
				<p v-if="!status.enabled && status.required_from && !status.required" class="mt-16 font-bold text-warning">
					Pflicht ab {{ status.required_from }}. Danach ruhen Deine Admin-Rechte, bis sie eingerichtet ist.
				</p>

				<!-- Not set up -->
				<div v-if="!status.enabled" class="mt-32 lg:mt-48" @keydown.enter.prevent>
					<Button v-if="!setup" class="w-full" :disabled="busy" @click="start">Einrichten</Button>
					<p v-if="error && !setup" class="pt-8 text-md text-danger lg:text-lg">{{ error }}</p>

					<template v-if="setup">
						<p class="text-md sm:text-lg lg:text-xl">
							Scanne den QR-Code mit der App oder tippe den Schlüssel von Hand ein. Danach gibt die App einen sechsstelligen Code an: Gib ihn unten ein.
						</p>
						<!-- White behind it, whatever the page is: a QR code on any other ground does not scan. -->
						<div class="mt-16 size-208 bg-white p-8 [&_svg]:size-full" v-html="setup.qr_code" />
						<Field :model-value="setup.secret" label="Schlüssel" readonly class="mt-16" />
						<div @keydown.enter.prevent="code.trim() && confirmSetup()">
							<Field v-model="code" label="Code aus der App" :error="error" />
							<Button class="w-full" :disabled="busy || !code.trim()" @click="confirmSetup">Bestätigen</Button>
						</div>
					</template>
				</div>

				<!-- Set up -->
				<template v-else>
					<p class="mt-16 text-md sm:text-lg lg:text-xl">
						<strong class="text-success">Eingerichtet.</strong>
						Noch {{ status.recovery_codes_left }} von 8 Wiederherstellungscodes übrig. Mit einem Code meldest Du Dich an, wenn Du die App nicht zur Hand hast; jeder gilt einmal.
					</p>

					<div v-if="codes" class="mt-32 border border-warning p-16 lg:mt-48">
						<p class="font-bold">Speichere diese Codes jetzt.</p>
						<p class="mt-8 text-md lg:text-lg">Sie werden nur dieses eine Mal angezeigt, zum Beispiel im Passwortmanager. Wer sie hat, kommt ohne die App hinein.</p>
						<ul class="mt-16 font-mono text-lg lg:text-xl">
							<li v-for="item in codes" :key="item">{{ item }}</li>
						</ul>
						<div class="mt-16 flex flex-col gap-12 sm:flex-row">
							<Button variant="secondary" @click="copyCodes">Kopieren</Button>
							<Button @click="codes = null">Ich habe sie gespeichert</Button>
						</div>
					</div>

					<div class="mt-32 flex flex-col gap-12 sm:flex-row lg:mt-48">
						<Button variant="secondary" @click="ask('codes')">Neue Wiederherstellungscodes</Button>
						<Button variant="danger" @click="ask('off')">Ausschalten</Button>
					</div>

					<div v-if="action" class="mt-32 lg:mt-48" @keydown.enter.prevent="code.trim() && (action === 'codes' ? renew() : switchOff())">
						<p class="mb-16 text-md sm:text-lg lg:text-xl">
							<template v-if="action === 'codes'">Die bisherigen Codes gelten danach nicht mehr. Zur Bestätigung ein Code aus der App.</template>
							<template v-else-if="required">Die Zwei-Faktor-Anmeldung ist Pflicht: Danach ruhen Deine Admin-Rechte sofort, bis Du sie über einen Link in einer E-Mail neu einrichtest.</template>
							<template v-else>Danach meldest Du Dich wieder nur mit dem Passwort an. Zur Bestätigung ein Code aus der App.</template>
						</p>
						<Field v-model="code" label="Code aus der App" :error="error" />
						<Button v-if="action === 'codes'" class="w-full" :disabled="busy || !code.trim()" @click="renew">Neue Codes erstellen</Button>
						<Button v-else variant="danger" class="w-full" :disabled="busy || !code.trim()" @click="switchOff">Ausschalten</Button>
					</div>
				</template>

				<!-- Trusted browsers -->
				<template v-if="status.enabled">
					<h3 class="mt-48 font-bold lg:mt-64">Vertraute Browser</h3>
					<p class="mt-8 text-md sm:text-lg lg:text-xl">In einem Browser, in dem Du einen Code eingegeben hast, bleibst Du 30 Tage lang angemeldet. Vergessen meldet ihn sofort ab.</p>

					<article v-for="browser in status.trusted_browsers" :key="browser.id" class="mt-16 border-t border-black pt-8 leading-[1.5] sm:mt-32 sm:pt-16 sm:text-lg sm:leading-[1.4] lg:text-xl">
						<div class="sm:grid sm:grid-cols-12 sm:gap-16 lg:gap-40">
							<div class="sm:col-span-10">
								<div class="font-bold">{{ browser.label }}<template v-if="browser.current"> (dieser Browser)</template></div>
								<div>zuletzt {{ browser.last_used_at }}, vertraut bis {{ browser.expires_at }}</div>
							</div>
							<div class="mt-16 sm:col-span-2 sm:mt-0 sm:flex sm:justify-end">
								<Button variant="danger" @click="forget(browser)">Vergessen</Button>
							</div>
						</div>
					</article>
					<NoResults v-if="!status.trusted_browsers.length">Kein Browser vertraut.</NoResults>

					<Button v-if="status.trusted_browsers.length > 1" variant="secondary" class="mt-32 w-full" @click="forgetAll">Alle vergessen</Button>
				</template>
			</template>
		</Collapsible>
	</div>
</template>
