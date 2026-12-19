<script setup>
import { RouterView } from 'vue-router';
import Header from '@/components/layout/Header.vue';
import TwoFactorBanner from '@/components/layout/TwoFactorBanner.vue';
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue';
import Progress from '@/components/ui/Progress.vue';
import Toast from '@/components/ui/Toast.vue';

/**
 * The shell ([[07-dashboard]]): the site's header with legacy's dashboard menu,
 * and the screen under it — inside the site's white 1200px column, which
 * `resources/views/dashboard.blade.php` draws.
 *
 * Between the two, [[TwoFactorBanner]]: the reminder to an admin who has not
 * set up the second factor yet.
 */
</script>

<template>
	<Progress />
	<Header />
	<TwoFactorBanner />
	<main class="pb-24 sm:pb-32">
		<RouterView />
	</main>
	<Toast />
	<ConfirmDialog />
</template>
