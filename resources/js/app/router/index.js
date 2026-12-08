import { createRouter, createWebHistory } from 'vue-router';
import { done, start } from '@/composables/useProgress';

const Pending = () => import('@/views/Pending.vue');

/**
 * The dashboard's screens ([[07-dashboard]]). German paths, as the site's are.
 *
 * Everything legacy's menu offers is routed from the start; what is not built
 * yet renders `Pending` under its own title, and each one is replaced by its
 * view as the build order reaches it.
 */
const pending = (path, name, title) => ({ path: `/dashboard/${path}`, name, component: Pending, meta: { title } });

const routes = [
	{ path: '/dashboard', redirect: { name: 'courses' } },
	{
		path: '/dashboard/kurse',
		name: 'courses',
		component: () => import('@/views/Course/Index.vue'),
		meta: { title: 'Kurse' },
	},

	{
		path: '/dashboard/kurs/erfassen',
		name: 'course.create',
		component: () => import('@/views/Course/Form.vue'),
		meta: { title: 'Kurs erfassen' },
	},
	{
		path: '/dashboard/kurs/:uuid',
		name: 'course.edit',
		component: () => import('@/views/Course/Form.vue'),
		meta: { title: 'Kurs bearbeiten' },
	},
	pending('kurs/:uuid/veranstaltungen', 'course.events', 'Veranstaltungen'),
	{
		// `:course`, not `:uuid`: the form is creating when it has no `uuid`.
		path: '/dashboard/kurs/:course/veranstaltung/erfassen',
		name: 'event.create',
		component: () => import('@/views/Event/Form.vue'),
		meta: { title: 'Veranstaltung hinzufügen' },
	},
	{
		path: '/dashboard/veranstaltung/:uuid',
		name: 'event.show',
		component: () => import('@/views/Event/Show.vue'),
		meta: { title: 'Veranstaltung' },
	},
	{
		path: '/dashboard/veranstaltung/:uuid/nachricht',
		name: 'event.message',
		component: () => import('@/views/Event/Message.vue'),
		meta: { title: 'Nachricht erstellen' },
	},
	{
		path: '/dashboard/veranstaltung/:uuid/dokumente',
		name: 'event.upload',
		component: () => import('@/views/Event/Upload.vue'),
		meta: { title: 'Dokumente hochladen' },
	},
	{
		path: '/dashboard/veranstaltung/:uuid/bearbeiten',
		name: 'event.edit',
		component: () => import('@/views/Event/Form.vue'),
		meta: { title: 'Veranstaltung bearbeiten' },
	},

	{
		path: '/dashboard/experten',
		name: 'experts',
		component: () => import('@/views/Expert/Index.vue'),
		meta: { title: 'Experten' },
	},
	{
		path: '/dashboard/experte/erfassen',
		name: 'expert.create',
		component: () => import('@/views/Expert/Form.vue'),
		meta: { title: 'Experte hinzufügen' },
	},
	{
		path: '/dashboard/experte/:uuid',
		name: 'expert.edit',
		component: () => import('@/views/Expert/Form.vue'),
		meta: { title: 'Experte bearbeiten' },
	},
	{
		path: '/dashboard/kunden',
		name: 'customers',
		component: () => import('@/views/Customer/Index.vue'),
		meta: { title: 'Kunden' },
	},
	{
		path: '/dashboard/kunde/erfassen',
		name: 'customer.create',
		component: () => import('@/views/Customer/Form.vue'),
		meta: { title: 'Kunde hinzufügen' },
	},
	{
		path: '/dashboard/kunde/:uuid/bearbeiten',
		name: 'customer.edit',
		component: () => import('@/views/Customer/Form.vue'),
		meta: { title: 'Kunde bearbeiten' },
	},
	{
		path: '/dashboard/kunde/:uuid',
		name: 'customer.show',
		component: () => import('@/views/Customer/Show.vue'),
		meta: { title: 'Kunde' },
	},
	{
		path: '/dashboard/rechnungen',
		name: 'backoffice.invoices',
		component: () => import('@/views/Invoice/Index.vue'),
		meta: { title: 'Rechnungen' },
	},
	{
		path: '/dashboard/rechnung/:uuid',
		name: 'backoffice.invoice.edit',
		component: () => import('@/views/Invoice/Form.vue'),
		meta: { title: 'Rechnung bearbeiten' },
	},
	{
		path: '/dashboard/bestellungen',
		name: 'backoffice.orders',
		component: () => import('@/views/Order/Index.vue'),
		meta: { title: 'Bestellungen' },
	},
	{
		// From the customer: an order taken by mail or phone is entered for one account.
		path: '/dashboard/kunde/:customer/bestellung/erfassen',
		name: 'backoffice.order.create',
		component: () => import('@/views/Order/Form.vue'),
		meta: { title: 'Bestellung erfassen' },
	},
	{
		path: '/dashboard/bestellung/:uuid',
		name: 'backoffice.order.show',
		component: () => import('@/views/Order/Show.vue'),
		meta: { title: 'Bestellung' },
	},
	{
		path: '/dashboard/exporte',
		name: 'backoffice.exports',
		component: () => import('@/views/Export/Index.vue'),
		meta: { title: 'Exporte' },
	},
	{
		// Firmenkurse ([[16-firmenkurse]]).
		path: '/dashboard/firmenkurse',
		name: 'backoffice.company-courses',
		component: () => import('@/views/CompanyCourse/Index.vue'),
		meta: { title: 'Firmenkurse' },
	},
	{
		path: '/dashboard/firmenkurs/erfassen',
		name: 'backoffice.company-course.create',
		component: () => import('@/views/CompanyCourse/Form.vue'),
		meta: { title: 'Firmenkurs erfassen' },
	},
	{
		path: '/dashboard/firmenkurs/:uuid',
		name: 'backoffice.company-course.edit',
		component: () => import('@/views/CompanyCourse/Form.vue'),
		meta: { title: 'Firmenkurs bearbeiten' },
	},
	{
		path: '/dashboard/rabatt-codes',
		name: 'discount-codes',
		component: () => import('@/views/DiscountCode/Index.vue'),
		meta: { title: 'Rabatt-Codes' },
	},
	{
		path: '/dashboard/rabatt-code/erfassen',
		name: 'discount-code.create',
		component: () => import('@/views/DiscountCode/Form.vue'),
		meta: { title: 'Rabatt-Code erfassen' },
	},
	{
		path: '/dashboard/rabatt-code/:uuid',
		name: 'discount-code.edit',
		component: () => import('@/views/DiscountCode/Form.vue'),
		meta: { title: 'Rabatt-Code bearbeiten' },
	},
	{
		path: '/dashboard/software',
		name: 'licences',
		component: () => import('@/views/Licence/Index.vue'),
		meta: { title: 'Software' },
	},
	// A software's page ([[SoftwareSchema]]): its own form, on the path the settings form had, which it outranks.
	{
		path: '/dashboard/software/liste/software/erfassen',
		name: 'licence.software.create',
		component: () => import('@/views/Licence/Software.vue'),
		meta: { title: 'Software erfassen' },
	},
	{
		path: '/dashboard/software/liste/software/:uuid',
		name: 'licence.software.edit',
		component: () => import('@/views/Licence/Software.vue'),
		meta: { title: 'Software bearbeiten' },
	},
	// Its pages, each a form of its own and a row under it in the list (Marcel, 2026-11-17).
	{
		path: '/dashboard/software/liste/software/:uuid/seite/:page(angebot|was-ist|lizenzen)',
		name: 'licence.software.page',
		component: () => import('@/views/Licence/SoftwarePage.vue'),
		meta: { title: 'Seite bearbeiten' },
	},
	{
		path: '/dashboard/software/erfassen',
		name: 'licence.create',
		component: () => import('@/views/Licence/Form.vue'),
		meta: { title: 'Produkt erfassen' },
	},
	{
		path: '/dashboard/software/:uuid',
		name: 'licence.edit',
		component: () => import('@/views/Licence/Form.vue'),
		meta: { title: 'Produkt bearbeiten' },
	},
	{
		path: '/dashboard/software/:product/variante/erfassen',
		name: 'licence.variant.create',
		component: () => import('@/views/Licence/Variant.vue'),
		meta: { title: 'Lizenz erfassen' },
	},
	{
		path: '/dashboard/software/:product/variante/:uuid',
		name: 'licence.variant.edit',
		component: () => import('@/views/Licence/Variant.vue'),
		meta: { title: 'Lizenz bearbeiten' },
	},
	{
		path: '/dashboard/testimonials',
		name: 'content.testimonials',
		component: () => import('@/views/Testimonial/Index.vue'),
		meta: { title: 'Testimonials' },
	},
	{
		path: '/dashboard/testimonial/erfassen',
		name: 'content.testimonial.create',
		component: () => import('@/views/Testimonial/Form.vue'),
		meta: { title: 'Testimonial erfassen' },
	},
	{
		path: '/dashboard/testimonial/:uuid',
		name: 'content.testimonial.edit',
		component: () => import('@/views/Testimonial/Form.vue'),
		meta: { title: 'Testimonial bearbeiten' },
	},
	{
		path: '/dashboard/vorhaben',
		name: 'content.projects',
		component: () => import('@/views/Project/Index.vue'),
		meta: { title: 'Vorhaben' },
	},
	{
		path: '/dashboard/vorhaben/erfassen',
		name: 'content.project.create',
		component: () => import('@/views/Project/Form.vue'),
		meta: { title: 'Vorhaben erfassen' },
	},
	{
		path: '/dashboard/vorhaben/:uuid',
		name: 'content.project.edit',
		component: () => import('@/views/Project/Form.vue'),
		meta: { title: 'Vorhaben bearbeiten' },
	},
	{
		path: '/dashboard/team',
		name: 'content.team',
		component: () => import('@/views/TeamMember/Index.vue'),
		meta: { title: 'Team' },
	},
	{
		path: '/dashboard/team/erfassen',
		name: 'content.team-member.create',
		component: () => import('@/views/TeamMember/Form.vue'),
		meta: { title: 'Teammitglied erfassen' },
	},
	{
		path: '/dashboard/team/:uuid',
		name: 'content.team-member.edit',
		component: () => import('@/views/TeamMember/Form.vue'),
		meta: { title: 'Teammitglied bearbeiten' },
	},
	{
		path: '/dashboard/startseite',
		name: 'content.home',
		component: () => import('@/views/Page/Home.vue'),
		meta: { title: 'Startseite' },
	},
	// *Über uns*: its sublead and text ([[AboutSchema]], Oliver 2026-12-03).
	{
		path: '/dashboard/ueber-uns',
		name: 'content.about',
		component: () => import('@/views/Page/About.vue'),
		meta: { title: 'Über uns' },
	},
	// *Firmenschulung*: its heading, text and testimonials ([[TrainingSchema]], Oliver 2026-12-08).
	{
		path: '/dashboard/firmenschulung',
		name: 'content.training',
		component: () => import('@/views/Page/Training.vue'),
		meta: { title: 'Firmenschulung' },
	},
	{
		path: '/dashboard/seite/:page',
		name: 'content.page',
		component: () => import('@/views/Page/Testimonials.vue'),
		meta: { title: 'Seite' },
	},
	// The homepage's news box ([[News]], Oliver 2026-11-12).
	{
		path: '/dashboard/news',
		name: 'content.news',
		component: () => import('@/views/News/Index.vue'),
		meta: { title: 'News' },
	},
	{
		path: '/dashboard/news/erfassen',
		name: 'content.news.create',
		component: () => import('@/views/News/Form.vue'),
		meta: { title: 'News erfassen' },
	},
	{
		path: '/dashboard/news/:uuid',
		name: 'content.news.edit',
		component: () => import('@/views/News/Form.vue'),
		meta: { title: 'News bearbeiten' },
	},
	{
		path: '/dashboard/einstellungen',
		name: 'settings',
		component: () => import('@/views/Setting/Index.vue'),
		meta: { title: 'Einstellungen' },
	},
	{
		path: '/dashboard/einstellungen/:kind/erfassen',
		name: 'setting.create',
		component: () => import('@/views/Setting/Form.vue'),
		meta: { title: 'Einstellungen' },
	},
	{
		path: '/dashboard/einstellungen/:kind/:uuid',
		name: 'setting.edit',
		component: () => import('@/views/Setting/Form.vue'),
		meta: { title: 'Einstellungen' },
	},
	{
		path: '/dashboard/profil',
		name: 'profile',
		component: () => import('@/views/Profile/Form.vue'),
		meta: { title: 'Mein Profil' },
	},

	// The old list's address, from before the two modes were one screen.
	{ path: '/dashboard/termine', redirect: { name: 'courses' } },
];

