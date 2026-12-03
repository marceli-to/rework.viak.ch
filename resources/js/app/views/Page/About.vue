<script setup>
import { onMounted, ref } from 'vue';
import { fetchPageContent, savePageContent } from '@/api/pages';
import { toast } from '@/composables/useToast';
import Button from '@/components/ui/Button.vue';
import Editor from '@/components/form/Editor.vue';
import Field from '@/components/form/Field.vue';
import ListHeader from '@/components/list/ListHeader.vue';
import Loading from '@/components/ui/Loading.vue';

/**
 * *Seiteninhalte → Über uns* ([[Page]]): the sublead under the page's title
 * and the text beside it ([[AboutSchema]], `Page::for('about')`), Oliver
 * 2026-12-03. One form, as the homepage's *Über uns* block is; the team and
 * the experts below it on the page are edited under Team and Experten.
 */
const form = ref({ lead: '', text: '' });
const errors = ref({});
const loading = ref(true);
const saving = ref(false);
const error = ref(null);

onMounted(async () => {
	try {
		const content = await fetchPageContent('about');
		form.value = { lead: content.lead, text: content.text };
	} catch (problem) {
		error.value = problem.message;
	} finally {
		loading.value = false;
	}
});

async function save() {
	saving.value = true;
	errors.value = {};
	try {
		await savePageContent('about', form.value);
		toast('Gespeichert');
	} catch (problem) {
		errors.value = problem.errors ?? {};
		toast(Object.keys(errors.value).length ? 'Bitte die markierten Felder prüfen.' : problem.message, 'error');
	} finally {
		saving.value = false;
	}
}
</script>

<template>
	<section>
		<ListHeader title="Über uns" />

		<p v-if="error" class="mt-32 text-danger">{{ error }}</p>
		<Loading v-else-if="loading" class="mt-32" />

		<div v-else class="mt-32">
			<Field v-model="form.lead" label="Sublead" required :error="errors.lead?.[0]" />
			<Editor v-model="form.text" label="Text" required :error="errors.text?.[0]" />
			<Button class="mt-32 w-full" :disabled="saving" @click="save">{{ saving ? 'Wird gespeichert …' : 'Speichern' }}</Button>
		</div>
	</section>
</template>
