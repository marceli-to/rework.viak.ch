<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Session;

/**
 * Where a visit came from, kept in the session until a sale or a signup takes
 * a copy ([[11-tracking]] step 3, [[19-conversion-tracking]]).
 *
 * Google's and Meta's tags see a click only for a visitor who allowed their
 * cookies and blocks nothing. This is the record of our own, and it needs no
 * cookie of its own: the campaign and click parameters of the URL an ad sent
 * the visitor to, the host that linked here and the page they landed on, held
 * in the session every visitor already has. [[CompleteCheckout]],
 * [[PlaceLicenceOrder]] and [[RegisterUser]] copy it onto what they make.
 *
 * **Which touch it is.** The first page of a session, and after that only a
 * page that arrives with a campaign or click parameter the session does not
 * hold yet: a second ad click replaces the first, a walk through the site
 * does not. So a `Checkout` holds the last ad that led to it, a `User` the
 * one that led to the signup.
 *
 * **What it cannot see.** A session lives two hours (`SESSION_LIFETIME`).
 * Somebody who clicks an ad on Monday and books on Thursday arrives on
 * Thursday as a new visit, and that visit is what the checkout holds. The
 * account they made on Monday keeps Monday's.
 *
 * @phpstan-type Record array{landing: string, at: string, referrer?: string, utm_source?: string, utm_medium?: string, utm_campaign?: string, utm_content?: string, utm_term?: string, gclid?: string, gbraid?: string, wbraid?: string, fbclid?: string, msclkid?: string}
 */
final class Attribution
{
	private const KEY = 'attribution';

	/** Set on an ad's URL by whoever runs the campaign; Meta has nothing else. */
	public const CAMPAIGN = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term'];

	/** Set by the network itself: Google Ads (three, by platform), Meta, Microsoft. */
	public const CLICK_IDS = ['gclid', 'gbraid', 'wbraid', 'fbclid', 'msclkid'];

	/** Longer than any click id seen; a URL is the visitor's to write. */
	private const MAX_LENGTH = 500;

	/** Called for every page of the site ([[RecordAttribution]]). */
	public static function capture(Request $request): void
	{
		$tagged = self::tagged($request);
		$held = Session::get(self::KEY);

		if (is_array($held) && ($tagged === [] || $tagged == Arr::only($held, self::parameters()))) {
			// The same click again is a reload, or the page a redirect led
			// to: the landing page stays the one the ad pointed at.
			return;
		}

		Session::put(self::KEY, array_filter([
			'landing' => mb_substr('/'.ltrim($request->path(), '/'), 0, self::MAX_LENGTH),
			'referrer' => self::externalReferrer($request),
			...$tagged,
			'at' => now()->toIso8601String(),
		], fn (?string $value) => $value !== null));
	}

	/**
	 * What this session holds, for the row being made. Null without a
	 * session, which is an admin's API call or a command.
	 *
	 * @return Record|null
	 */
	public static function current(): ?array
	{
		$held = Session::get(self::KEY);

		return is_array($held) && $held !== [] ? $held : null;
	}

	/**
	 * The campaign and click parameters of a request as a query string, for a
	 * redirect that drops the rest ([[ShopRedirectController]]). Null when it
	 * carries none.
	 */
	public static function query(Request $request): ?string
	{
		$tagged = self::tagged($request);

		return $tagged === [] ? null : Arr::query($tagged);
	}

	/** @return list<string> */
	private static function parameters(): array
	{
		return [...self::CAMPAIGN, ...self::CLICK_IDS];
	}

	/** @return array<string, string> the parameters this request carries, in the order above */
	private static function tagged(Request $request): array
	{
		$tagged = [];

		foreach (self::parameters() as $name) {
			$value = $request->query($name);

			// `?gclid[]=…` is an array, and nobody's click id.
			if (is_string($value) && ($value = trim($value)) !== '') {
				$tagged[$name] = mb_substr($value, 0, self::MAX_LENGTH);
			}
		}

		return $tagged;
	}

	/**
	 * The host that linked here, when it is not one of ours. The host only:
	 * the rest of a referrer is somebody else's URL, and nothing a report
	 * needs.
	 */
	private static function externalReferrer(Request $request): ?string
	{
		$host = parse_url((string) $request->headers->get('referer'), PHP_URL_HOST);

		if (! is_string($host) || $host === '') {
			return null;
		}

		$bare = fn (string $name): string => preg_replace('/^www\./', '', mb_strtolower($name));

		$ours = array_map($bare, [
			$request->getHost(),
			(string) config('site.canonical_host'),
			...config('site.shop_hosts', []),
			...config('tracking.ignored_referrers', []),
		]);

		return in_array($bare($host), $ours, true) ? null : mb_substr(mb_strtolower($host), 0, 255);
	}
}
