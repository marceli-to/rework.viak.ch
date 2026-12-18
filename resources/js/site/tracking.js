/**
 * E-commerce events the browser states for Google's dataLayer
 * ([[19-conversion-tracking]]): `add_to_cart` and `begin_checkout`, which
 * happen where no request reaches the server first. Everything else is stated
 * by the server ([[Tracking]], [[PurchaseEvent]]).
 *
 * The items come from `/api/basket/price` ([[AnalyticsItem]], in
 * [[BasketResource]]), never built here, so they are the same as the
 * `purchase` the order ends in. The value is what they add up to at list
 * price, net: the code is the `purchase`'s business.
 *
 * Pushed whatever the banner says, as on the server's side: Consent Mode
 * decides what Google may do with it, the container's consent checks what
 * Meta may.
 */
export function ecommerce(event, items) {
	if (!items?.length) return;

	const value = items.reduce((sum, item) => sum + item.price * item.quantity, 0);

	window.dataLayer = window.dataLayer || [];
	window.dataLayer.push({ ecommerce: null });
	window.dataLayer.push({
		event,
		ecommerce: { currency: 'CHF', value: Math.round(value * 100) / 100, items },
	});
}
