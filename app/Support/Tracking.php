<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\Session;

/**
 * Events for Google's dataLayer that happen on a POST and are seen on the page
 * after its redirect ([[19-conversion-tracking]], *What the app still has to
 * push*): an enquiry sent, a newsletter signup, an account created.
 *
 * The way [[CheckoutSession]] hands `purchase` to the confirmation page, made
 * general: the controller **states the fact** with `push()`, the next page
 * that uses the site layout takes them with `pull()` and writes them out
 * (`tracking/events.blade.php`). Taken, not read, so a reload pushes nothing
 * twice. What the container does with an event, and whether consent lets it,
 * is the container's business (`11-tracking.md`: the site states facts).
 *
 * **Only for what really happened.** A honeypot answered `sent`, or a
 * newsletter address Mailchimp refused, pushes nothing, though the visitor
 * sees the same page: that is why this is not read off the existing flash.
 */
final class Tracking
{
	private const KEY = 'tracking.events';

	/** @param  array<string, mixed>  $event  with its `event` name */
	public static function push(array $event): void
	{
		Session::push(self::KEY, $event);
	}

	/** @return list<array<string, mixed>> */
	public static function pull(): array
	{
		$events = Session::pull(self::KEY, []);

		return is_array($events) ? array_values(array_filter($events, 'is_array')) : [];
	}

	/**
	 * An enquiry somebody at VIAK has to answer: `generate_lead`, told apart
	 * by `form_name` (`kontakt`, `firmenschulung`). A key event in GA4, so the
	 * newsletter has a name of its own.
	 */
	public static function lead(string $form): void
	{
		self::push(['event' => 'generate_lead', 'form_name' => $form]);
	}
}
