<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Http\Controllers\Api\AddressController;
use App\Http\Controllers\Api\Admin;
use App\Http\Controllers\Api\BasketController;
use App\Http\Controllers\Api\BookingController;
use App\Http\Controllers\Api\BookmarkController;
use App\Http\Controllers\Api\CourseController;
use App\Http\Controllers\Api\EventController;
use App\Http\Controllers\Api\MessageController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\SearchController;
use App\Http\Requests\Admin\SaveSoftwarePageRequest;
use App\Models\User;
use Illuminate\Support\Facades\Route;

/*
 * Public reads are open; writes sit behind the session guard and are gated
 * further by policy. The SPA and the public site consume the same endpoints —
 * never a parallel write path. See [[02-courses-events]].
 */

Route::get('courses', [CourseController::class, 'index']);
Route::get('courses/{course}', [CourseController::class, 'show']);
Route::get('events', [EventController::class, 'index']);
Route::get('events/{event}', [EventController::class, 'show']);

/*
 * Pricing a basket, guest or not ([[13-checkout]]): the basket is open to
 * everyone and the login comes at *Weiter*. A signed-in customer still gets
 * the line they already booked marked ([[PriceBasket]]).
 *
 * Sixty a minute each, per address for a guest and per account when signed
 * in (2026-12-18, [[21-security]]): a spot check found the two open to
 * everyone with no limit at all, and pricing runs queries for every line it
 * is sent. The `basket` limiter is in [[AppServiceProvider]], because its
 * refusal is a sentence the basket shows.
 */
Route::post('basket/price', [BasketController::class, 'price'])->middleware('throttle:basket');
Route::post('basket/recommendations', [BasketController::class, 'recommendations'])->middleware('throttle:basket');

// The site search ([[15-search]]), asked as a visitor types.
Route::get('search', SearchController::class)->middleware('throttle:120,1');

Route::middleware('auth:sanctum')->group(function (): void {
	/*
	 * Basket and checkout ([[06-bookings]]).
	 *
	 * `basket/price` is a POST because it sends the whole selection and gets a
	 * priced answer — it reads as a query but it is not addressable, and there
	 * is no basket on the server to GET. Legacy kept one in the session, which
	 * is why a completed checkout left nothing behind.
	 */
	Route::post('checkout', [BasketController::class, 'store']);

	Route::get('bookings', [BookingController::class, 'index']);
	Route::get('bookings/{booking}', [BookingController::class, 'show']);
	Route::patch('bookings/{booking}/cancel', [BookingController::class, 'cancel']);
	Route::patch('bookings/{booking}/rental', [BookingController::class, 'setRental']);

	/*
	 * Course notes ([[08-accounts]]). Authorised against the event, which is
	 * the check legacy's role-only gate skipped.
	 */
	Route::get('events/{event}/messages', [MessageController::class, 'index']);
	Route::post('events/{event}/messages', [MessageController::class, 'store']);
	Route::delete('messages/{message}', [MessageController::class, 'destroy']);

	/*
	 * The account, for all three roles ([[08-accounts]]). Legacy had three
	 * controllers differing only in which fields they validated, each with its
	 * own copy of the same unconfirmed email change.
	 */
	Route::get('profile', [ProfileController::class, 'show']);
	Route::put('profile', [ProfileController::class, 'update']);
	Route::get('profile/documents', [ProfileController::class, 'documents']);

	Route::get('addresses', [AddressController::class, 'index']);
	Route::post('addresses', [AddressController::class, 'store']);
	Route::put('addresses/{address}', [AddressController::class, 'update']);
	Route::delete('addresses/{address}', [AddressController::class, 'destroy']);

	Route::get('bookmarks', [BookmarkController::class, 'index']);
	Route::put('bookmarks/{event}', [BookmarkController::class, 'store']);
	Route::delete('bookmarks/{event}', [BookmarkController::class, 'destroy']);
});

/*
 * The dashboard's own endpoints ([[07-dashboard]]). Everything only an admin
 * uses lives here, behind the role on the whole group — the rule Marcel and I
 * settled on 2026-09-24, where legacy drew the same line with `/api/dashboard`.
 * The public and portal endpoints above stay where they are; the course and
 * event writes moved in here with their forms.
 */
// `{expert}` is a person holding that role, by uuid, and nobody else. `{customer}`
// is any account: every account is a customer (`12-customers.md`).
Route::bind('expert', fn (string $uuid) => User::query()->withRole(Role::Expert)->where('uuid', $uuid)->firstOrFail());
Route::bind('customer', fn (string $uuid) => User::query()->where('uuid', $uuid)->firstOrFail());

