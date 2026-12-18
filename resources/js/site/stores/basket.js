import Alpine from 'alpinejs';

import { ecommerce } from '../tracking';

/**
 * The basket, as far as the browser is concerned ([[06-bookings]]).
 *
 * **It holds selections, never prices.** Every figure shown comes from
 * `POST /api/basket/price`, because the server is the pricing authority — that
 * is the rule chunk 06 was built around, and legacy broke it in three separate
 * ways: the basket screen and `Booking::create()` applied a fixed code
 * differently, nothing clamped a discount to the fee, and an expired code became
 * a silent zero.
 *
 * A store rather than component state because two places read it at once: the
 * count in the header and the basket page itself. The **dialogs** live here for
 * the same reason — legacy renders a `<notification>` pair inside every
 * `basket-button`, so a course page with four events carries eight hidden
 * modals; one basket means one of each.
 */
export default {
	items: [],

	/**
	 * Licences ([[13-checkout]]): `{ variant, quantity, host }`, beside the
	 * courses rather than among them, so nothing that asks `item.event` meets
	 * a line that has none. One line per licence and host.
	 */
	licences: [],
	code: null,

	/**
	 * How the licences are paid, `card` or `invoice` ([[LicencePayment]]),
	 * chosen on the payment step and posted with the summary. Kept beside the
	 * code for the same reason: it is an answer about this basket.
	 */
	licencePayment: 'card',
	pricing: null,
	loading: false,
	error: null,

	/** The uuid waiting on the rental question, or null when nothing is. */
	rentalFor: null,

	/** The confirmation that follows an add. */
	confirmed: false,

	/** The same, for a licence: its own sentence. */
	confirmedLicence: false,

	init() {
		// Per-viewer convenience only. What is *charged* is priced server-side at
		// checkout, so a stale or tampered basket costs nothing: the worst case
		// is a course that no longer exists, which the till refuses.
		try {
			const saved = window.localStorage.getItem('viak.basket');
			if (saved) {
				const { items, licences, code, licencePayment } = JSON.parse(saved);
				this.items = Array.isArray(items) ? items : [];
				this.licences = Array.isArray(licences) ? licences : [];
				this.code = code ?? null;
				this.licencePayment = licencePayment === 'invoice' ? 'invoice' : 'card';
			}
		} catch {
			// Private windows and blocked site data throw here. An empty basket
			// is a perfectly good outcome.
		}

		if (this.count) this.price();
	},

	get count() {
		return this.items.length + this.licences.length;
	},

	has(uuid) {
		return this.items.some((item) => item.event === uuid);
	},

	/**
	 * *Buchen*, which is not always an add.
	 *
	 * `Basket.vue` renders two different buttons off `hasRentals`: one that adds
	 * straight away, and one that asks about the laptop first. The question has
	 * to come before the add, because the rental is frozen onto the booking
	 * along with its price ([[PriceBasket]]).
	 */
	book(uuid, rentalsAvailable = false) {
		if (this.has(uuid)) return;

		if (rentalsAvailable) {
			this.rentalFor = uuid;
			return;
		}

		return this.add(uuid, false);
	},

	/** *Ja gerne* / *Nein, ich bringe meinen eigenen Laptop*. */
	answerRental(rental) {
		const uuid = this.rentalFor;
		this.rentalFor = null;

		if (!uuid) return;

		return this.add(uuid, rental);
	},

	/**
	 * Escape, or a click on the backdrop. Nothing is added — which is the same
	 * outcome as *Nein* only in price, not in meaning, so it does not confirm.
	 */
	cancelRental() {
		this.rentalFor = null;
	},

	async add(uuid, rental = false) {
		if (this.has(uuid)) return;
		this.items.push({ event: uuid, rental });
		this.persist();
		this.confirmed = true;

		await this.price();

		// `add_to_cart` once the server priced it, with the course and the
		// laptop as it sees them ([[19-conversion-tracking]]).
		ecommerce('add_to_cart', this.pricing?.items?.find((item) => item.event.uuid === uuid)?.analytics);
	},

	remove(uuid) {
		this.items = this.items.filter((item) => item.event !== uuid);
		this.persist();

		Alpine.store('toast').show('Der Kurs wurde aus dem Warenkorb gelöscht.');

		return this.count ? this.price() : this.clearPricing();
	},

	/**
	 * *In den Warenkorb* on a software page. The same licence for the same
	 * host again adds to its quantity rather than making a second line.
	 */
	async addLicence(variant, quantity, host = null) {
		const line = this.licences.find((l) => l.variant === variant && l.host === host);

		if (line) {
			line.quantity += quantity;
		} else {
			this.licences.push({ variant, quantity, host });
		}

		this.persist();
		this.confirmedLicence = true;

		await this.price();

		// `add_to_cart` with what was added, not the line it joined.
		const priced = this.pricing?.licences?.find((l) => l.variant === variant && l.host === host);
		if (priced) ecommerce('add_to_cart', [{ ...priced.analytics, quantity }]);
	},

	/**
	 * `begin_checkout`, from the address step ([[19-conversion-tracking]]).
	 * Once per basket: the step is reloaded by every address added in its
	 * dialog and visited again on the way back from payment, and GA4 would
	 * count each. What was sent is kept for the tab; `clear()` forgets it.
	 */
	async beginCheckout() {
		if (!this.count) return;

		const basket = JSON.stringify({ items: this.items, licences: this.licences });

		try {
			if (window.sessionStorage.getItem('viak.begin_checkout') === basket) return;
		} catch {
			// No storage: counted on every visit, which is the lesser loss.
		}

		if (!this.pricing) await this.price();
		if (!this.pricing) return;

		ecommerce('begin_checkout', [
			...this.pricing.items.flatMap((item) => item.analytics),
			...this.pricing.licences.map((line) => line.analytics),
		]);

		try {
			window.sessionStorage.setItem('viak.begin_checkout', basket);
		} catch {
			// See above.
		}
	},

	removeLicence(variant, host = null) {
		this.licences = this.licences.filter((l) => !(l.variant === variant && l.host === host));
		this.persist();

		Alpine.store('toast').show('Die Lizenz wurde aus dem Warenkorb gelöscht.');

		return this.count ? this.price() : this.clearPricing();
	},

	/**
	 * The laptop on its own, which the basket page drops without dropping the
	 * course — legacy's `removeRentalFromBasket`, and it says so too.
	 */
	setRental(uuid, rental) {
		const item = this.items.find((i) => i.event === uuid);
		if (!item || item.rental === rental) return;

		item.rental = rental;
		this.persist();

		if (!rental) {
			Alpine.store('toast').show('Der Mietcomputer wurde aus dem Warenkorb gelöscht.');
		}

		return this.price();
	},

	applyCode(code) {
		this.code = code || null;
		this.persist();
		return this.price();
	},

	setLicencePayment(way) {
		this.licencePayment = way === 'invoice' ? 'invoice' : 'card';
		this.persist();
	},

	clear() {
		try {
			window.sessionStorage.removeItem('viak.begin_checkout');
		} catch {
			// See beginCheckout().
		}

		this.items = [];
		this.licences = [];
		this.code = null;
		this.licencePayment = 'card';
		this.persist();
		this.clearPricing();
	},

	clearPricing() {
		this.pricing = null;
		this.error = null;
	},

	/** Ask the server what this costs. The only source of a number on screen. */
	async price() {
		if (!this.count) return this.clearPricing();

		this.loading = true;
		this.error = null;

		try {
			const response = await fetch('/api/basket/price', {
				method: 'POST',
				headers: {
					'Content-Type': 'application/json',
					Accept: 'application/json',
					'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
				},
				body: JSON.stringify({ items: this.items, licences: this.licences, code: this.code }),
			});

			const body = await response.json();

			// A licence that left the shop, or lost its host, while it sat in
			// the basket: the line goes and the message says which. Otherwise
			// one stale line would keep the whole basket from being priced, and
			// with no prices there are no rows to remove it from.
			const stale = Object.keys(body.errors ?? {})
				.map((key) => key.match(/^licences\.(\d+)\./)?.[1])
				.filter((index) => index !== undefined)
				.map(Number);

			if (response.status === 422 && stale.length) {
				this.licences = this.licences.filter((_, index) => !stale.includes(index));
				this.persist();
				Alpine.store('toast').show(body.message, 'error');

				await this.price();
				return;
			}

			/*
			 * A code that will not apply is shown, never swallowed. Legacy's
			 * `Discount::apply()` returned FALSE, which became a 0 discount,
			 * so the customer saw a discounted basket and paid full price.
			 *
			 * **But it does not take the basket with it** (2026-12-14): a
			 * code kept in the basket can stop applying (expired, used up,
			 * the course it was for removed), and the basket then showed
			 * nothing but the message. The code goes, the basket is priced
			 * without it, and the message stays: the payment step reads it
			 * as *Gutschein-Code ist ungültig!* and does not move on.
			 */
			if (response.status === 422 && body.errors?.code && this.code) {
				const message = body.errors.code[0];
				this.code = null;
				this.persist();

				await this.price();
				this.error = message;
				return;
			}

			if (!response.ok) {
				this.error = body.message ?? 'Der Warenkorb konnte nicht berechnet werden.';
				this.pricing = null;
				return;
			}

			this.pricing = body.data;
		} catch {
			this.error = 'Der Warenkorb konnte nicht berechnet werden.';
		} finally {
			this.loading = false;
		}
	},

	persist() {
		try {
			window.localStorage.setItem(
				'viak.basket',
				JSON.stringify({ items: this.items, licences: this.licences, code: this.code, licencePayment: this.licencePayment }),
			);
		} catch {
			// See init(): storage can be unavailable, and the basket still works.
		}
	},
};
