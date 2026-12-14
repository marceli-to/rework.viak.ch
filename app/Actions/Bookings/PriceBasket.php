<?php

declare(strict_types=1);

namespace App\Actions\Bookings;

use App\Enums\DiscountType;
use App\Exceptions\DiscountCodeNotRedeemable;
use App\Models\DiscountCode;
use App\Models\Event;
use App\Models\LicenceVariant;
use App\Models\User;
use App\Support\Basket;
use App\Support\BasketItem;
use App\Support\BasketLicence;

/**
 * Prices a basket, server-side ([[06-bookings]]).
 *
 * Takes what the customer *selected* — event uuids and whether they want a
 * laptop, licences with their quantity and host ([[13-checkout]]) — and
 * returns what it *costs*. Nothing about the price comes from the client.
 *
 * ## One code discounts the order
 *
 * Decided by Marcel on 2026-09-17, against legacy's two contradictory readings.
 * A fixed CHF 50 code takes CHF 50 off the checkout, once, however many courses
 * are in it — the basket screen was right and `Booking::create()` was wrong.
 *
 * The discount is computed against the **courses**, not the laptop rentals: a
 * course discount code is for courses, and letting one eat an CHF 80 laptop is
 * a rule nobody has ever stated. Percentage codes apply to the same base, which
 * keeps them identical to legacy — a rate across the course total is the same
 * number as the rate applied per course and summed, which is exactly why the
 * fixed-amount bug stayed invisible for three years.
 *
 * **Since 2026-12-14 a code can cover software too** ([[DiscountScope]]):
 * see [[discountLicences]]. A course code is exactly what it was.
 *
 * ## And it cannot exceed what it discounts
 *
 * Clamped to the course total here, and clamped again per invoice when the
 * discount is drawn down ([[Checkout]]). Booking 000512 is the reason: a fixed
 * CHF 648 code against a CHF 499 course, producing invoice 000419 at −149.00,
 * open in the live books today. A customer cannot be owed money by a course
 * they bought.
 */
class PriceBasket
{
	/**
	 * @param  array<int, array{event: Event, rental?: bool}>  $selections
	 * @param  array<int, array{variant: LicenceVariant, quantity: int, host: ?string}>  $licences  checked by [[PriceBasketRequest]]
	 *
	 * @throws DiscountCodeNotRedeemable when a code was typed in and will not apply
	 */
	public function execute(array $selections, ?string $code = null, ?User $for = null, array $licences = []): Basket
	{
		$licences = array_map(
			fn (array $line) => new BasketLicence($line['variant'], $line['quantity'], $line['host'] ?? null),
			array_values($licences),
		);

		$items = array_map(
			fn (array $selection) => $this->item(
				$selection['event'],
				(bool) ($selection['rental'] ?? false),
				$for,
			),
			array_values($selections),
		);

		$discountCode = $this->resolve($code);
		$basket = Basket::of($items, $discountCode, '0.00', $licences);

		if ($discountCode === null) {
			return $basket;
		}

		[$licences, $left] = $this->discountLicences($discountCode, $licences);
		$courseDiscount = $discountCode->applies_to->coversCourses()
			? $this->discountFor($discountCode, $basket->courseNet(), $left)
			: '0.00';

		$priced = Basket::of($items, $discountCode, $courseDiscount, $licences);

		/*
		 * A code that takes nothing off this basket is said, like an expired
		 * one, rather than accepted at 0.00: a software code beside courses
		 * only, or a code limited to a product that is not in it.
		 */
		if (! $this->applies($discountCode, $basket, $licences)) {
			throw DiscountCodeNotRedeemable::nothingCovered((string) $code);
		}

		return $priced;
	}