Route::middleware(['auth:sanctum', 'role:admin'])
	->prefix('admin')
	->group(function (): void {
		Route::get('forms/{form}', [Admin\FormController::class, 'show']);

		Route::get('courses', [Admin\CourseController::class, 'index']);
		Route::post('courses/order', [Admin\CourseController::class, 'order']);
		Route::post('courses', [Admin\CourseController::class, 'store']);
		Route::get('courses/{course}', [Admin\CourseController::class, 'show']);
		Route::put('courses/{course}', [Admin\CourseController::class, 'update']);
		Route::delete('courses/{course}', [Admin\CourseController::class, 'destroy']);

		Route::get('courses/{course}/media', [Admin\MediaController::class, 'index']);
		Route::post('courses/{course}/media', [Admin\MediaController::class, 'store']);
		Route::patch('courses/{course}/media/order', [Admin\MediaController::class, 'order']);
		Route::put('media/{media:uuid}', [Admin\MediaController::class, 'update']);
		Route::patch('media/{media:uuid}/role', [Admin\MediaController::class, 'role']);
		Route::patch('media/{media:uuid}/crop', [Admin\MediaController::class, 'crop']);
		Route::delete('media/{media:uuid}', [Admin\MediaController::class, 'destroy']);

		Route::get('testimonials', [Admin\TestimonialController::class, 'index']);
		Route::post('testimonials', [Admin\TestimonialController::class, 'store']);
		Route::get('testimonials/{testimonial}', [Admin\TestimonialController::class, 'show']);
		Route::put('testimonials/{testimonial}', [Admin\TestimonialController::class, 'update']);
		Route::delete('testimonials/{testimonial}', [Admin\TestimonialController::class, 'destroy']);

		// A fixed page's testimonials, picked in the dashboard ([[Page]]).
		Route::get('pages/{page}/testimonials', [Admin\PageTestimonialController::class, 'show']);
		Route::put('pages/{page}/testimonials', [Admin\PageTestimonialController::class, 'update']);
		// A fixed page's images, by its key: the homepage's slider ([[Page]]).
		Route::get('pages/{page}/media', [Admin\MediaController::class, 'pageIndex']);
		Route::post('pages/{page}/media', [Admin\MediaController::class, 'pageStore']);
		Route::patch('pages/{page}/media/order', [Admin\MediaController::class, 'pageOrder']);
		// A fixed page's editable copy: the homepage's About teaser ([[Page]]).
		Route::get('pages/{page}/content', [Admin\PageContentController::class, 'show']);
		Route::put('pages/{page}/content', [Admin\PageContentController::class, 'update']);

		// The Vorhaben, the homepage's tiles and a page each ([[04-content]]).
		Route::get('projects', [Admin\ProjectController::class, 'index']);
		Route::post('projects/order', [Admin\ProjectController::class, 'order']);
		Route::post('projects', [Admin\ProjectController::class, 'store']);
		Route::get('projects/{project}', [Admin\ProjectController::class, 'show']);
		Route::put('projects/{project}', [Admin\ProjectController::class, 'update']);
		Route::delete('projects/{project}', [Admin\ProjectController::class, 'destroy']);

		// The licence catalogue, which VIAK keeps itself ([[05-licences]]).
		Route::get('licences', [Admin\LicenceProductController::class, 'index']);
		Route::post('licences', [Admin\LicenceProductController::class, 'store']);
		Route::get('licences/{product}', [Admin\LicenceProductController::class, 'show']);
		Route::put('licences/{product}', [Admin\LicenceProductController::class, 'update']);
		Route::delete('licences/{product}', [Admin\LicenceProductController::class, 'destroy']);
		// A software's page, the level above the products ([[SoftwareController]]).
		Route::post('software', [Admin\SoftwareController::class, 'store']);
		Route::get('software/{software}', [Admin\SoftwareController::class, 'show']);
		Route::put('software/{software}', [Admin\SoftwareController::class, 'update']);
		Route::put('software/{software}/seite/{page}', [Admin\SoftwareController::class, 'updatePage'])->whereIn('page', array_keys(SaveSoftwarePageRequest::PAGES));
		Route::delete('software/{software}', [Admin\SoftwareController::class, 'destroy']);
		// Its logo, saved at once ([[SoftwareLogoController]]).
		Route::post('software/{software}/logo', [Admin\SoftwareLogoController::class, 'store']);
		Route::delete('software/{software}/logo', [Admin\SoftwareLogoController::class, 'destroy']);
		Route::get('software/{software}/media', [Admin\MediaController::class, 'softwareIndex']);
		Route::post('software/{software}/media', [Admin\MediaController::class, 'softwareStore']);
		Route::patch('software/{software}/media/order', [Admin\MediaController::class, 'softwareOrder']);
		Route::get('licences/{product}/variants', [Admin\LicenceVariantController::class, 'index']);
		Route::post('licences/{product}/variants/order', [Admin\LicenceVariantController::class, 'order']);
		Route::post('licences/{product}/variants', [Admin\LicenceVariantController::class, 'store']);
		Route::get('licence-variants/{variant}', [Admin\LicenceVariantController::class, 'show']);
		Route::put('licence-variants/{variant}', [Admin\LicenceVariantController::class, 'update']);
		Route::delete('licence-variants/{variant}', [Admin\LicenceVariantController::class, 'destroy']);

		// *Seiteninhalte → News*, the homepage's news box ([[NewsController]]).
		Route::get('news', [Admin\NewsController::class, 'index']);
		Route::post('news/order', [Admin\NewsController::class, 'order']);
		Route::post('news', [Admin\NewsController::class, 'store']);
		Route::get('news/{news}', [Admin\NewsController::class, 'show']);
		Route::put('news/{news}', [Admin\NewsController::class, 'update']);
		Route::delete('news/{news}', [Admin\NewsController::class, 'destroy']);
		Route::get('news/{news}/media', [Admin\MediaController::class, 'newsIndex']);
		Route::post('news/{news}/media', [Admin\MediaController::class, 'newsStore']);
		Route::patch('news/{news}/media/order', [Admin\MediaController::class, 'newsOrder']);
		Route::get('team-members', [Admin\TeamMemberController::class, 'index']);
		Route::post('team-members/order', [Admin\TeamMemberController::class, 'order']);
		Route::post('team-members', [Admin\TeamMemberController::class, 'store']);
		Route::get('team-members/{teamMember}', [Admin\TeamMemberController::class, 'show']);
		Route::put('team-members/{teamMember}', [Admin\TeamMemberController::class, 'update']);
		Route::delete('team-members/{teamMember}', [Admin\TeamMemberController::class, 'destroy']);
		Route::get('team-members/{teamMember}/media', [Admin\MediaController::class, 'teamMemberIndex']);
		Route::post('team-members/{teamMember}/media', [Admin\MediaController::class, 'teamMemberStore']);
		Route::patch('team-members/{teamMember}/media/order', [Admin\MediaController::class, 'teamMemberOrder']);

		Route::get('experts', [Admin\ExpertController::class, 'index']);
		Route::post('experts/order', [Admin\ExpertController::class, 'order']);
		Route::post('experts', [Admin\ExpertController::class, 'store']);
		Route::get('experts/{expert}', [Admin\ExpertController::class, 'show']);
		Route::put('experts/{expert}', [Admin\ExpertController::class, 'update']);
		Route::delete('experts/{expert}', [Admin\ExpertController::class, 'destroy']);
		Route::get('experts/{expert}/media', [Admin\MediaController::class, 'expertIndex']);
		Route::post('experts/{expert}/media', [Admin\MediaController::class, 'expertStore']);
		Route::patch('experts/{expert}/media/order', [Admin\MediaController::class, 'expertOrder']);

		Route::get('customers', [Admin\CustomerController::class, 'index']);
		Route::get('customers/heard-from', [Admin\HeardFromController::class, 'index']);
		Route::post('customers', [Admin\CustomerController::class, 'store']);
		Route::get('customers/{customer}', [Admin\CustomerController::class, 'show']);
		Route::put('customers/{customer}', [Admin\CustomerController::class, 'update']);
		Route::patch('customers/{customer}/state', [Admin\CustomerController::class, 'state']);
		Route::get('customers/{customer}/page', [Admin\CustomerPageController::class, 'show']);
		Route::patch('bookings/{booking}/cancel', [Admin\CustomerPageController::class, 'cancel']);

		Route::get('discount-codes', [Admin\DiscountCodeController::class, 'index']);
		Route::post('discount-codes', [Admin\DiscountCodeController::class, 'store']);
		Route::get('discount-codes/{discountCode}', [Admin\DiscountCodeController::class, 'show']);
		Route::put('discount-codes/{discountCode}', [Admin\DiscountCodeController::class, 'update']);
		Route::delete('discount-codes/{discountCode}', [Admin\DiscountCodeController::class, 'destroy']);

		// Firmenkurse ([[16-firmenkurse]]).
		Route::get('company-courses', [Admin\CompanyCourseController::class, 'index']);
		Route::post('company-courses', [Admin\CompanyCourseController::class, 'store']);
		Route::get('company-courses/{companyCourse}', [Admin\CompanyCourseController::class, 'show']);
		Route::put('company-courses/{companyCourse}', [Admin\CompanyCourseController::class, 'update']);
		Route::delete('company-courses/{companyCourse}', [Admin\CompanyCourseController::class, 'destroy']);
		Route::post('company-courses/{companyCourse}/invoice', [Admin\CompanyCourseController::class, 'invoice']);
		Route::patch('company-courses/{companyCourse}/invoice/withdraw', [Admin\CompanyCourseController::class, 'withdraw']);

		Route::get('invoices', [Admin\InvoiceController::class, 'index']);
		Route::get('invoices/{invoice}', [Admin\InvoiceController::class, 'show']);
		Route::put('invoices/{invoice}', [Admin\InvoiceController::class, 'update']);

		// Licence orders and the dispatch worklist ([[05-licences]]).
		Route::get('licence-orders', [Admin\LicenceOrderController::class, 'index']);
		Route::get('licence-orders/{order}', [Admin\LicenceOrderController::class, 'show']);
		Route::patch('licence-orders/{order}/cancel', [Admin\LicenceOrderController::class, 'cancel']);
		Route::patch('licence-order-items/{item}/dispatch', [Admin\LicenceOrderController::class, 'dispatch']);
		Route::get('rental-renewals', [Admin\RentalRenewalController::class, 'index']);
		Route::post('licence-order-items/{item}/remind', [Admin\RentalRenewalController::class, 'remind']);
		Route::get('customers/{customer}/licence-orders/create', [Admin\LicenceOrderController::class, 'create']);
		Route::post('customers/{customer}/licence-orders', [Admin\LicenceOrderController::class, 'store']);
		Route::get('exports/courses', [Admin\ExportController::class, 'courses']);

		Route::get('profile', [Admin\ProfileController::class, 'show']);
		Route::put('profile', [Admin\ProfileController::class, 'update']);
		// The admin's own tokens for the MCP server ([[17-mcp]]).
		Route::get('profile/mcp-tokens', [Admin\McpTokenController::class, 'index']);
		Route::post('profile/mcp-tokens', [Admin\McpTokenController::class, 'store']);
		Route::delete('profile/mcp-tokens/{token}', [Admin\McpTokenController::class, 'destroy'])->whereNumber('token');
		// The admin's own second factor and trusted browsers ([[TwoFactorController]], TASK-9).
		Route::get('profile/two-factor', [Admin\TwoFactorController::class, 'show']);
		Route::post('profile/two-factor', [Admin\TwoFactorController::class, 'store']);
		Route::post('profile/two-factor/confirm', [Admin\TwoFactorController::class, 'confirm'])->middleware('throttle:6,1');
		Route::post('profile/two-factor/recovery-codes', [Admin\TwoFactorController::class, 'recoveryCodes'])->middleware('throttle:6,1');
		Route::delete('profile/two-factor', [Admin\TwoFactorController::class, 'destroy'])->middleware('throttle:6,1');
		Route::delete('profile/trusted-browsers', [Admin\TwoFactorController::class, 'forgetBrowsers']);
		Route::delete('profile/trusted-browsers/{browser}', [Admin\TwoFactorController::class, 'forgetBrowser'])->whereNumber('browser');
		// The admin's own OAuth connections, the claude.ai connector ([[17-mcp]]).
		Route::get('profile/connected-apps', [Admin\ConnectedAppController::class, 'index']);
		Route::delete('profile/connected-apps/{client}', [Admin\ConnectedAppController::class, 'destroy']);

		Route::get('settings', [Admin\SettingController::class, 'index']);
		Route::post('settings/{kind}', [Admin\SettingController::class, 'store']);
		Route::get('settings/{kind}/{uuid}', [Admin\SettingController::class, 'show']);
		Route::put('settings/{kind}/{uuid}', [Admin\SettingController::class, 'update']);
		Route::delete('settings/{kind}/{uuid}', [Admin\SettingController::class, 'destroy']);

		Route::get('courses/{course}/events', [Admin\EventController::class, 'index']);
		Route::post('courses/{course}/events', [Admin\EventController::class, 'store']);
		Route::get('events/{event}', [Admin\EventController::class, 'show']);
		Route::put('events/{event}', [Admin\EventController::class, 'update']);
		Route::patch('events/{event}/state', [Admin\EventController::class, 'setState']);
		Route::get('events/{event}/page', [Admin\EventPageController::class, 'show']);
		Route::post('events/{event}/close', [Admin\EventPageController::class, 'close']);
		Route::post('events/{event}/reopen', [Admin\EventPageController::class, 'reopen']);
		Route::post('events/{event}/bookings', [Admin\EventPageController::class, 'book']);
		Route::post('events/{event}/bookings/{booking:uuid}/confirm', [Admin\EventPageController::class, 'confirm']);
		Route::get('events/{event}/participants', [Admin\EventPageController::class, 'participants']);
		Route::post('events/{event}/messages', [Admin\EventPageController::class, 'message']);
		Route::post('events/{event}/files', [Admin\EventPageController::class, 'upload']);
		Route::delete('events/{event}/files/{media:uuid}', [Admin\EventPageController::class, 'removeFile']);
		Route::delete('events/{event}', [Admin\EventController::class, 'destroy']);
	});
