<script setup>
import { computed, onMounted } from 'vue';
import { RouterLink } from 'vue-router';
import { useTwoFactor } from '@/composables/useTwoFactor';

/**
 * The reminder across every dashboard screen ([[21-security]], *Two-factor
 * for admins*): an admin without a second factor, while VIAK has named a day
 * and it has not come. From that day the rights rest and this screen is out
 * of reach, so there is nothing to show then.
 *
 * Gone the moment the profile's section reports it set up ([[useTwoFactor]]).
 */
const { status, load } = useTwoFactor();

onMounted(() => load());

const show = computed(() => status.value && !status.value.enabled && status.value.required_from && !status.value.required);
</script>

<template>
	<div v-if="show" role="status" class="mt-16 border border-warning bg-warning/10 px-16 py-12 text-md sm:text-lg">
		Bitte richte die Zwei-Faktor-Anmeldung bis {{ status.required_from }} ein. Danach ruhen Deine Admin-Rechte, bis sie eingerichtet ist.
		<RouterLink :to="{ name: 'profile' }" class="font-bold text-teal hover:text-black">Zum Profil</RouterLink>
	</div>
</template>
