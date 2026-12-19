import client from './client';

/**
 * The signed-in admin's second factor ([[TwoFactorController]]): the status,
 * the setup in two steps (a key, then a first code), new recovery codes and
 * switching it off, and the browsers that gave a code and are not asked again.
 */
export const fetchTwoFactor = () => client.get('/admin/profile/two-factor').then((r) => r.data.data);
export const startTwoFactor = () => client.post('/admin/profile/two-factor').then((r) => r.data.data);
export const confirmTwoFactor = (code) => client.post('/admin/profile/two-factor/confirm', { code }).then((r) => r.data.data);
export const renewRecoveryCodes = (code) => client.post('/admin/profile/two-factor/recovery-codes', { code }).then((r) => r.data.data);
export const disableTwoFactor = (code) => client.delete('/admin/profile/two-factor', { data: { code } });

export const forgetTrustedBrowser = (id) => client.delete(`/admin/profile/trusted-browsers/${id}`);
export const forgetTrustedBrowsers = () => client.delete('/admin/profile/trusted-browsers');
