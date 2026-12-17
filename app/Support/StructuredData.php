<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Course;
use App\Models\Event;
use App\Models\EventDate;
use App\Models\LicenceProduct;
use App\Models\LicenceVariant;
use App\Models\Media;
use App\Models\Software;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * **JSON-LD for the public site** ([[18-seo]] *SEO and GEO*,
 * 2026-12-15). New, not parity: legacy and 3d-software.ch send none.
 *
 * Every public page carries the organisation and the website; a page adds
 * what it is about. The layout puts them in one `@graph`
 * (`components/layout/site.blade.php`), so a course names its provider by
 * `@id` instead of repeating the address.
 *
 * Only what the page itself shows goes in: a date, a price, a seat count the
 * visitor can read on the page. Structured data that says more than the page
 * is what Google penalises, and it is what an AI answer would quote.
 */
final class StructuredData
{
	public static function id(string $fragment): string
	{
		return SiteUrl::canonical('/').'#'.$fragment;
	}

	/**
	 * The school: name, address, contact, as the Kontakt page has them. The
	 * address is the QR bill's creditor (`config/documents.php`), the one
	 * place it is stored as fields.
	 *
	 * @return array<string, mixed>
	 */
	public static function organization(): array
	{
		$address = config('documents.creditor');

		return [
			'@type' => ['EducationalOrganization', 'LocalBusiness'],
			'@id' => self::id('organization'),
			'name' => config('app.name'),
			'legalName' => $address['name'],
			'alternateName' => ['VIAK', '3D-Software.ch'],
			'url' => SiteUrl::canonical(SiteUrl::home()),
			'logo' => SiteUrl::canonical('/web-app-manifest-512x512.png'),
			'image' => SiteUrl::canonical(config('site.seo.image')),
			'email' => config('site.seo.organization.email'),
			'telephone' => config('site.seo.organization.telephone'),
			'address' => [
				'@type' => 'PostalAddress',
				'streetAddress' => $address['street'].' '.$address['building_number'],
				'postalCode' => $address['postal_code'],
				'addressLocality' => $address['city'],
				'addressCountry' => $address['country'],
			],
			'areaServed' => 'CH',
			'sameAs' => config('site.seo.organization.same_as'),
		];
	}

	/** @return array<string, mixed> */
	public static function website(): array
	{
		return [
			'@type' => 'WebSite',
			'@id' => self::id('website'),
			'url' => SiteUrl::canonical(SiteUrl::home()),
			'name' => config('app.name'),
			'inLanguage' => app()->getLocale(),
			'publisher' => ['@id' => self::id('organization')],
		];
	}

	/**
	 * The way down to the page, the nav's: *Angebote* first, as the header
	 * lights it on every catalogue page.
	 *
	 * @param  array<int, array{0: string, 1: string}>  $trail  [name, path] pairs, the page itself last
	 * @return array<string, mixed>
	 */
	public static function breadcrumbs(array $trail): array
	{
		return [
			'@type' => 'BreadcrumbList',
			'itemListElement' => collect($trail)->values()->map(fn (array $crumb, int $index) => [
				'@type' => 'ListItem',
				'position' => $index + 1,
				'name' => $crumb[0],
				'item' => SiteUrl::canonical($crumb[1]),
			])->all(),
		];
	}

	/**
	 * A course and its upcoming dates, the rows under *Aktuelle Kurse*.
	 *
	 * @param  Collection<int, Event>  $events  as the page loads them: published, active, upcoming
	 * @return array<string, mixed>
	 */
	public static function course(Course $course, Collection $events, ?Media $image = null): array
	{
		$locale = app()->getLocale();
		$url = SiteUrl::canonical(SiteUrl::course($course->getTranslation('slug', $locale)));

		return array_filter([
			'@type' => 'Course',
			'@id' => $url.'#course',
			'name' => $course->getTranslation('title', $locale),
			'description' => Seo::excerpt($course->getTranslation('seo_description', $locale, false)
				?: $course->getTranslation('short_description', $locale, false), 500) ?: null,
			'url' => $url,
			'image' => $image ? SiteUrl::canonical('/storage/uploads/'.$image->file) : null,
			'inLanguage' => $locale,
			'provider' => ['@id' => self::id('organization')],
			'hasCourseInstance' => $events->map(fn (Event $event) => self::courseInstance($event, $url))->values()->all() ?: null,
		], fn ($value) => $value !== null);
	}

