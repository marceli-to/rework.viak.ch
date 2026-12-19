import { ref } from 'vue';
import { fetchTwoFactor } from '@/api/twoFactor';

/**
 * The admin's two-factor status, **one copy for the whole dashboard**
 * ([[21-security]], *Two-factor for admins*): the banner in the shell reads it,
 * the profile's section and the MCP token form read and update it, so setting
 * it up in one place takes the banner away without a reload.
 *
 *   const { status, load, set } = useTwoFactor();
 *
 * `status` is `null` until the first answer, and stays `null` if there is
 * none: an admin whose rights rest cannot reach the endpoint, and the banner
 * has nothing to say to them anyway. `load()` asks once; `set()` takes the
 * answer of a call that changes it.
 */
const status = ref(null);
let asking = null;

function load(force = false) {
	if (force || !asking) {
		asking = fetchTwoFactor()
			.then((data) => (status.value = data))
			.catch(() => null);
	}

	return asking;
}

function set(data) {
	// The recovery codes ride along on the answer that creates them and are not status.
	const { recovery_codes: _codes, ...rest } = data;
	status.value = rest;
	asking = Promise.resolve(status.value);
}

export const useTwoFactor = () => ({ status, load, set });
