<script setup>
import { onMounted, ref } from 'vue';
import { useRoute } from 'vue-router';
import { fetchCourseEvents } from '@/api/courses';
import { returnTo } from '@/router';
import { courseNumber } from '@/support/format';
import ArticleText from '@/components/layout/ArticleText.vue';
import BackLink from '@/components/ui/BackLink.vue';
import Collapsible from '@/components/ui/Collapsible.vue';
import EventRow from '@/components/course/EventRow.vue';
import Loading from '@/components/ui/Loading.vue';
import NoResults from '@/components/ui/NoResults.vue';

/**
 * *Alle Veranstaltungen* of one course — legacy's `course/event/Index.vue`
 * ([[07-dashboard]], [[Admin\EventController::index]]), reached by the arrow
 * under a course on *Kurse*.
 *
 * Its three lists as legacy has them: *Bevorstehende* open, *Vergangene* and
 * *Abgesagte* shut, each with its count. Every row keeps *Bearbeiten*: legacy
 * hid it on a closed or cancelled date, but the edit screen is where a close
 * made by mistake is undone.
 */
const route = useRoute();

const page = ref(null);
const error = ref(null);

const lists = [
	{ key: 'upcoming', title: 'Bevorstehende Veranstaltungen', expanded: true },
	{ key: 'past', title: 'Vergangene Veranstaltungen' },
	{ key: 'cancelled', title: 'Abgesagte Veranstaltungen' },
];

onMounted(async () => {
	try {
		page.value = await fetchCourseEvents(route.params.uuid);
	} catch (problem) {
		error.value = problem.message;
	}
});
</script>

<template>
	<p v-if="error" class="text-danger">{{ error }}</p>
	<Loading v-else-if="!page" />

	<section v-else>
		<ArticleText>
			<template #aside>
				<h1 class="font-bold text-teal">Veranstaltungen für<br />{{ courseNumber(page.course.number) }} {{ page.course.title }}</h1>
				<BackLink :to="returnTo({ name: 'courses' })" />
			</template>
		</ArticleText>

		<div class="mt-32 sm:mt-48">
			<Collapsible v-for="list in lists" :key="list.key" :expanded="list.expanded" :count="page[list.key].length">
				<template #title>{{ list.title }}</template>
				<EventRow v-for="event in page[list.key]" :key="event.uuid" :event="event" />
				<NoResults v-if="!page[list.key].length">Es sind keine Veranstaltungen vorhanden.</NoResults>
			</Collapsible>
		</div>
	</section>
</template>
