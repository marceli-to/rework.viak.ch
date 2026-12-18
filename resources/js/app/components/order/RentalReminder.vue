<script setup>
import { ref } from 'vue';
import { sendRenewalReminder } from '@/api/licenceOrders';
import { toast } from '@/composables/useToast';
import { shortDate } from '@/support/format';
import Editor from '@/components/form/Editor.vue';
import Button from '@/components/ui/Button.vue';
import Lightbox from '@/components/ui/Lightbox.vue';

/**
 * *Erinnerung senden*: the whole mail in one editor, as the server suggests
 * it ([[RentalRenewalReminder]]), to read and change before it goes
 * (2026-12-17; until then a confirm that only described it). What is written
 * here is for this one mail: the next reminder starts from the suggestion.
 *
 * A click beside the box does not close it, so a stray one loses no text.
 */
const props = defineProps({ row: { type: Object, required: true } });
const emit = defineEmits(['sent', 'close']);

const body = ref(props.row.mail.body);
const error = ref(null);
const sending = ref(false);

async function send() {
	sending.value = true;
	error.value = null;
	try {
		emit('sent', await sendRenewalReminder(props.row.uuid, body.value));
	} catch (problem) {
		error.value = problem.errors.body?.[0] ?? null;
		if (!error.value) toast(problem.message, 'error');
	} finally {
		sending.value = false;
	}
}
</script>

<template>
	<Lightbox title="Erinnerung senden" wide :close-on-backdrop="false" @close="emit('close')">
		<form @submit.prevent="send">
			<p class="mb-16 text-md sm:text-lg lg:text-xl">
				An: {{ row.customer.name }} ({{ row.customer.email }})
				<br />Betreff: {{ row.mail.subject }}
				<template v-if="row.reminded_at"><br />Letzte Erinnerung: {{ shortDate(row.reminded_at) }}</template>
			</p>
			<Editor v-model="body" label="Nachricht" required tall :error="error" />
			<div class="flex flex-col gap-12 sm:flex-row">
				<Button type="submit" class="sm:flex-1" :disabled="sending">{{ sending ? 'Wird gesendet …' : 'Senden' }}</Button>
				<Button variant="secondary" class="sm:flex-1" @click="emit('close')">Abbrechen</Button>
			</div>
		</form>
	</Lightbox>
</template>
