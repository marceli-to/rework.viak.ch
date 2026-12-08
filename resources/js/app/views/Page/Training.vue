<script setup>
import { onMounted, ref } from 'vue';
import { fetchPageContent, fetchPageTestimonials, savePageContent, savePageTestimonials } from '@/api/pages';
import { toast } from '@/composables/useToast';
import Button from '@/components/ui/Button.vue';
import Collapsible from '@/components/ui/Collapsible.vue';
import Editor from '@/components/form/Editor.vue';
import Field from '@/components/form/Field.vue';
import ListHeader from '@/components/list/ListHeader.vue';
import Loading from '@/components/ui/Loading.vue';
import TestimonialPicker from '@/components/testimonial/TestimonialPicker.vue';

/**
 * *Seiteninhalte → Firmenschulung* ([[Page]]), drawn as *Startseite* is: the
 * page's heading and text ([[TrainingSchema]], Oliver 2026-12-08: he looked
 * for it here) and the testimonials under *Kundenmeinungen*, each in a
 * collapsible with its own *Speichern*.
 */
const copy = ref({ heading: '', text: '' });
const testimonials = ref([]);
const picked = ref([]);
const errors = ref({});
const loading = ref(true);
const saving = ref(null);
const error = ref(null);

onMounted(async () => {
	try {
		const [content, data] = await Promise.all([fetchPageContent('firmenschulung'), fetchPageTestimonials('firmenschulung')]);
		copy.value = { heading: content.heading, text: content.text };
		testimonials.value = data.testimonials;
		picked.value = data.picked;
	} catch (problem) {
		error.value = problem.message;
	} finally {
		loading.value = false;
	}
});

/** One part at a time: `which` is the collapsible whose button was pressed. */
async function save(which) {
	saving.value = which;
	if (which === 'copy') errors.value = {};
	try {
		if (which === 'copy') await savePageContent('firmenschulung', copy.value);
		else await savePageTestimonials('firmenschulung', picked.value);
		toast('Gespeichert');
	} catch (problem) {
		if (which === 'copy') errors.value = problem.errors ?? {};
		toast(Object.keys(problem.errors ?? {}).length ? 'Bitte die markierten Felder prüfen.' : problem.message, 'error');
	} finally {
		saving.value = null;
	}
}
</script>

<template>
	<section>
		<ListHeader title="Firmenschulung" />

		<p v-if="error" class="mt-32 text-danger">{{ error }}</p>
		<Loading v-else-if="loading" class="mt-32" />

		<div v-else class="mt-32">
			<Collapsible :invalid="Boolean(errors.heading || errors.text)">
				<template #title>Text</template>
				<div class="mt-16">
					<Field v-model="copy.heading" label="Titel" required :error="errors.heading?.[0]" />
					<Editor v-model="copy.text" label="Text" required :error="errors.text?.[0]" />
					<Button class="mt-32 w-full" :disabled="saving === 'copy'" @click="save('copy')">{{ saving === 'copy' ? 'Wird gespeichert …' : 'Speichern' }}</Button>
				</div>
			</Collapsible>

			<Collapsible :count="picked.length">
				<template #title>Kundenmeinungen</template>
				<TestimonialPicker v-model="picked" :testimonials="testimonials" class="mt-16" />
				<Button class="mt-32 w-full" :disabled="saving === 'testimonials'" @click="save('testimonials')">{{ saving === 'testimonials' ? 'Wird gespeichert …' : 'Speichern' }}</Button>
			</Collapsible>
		</div>
	</section>
</template>