	/**
	 * A software code's share of each licence line it covers
	 * ([[13-checkout]], *Software codes*), off the net price (#3).
	 *
	 * - **Percent**: each line by the rate, rounded per line, as its VAT is.
	 * - **Fixed**: drawn down line by line in basket order, each line capped
	 *   at its net, so no split and no rounding. **The software goes first**
	 *   and what is left goes to the courses: the licence invoice is raised
	 *   now, a course's only at confirmation, so the customer sees the whole
	 *   amount at once (decided 2026-11-25, [[06-bookings]]).
	 *
	 * @param  array<int, BasketLicence>  $licences
	 * @return array{0: array<int, BasketLicence>, 1: string} the lines, and a fixed amount still unspent
	 */
	private function discountLicences(DiscountCode $code, array $licences): array
	{
		$left = $code->type === DiscountType::Fixed ? (string) $code->amount : '0.00';
		$code->loadMissing('products', 'manufacturers');

		$lines = array_map(function (BasketLicence $line) use ($code, &$left): BasketLicence {
			if (! $code->covers($line->variant)) {
				return $line;
			}

			if ($code->type === DiscountType::Percent) {
				return $line->discounted($code->amountOff($line->net));
			}

			$share = bccomp($left, $line->net, 2) > 0 ? $line->net : $left;
			$left = bcsub($left, $share, 2);

			return $line->discounted($share);
		}, $licences);

		return [$lines, $left];
	}

	/** Whether there is anything in the basket the code is for. */
	private function applies(DiscountCode $code, Basket $basket, array $licences): bool
	{
		if ($code->applies_to->coversCourses() && $basket->hasCourses()) {
			return true;
		}

		foreach ($licences as $line) {
			if ($code->covers($line->variant)) {
				return true;
			}
		}

		return false;
	}

	private function item(Event $event, bool $rental, ?User $for): BasketItem
	{
		// Both prices are read now and frozen onto the booking. A course in a
		// room without machines cannot sell a laptop, so the request is dropped
		// there rather than billed. Whether one is **still free** is not asked
		// here but at the sale ([[CompleteCheckout::guardSeat]]), so a laptop
		// taken while the basket stood open is refused by name instead of
		// surfacing as an unexplained change of total.
		$wantsRental = $rental && $event->offersRental();

		return new BasketItem(
			event: $event,
			rental: $wantsRental,
			courseFee: $event->fee(),
			rentalFee: $wantsRental ? number_format((float) config('invoice.rental_fee'), 2, '.', '') : '0.00',
			booked: $this->alreadyBooked($event, $for),
		);
	}

	/**
	 * The one thing `$for` is for.
	 *
	 * It changes no price — a duplicate costs exactly what a first booking
	 * costs — so it does not belong in the sums. It is here because
	 * [[CompleteCheckout]] refuses the line on exactly this condition, with
	 * exactly this query, and a customer should meet that at the basket rather
	 * than at the last step ([[09-public-site]]).
	 */
	private function alreadyBooked(Event $event, ?User $for): bool
	{
		if ($for === null) {
			return false;
		}

		return $event->bookings()->active()->where('user_id', $for->id)->exists();
	}

	/**
	 * A code that will not apply is an error, never a silent zero.
	 *
	 * `Discount::apply()` returned `FALSE` on failure and `Booking::create()`
	 * wrote it into `discount_amount` as 0. The customer saw a discounted
	 * basket, paid full price, and was told nothing.
	 */
	private function resolve(?string $code): ?DiscountCode
	{
		if (blank($code)) {
			return null;
		}

		$discountCode = DiscountCode::query()->where('code', $code)->first();

		if ($discountCode === null || ! $discountCode->isRedeemableOn(today())) {
			throw new DiscountCodeNotRedeemable((string) $code);
		}

		return $discountCode;
	}

	/** Never more than the courses are worth. A fixed amount is what the licences left of it. */
	private function discountFor(DiscountCode $code, string $courseNet, string $left): string
	{
		$discount = $code->type === DiscountType::Percent
			? $code->amountOff($courseNet)
			: $left;

		return bccomp($discount, $courseNet, 2) > 0 ? $courseNet : $discount;
	}
}