const router = createRouter({
	history: createWebHistory(),
	routes,
	scrollBehavior: () => ({ top: 0 }),
});

/*
 * The bar across the top while a screen's code is on its way. A flag, not a
 * count: a navigation a guard redirects starts again without ending first.
 */
let navigating = false;
const arrived = () => {
	if (navigating) done();
	navigating = false;
};

router.beforeEach(() => {
	if (!navigating) start();
	navigating = true;
});
router.onError(arrived);

/*
 * Each screen's last query, so a form's way back lands on the list as it was
 * left: a search, a mode. Without it, *Zurück* and *Speichern* dropped them.
 */
const lastQuery = {};

/**
 * Where a form goes back to: `list`, with the query that list last had. Its
 * params stay: a variant goes back to *its* product, and a route without its
 * `uuid` cannot be resolved (the *Zurück* link vanished, 2026-10-08).
 */
export const returnTo = (list) => (lastQuery[list.name] ? { ...list, query: lastQuery[list.name] } : list);

/**
 * **Back is where the admin came from** (Marcel, 2026-09-29): an event
 * opened from a student's page goes back to that page, not to *Kurse*.
 * vue-router keeps the previous in-app address in `history.state.back`,
 * which is empty when the page was opened directly, from a mail or a
 * bookmark; then it is `fallback`, the list as it was left. Going *back*
 * rather than pushing the address again keeps the history a path, so the
 * page before goes back further instead of into the form just left.
 */
export const cameFromApp = () => Boolean(window.history.state?.back);

export function goBack(fallback) {
	if (cameFromApp()) router.back();
	else router.push(returnTo(fallback));
}

router.afterEach((to) => {
	arrived();
	if (to.name) lastQuery[to.name] = to.query;
	document.title = `${to.meta.title ?? 'Dashboard'} • Visualisierungs-Akademie`;
});

export default router;