	/** @return array<string, mixed> */
	private static function courseInstance(Event $event, string $url): array
	{
		$dates = $event->dates;
		$first = $dates->first();
		$last = $dates->last();

		return array_filter([
			'@type' => 'CourseInstance',
			'courseMode' => $event->online ? 'online' : 'onsite',
			'startDate' => $first ? self::moment($first, 'time_start') : $event->date?->toDateString(),
			'endDate' => $last ? self::moment($last, 'time_end') : null,
			'location' => $event->online
				? ['@type' => 'VirtualLocation', 'url' => $url]
				: ($event->location ? array_filter([
					'@type' => 'Place',
					'name' => $event->location->getTranslation('description', app()->getLocale(), false) ?: null,
					'address' => Seo::excerpt($event->location->getTranslation('address', app()->getLocale(), false), 200) ?: null,
				]) : null),
			'instructor' => $event->experts->map(fn ($expert) => [
				'@type' => 'Person',
				'name' => trim($expert->first_name.' '.$expert->last_name),
			])->values()->all() ?: null,
			'offers' => [
				'@type' => 'Offer',
				'price' => $event->fee(),
				'priceCurrency' => 'CHF',
				'category' => $event->free_of_charge ? 'Free' : 'Paid',
				'availability' => 'https://schema.org/'.($event->isFull() ? 'SoldOut' : 'InStock'),
				'url' => $url,
			],
		], fn ($value) => $value !== null);
	}

	/** A day of the course, with its time when it has one, in Swiss time. */
	private static function moment(EventDate $date, string $time): string
	{
		if (! $date->{$time}) {
			return $date->date->toDateString();
		}

		return Carbon::parse($date->date->toDateString().' '.$date->{$time}, 'Europe/Zurich')->toIso8601String();
	}

	/**
	 * The licences on an Angebot's licence page, one `Product` per block, each
	 * listed variant an `Offer` at the price the page shows: **excluding VAT**,
	 * as every licence price on the site, which the price specification says.
	 *
	 * **A free *Demoversion* is no offer** (2026-12-17, [[18-seo]] *Titles and
	 * descriptions of the licence pages*): at `0.00` it was the lowest offer on
	 * ten pages, the one Google shows as the price. As *ab CHF …* leaves it out
	 * ([[LicenceProduct::fromPrice]]).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function licences(Software $software): array
	{
		$locale = app()->getLocale();
		$page = SiteUrl::canonical(SiteUrl::licences($software->getTranslation('slug', $locale)));
		$image = $software->openGraph();

		return $software->products->map(function (LicenceProduct $product) use ($locale, $page, $image) {
			$url = $page.'#'.$product->getTranslation('slug', $locale);

			$offers = $product->variants
				->filter(fn (LicenceVariant $variant) => $variant->listed && $variant->price !== null && bccomp((string) $variant->price, '0', 2) > 0)
				->map(fn (LicenceVariant $variant) => array_filter([
					'@type' => 'Offer',
					'name' => $variant->shopLabel() ?: null,
					'sku' => $variant->sku ?: null,
					'price' => (string) $variant->price,
					'priceCurrency' => 'CHF',
					'priceSpecification' => [
						'@type' => 'UnitPriceSpecification',
						'price' => (string) $variant->price,
						'priceCurrency' => 'CHF',
						'valueAddedTaxIncluded' => false,
					],
					'availability' => 'https://schema.org/InStock',
					'url' => $url,
					'seller' => ['@id' => self::id('organization')],
				], fn ($value) => $value !== null))
				->values();

			return array_filter([
				'@type' => 'Product',
				'@id' => $url,
				'name' => $product->getTranslation('title', $locale),
				'description' => Seo::excerpt($product->getTranslation('description', $locale, false), 500) ?: null,
				'brand' => $product->manufacturer
					? ['@type' => 'Brand', 'name' => $product->manufacturer->getTranslation('title', $locale)]
					: null,
				'image' => $image ? SiteUrl::canonical('/storage/uploads/'.$image->file) : null,
				'url' => $url,
				'offers' => $offers->isNotEmpty() ? $offers->all() : null,
			], fn ($value) => $value !== null);
		})
			// A product without a price (*Preis auf Anfrage*, or only a demo) is no offer.
			->filter(fn (array $product) => isset($product['offers']))
			->values()
			->all();
	}
}
