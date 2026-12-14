<script setup>
import { onMounted, ref } from 'vue';
import { fetchHeardFrom } from '@/api/customers';
import Badge from '@/components/ui/Badge.vue';
import Collapsible from '@/components/ui/Collapsible.vue';
import NoResults from '@/components/ui/NoResults.vue';

/**
 * *Aufmerksam geworden durch*: the answers to the question on the
 * confirmation page, counted ([[HeardFromController]], [[11-tracking]]).
 * Closed, under the two customer lists. Each option once with its count as a
 * badge, then what was typed behind *Andere*.
 */
const report = ref(null);

onMounted(async () => {
	try {
		report.value = await fetchHeardFrom();
	} catch {
		// The customer lists above carry the page; this report is an extra.
	}
});
</script>

<template>
	<Collapsible v-if="report" :count="report.total">
		<template #title>Aufmerksam geworden durch</template>

		<article v-for="option in report.options" :key="option.key" class="mt-16 border-t border-black pt-8 leading-[1.5] sm:mt-32 sm:pt-16 sm:text-lg sm:leading-[1.4] lg:text-xl">
			<div class="flex items-center justify-between gap-16">
				<span>{{ option.label }}</span>
				<Badge>{{ option.count }}</Badge>
			</div>
			<ul v-if="option.key === 'andere' && report.other.length" class="mt-8 text-md text-gray-600 lg:text-lg">
				<li v-for="answer in report.other" :key="answer.text">{{ answer.text }}<template v-if="answer.count > 1"> ({{ answer.count }})</template></li>
			</ul>
		</article>
		<NoResults v-if="!report.total">Noch keine Antworten.</NoResults>
	</Collapsible>
</template>
