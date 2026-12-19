<script setup>
import { onMounted, ref } from 'vue';
import { createMcpToken, fetchMcpTokens, revokeMcpToken } from '@/api/mcpTokens';
import Button from '@/components/ui/Button.vue';
import Collapsible from '@/components/ui/Collapsible.vue';
import Field from '@/components/form/Field.vue';
import NoResults from '@/components/ui/NoResults.vue';
import { confirm } from '@/composables/useConfirm';
import { toast } from '@/composables/useToast';
import { useTwoFactor } from '@/composables/useTwoFactor';

/**
 * *MCP-Zugang* under *Mein Profil* ([[17-mcp]]): the admin's own tokens for
 * the MCP server, one per AI client, each revocable ([[McpTokenController]]).
 *
 * Shut, without a count (Marcel, 2026-11-26). A new token is shown
 * once, in a read-only field under the list, with the address to enter
 * beside it; Sanctum keeps only its hash, so there is no showing it again.
 *
 * And the two put together as Claude Code's command, to copy and paste into
 * a terminal: `--scope user` so it answers in every folder, not only the one
 * it was added in. Claude Code takes a bearer token; claude.ai and Claude
 * Desktop's connectors use OAuth instead and need no token from here: they
 * show under [[ConnectedApps]].
 *
 * **A token is made only after a code from the app**, and only by an admin who
 * has a second factor ([[TwoFactor]]); it lapses after 90 days, shown as
 * *gültig bis*. Without the second factor the form says so instead of asking
 * for a code that cannot exist ([[21-security]], *Two-factor for admins*).
 */
const tokens = ref([]);
const name = ref('');
const code = ref('');
const error = ref(null);
const codeError = ref(null);
const created = ref(null);
const busy = ref(false);

const { status, load } = useTwoFactor();

const endpoint = `${window.location.origin}/mcp`;

const command = (token) => `claude mcp add --scope user --transport http viak ${endpoint} --header "Authorization: Bearer ${token}"`;

async function copyCommand() {
	try {
		await navigator.clipboard.writeText(command(created.value));
		toast('Befehl kopiert');
	} catch {
		toast('Kopieren nicht möglich, bitte Token und Adresse von Hand eintragen', 'error');
	}
}

onMounted(async () => {
	tokens.value = await fetchMcpTokens();
	load();
});

async function create() {
	busy.value = true;
	error.value = null;
	codeError.value = null;
	try {
		const { data, token } = await createMcpToken(name.value, code.value);
		tokens.value.unshift(data);
		created.value = token;
		name.value = '';
		code.value = '';
	} catch (problem) {
		error.value = problem.errors?.name?.[0] ?? null;
		codeError.value = problem.errors?.code?.[0] ?? (error.value ? null : problem.message);
	} finally {
		busy.value = false;
	}
}

async function revoke(token) {
	if (!(await confirm('Bitte Widerruf bestätigen!', `«${token.name}» hat danach keinen Zugang mehr.`))) return;
	await revokeMcpToken(token.id);
	tokens.value = tokens.value.filter((item) => item.id !== token.id);
	toast('Zugang widerrufen');
}
</script>

<template>
	<div class="mt-48 lg:mt-64">
		<Collapsible>
			<template #title>MCP-Zugang</template>

			<p class="mt-16 text-md sm:text-lg lg:text-xl">
				Ein Token pro KI-Programm im Terminal (zum Beispiel Claude Code auf dem Büro-Laptop). Claude im Browser braucht keins, es meldet sich selbst an. Ein Token kann nur lesen: Veranstaltungen, Buchungen, offene Rechnungen und Lizenzbestellungen.
			</p>

			<article v-for="token in tokens" :key="token.id" class="mt-16 border-t border-black pt-8 leading-[1.5] sm:mt-32 sm:pt-16 sm:text-lg sm:leading-[1.4] lg:text-xl">
				<div class="sm:grid sm:grid-cols-12 sm:gap-16 lg:gap-40">
					<div class="sm:col-span-10">
						<div class="font-bold">{{ token.name }}</div>
						<div>erstellt {{ token.created_at }}, {{ token.last_used_at ? `zuletzt ${token.last_used_at}` : 'noch nie benutzt' }}<template v-if="token.expires_at">, gültig bis {{ token.expires_at }}</template></div>
					</div>
					<div class="mt-16 sm:col-span-2 sm:mt-0 sm:flex sm:justify-end">
						<Button variant="danger" @click="revoke(token)">Widerrufen</Button>
					</div>
				</div>
			</article>
			<NoResults v-if="!tokens.length">Noch kein Token erstellt.</NoResults>

			<!-- Inside the profile's form: Enter here creates the token, it does not save the profile. -->
			<p v-if="status && !status.enabled" class="mt-32 font-bold lg:mt-48">Ein Token gibt es erst, wenn Du die Zwei-Faktor-Anmeldung eingerichtet hast (Abschnitt darüber). Beim Erstellen fragen wir dann nach einem Code aus der App.</p>
			<div v-else class="mt-32 lg:mt-48" @keydown.enter.prevent="name.trim() && code.trim() && create()">
				<Field v-model="name" label="Bezeichnung" :error="error" hint="Wofür das Token ist, zum Beispiel «Claude, Laptop Büro». Es gilt 90 Tage." />
				<Field v-model="code" label="Code aus der App" :error="codeError" />
				<Button class="w-full" :disabled="busy || !name.trim() || !code.trim()" @click="create">Token erstellen</Button>
			</div>

			<div v-if="created" class="mt-32 lg:mt-48">
				<Field :model-value="created" label="Neues Token" readonly hint="Nur jetzt sichtbar. Kopieren und im KI-Programm eintragen; verloren heisst widerrufen und neu erstellen." />
				<Field :model-value="endpoint" label="Adresse des Servers" readonly />
				<Button class="mt-16 w-full" @click="copyCommand">Befehl für Claude Code kopieren</Button>
				<p class="mt-8 text-md text-gray-600 lg:text-lg">Im Terminal einfügen und ausführen. Danach kennt Claude Code den Server unter dem Namen «viak».</p>
			</div>
		</Collapsible>
	</div>
</template>
