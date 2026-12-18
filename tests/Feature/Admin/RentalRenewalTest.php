<?php

declare(strict_types=1);

use App\Enums\LicenceType;
use App\Mail\RentalRenewalReminder;
use App\Models\Country;
use App\Models\LicenceOrder;
use App\Models\LicenceOrderItem;
use App\Models\LicenceProduct;
use App\Models\LicenceVariant;
use App\Models\User;
use App\Support\MessageHtml;
use App\Support\RentalRenewals;
use App\Support\SiteUrl;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;

/**
 * *Mietlizenzen, die bald auslaufen* (#83, [[RentalRenewals]]): rentals whose
 * year ends soon, until ordered again, and the reminder sent by hand.
 */
beforeEach(function () {
	$this->travelTo(CarbonImmutable::parse('2026-11-25 10:00'));
	$this->admin = User::factory()->admin()->create(['email_verified_at' => now(), 'first_name' => 'Oliver', 'last_name' => 'Büro']);
	$this->customer = User::factory()->create(['first_name' => 'Ada', 'last_name' => 'Muster']);
	$this->product = LicenceProduct::factory()->create(['title' => ['de' => 'Twinmotion']]);
	$this->rental = LicenceVariant::factory()->for($this->product, 'product')
		->create(['title' => ['de' => 'Jahresmietlizenz'], 'licence_type' => LicenceType::Subscription, 'price' => '500.00']);
	$this->perpetual = LicenceVariant::factory()->for($this->product, 'product')
		->create(['title' => ['de' => 'Dauerlizenz'], 'licence_type' => LicenceType::Perpetual, 'price' => '900.00']);
});

function rentalLine(User $customer, string $date, ?LicenceVariant $variant, array $line = [], array $order = []): LicenceOrderItem
{
	static $number = 100;

	$licenceOrder = LicenceOrder::create(['number' => sprintf('%06d', ++$number), 'user_id' => $customer->id, ...$order]);
	$licenceOrder->forceFill(['created_at' => $date])->save();

	return LicenceOrderItem::create([
		'licence_order_id' => $licenceOrder->id,
		'licence_variant_id' => $variant?->id,
		'title' => $variant ? 'Twinmotion '.$variant->getTranslation('title', 'de') : 'Rhino 7 Mietlizenz',
		'price' => $variant?->price ?? '300.00',
		'quantity' => 1,
		'position' => 1,
		...$line,
	]);
}

it('lists rentals whose year ends within 60 days or ended in the last 30, soonest first', function () {
	$soon = rentalLine($this->customer, '2025-12-20', $this->rental);
	$missed = rentalLine($this->customer, '2025-11-01', null);
	rentalLine($this->customer, '2025-12-20', $this->perpetual);
	rentalLine(User::factory()->create(), '2026-03-01', $this->rental);
	rentalLine($this->customer, '2025-10-01', $this->rental);
	rentalLine($this->customer, '2025-12-01', $this->rental, ['price' => '0.00']);
	rentalLine($this->customer, '2025-12-01', $this->rental, [], ['cancelled_at' => now()]);

	expect(RentalRenewals::due()->pluck('id')->all())->toBe([$missed->id, $soon->id])
		->and(RentalRenewals::endsOn($soon)->toDateString())->toBe('2026-12-20');
});

it('drops a rental once the customer ordered the same licence again', function () {
	$line = rentalLine($this->customer, '2025-12-20', $this->rental);
	rentalLine(User::factory()->create(), '2026-11-01', $this->rental);
	expect(RentalRenewals::due()->pluck('id')->all())->toBe([$line->id]);

	rentalLine($this->customer, '2026-11-20', $this->rental, [], ['cancelled_at' => now()]);
	expect(RentalRenewals::due()->pluck('id')->all())->toBe([$line->id]);

	rentalLine($this->customer, '2026-11-20', $this->rental);
	expect(RentalRenewals::due())->toBeEmpty();
});

it('shows the list to admins only', function () {
	rentalLine($this->customer, '2025-12-20', $this->rental);

	$this->actingAs(User::factory()->expert()->create())->getJson('/api/admin/rental-renewals')->assertForbidden();

	$this->actingAs($this->admin)->getJson('/api/admin/rental-renewals')->assertOk()
		->assertJsonPath('data.0.line', 'Twinmotion Jahresmietlizenz')
		->assertJsonPath('data.0.ends', '2026-12-20')
		->assertJsonPath('data.0.customer.name', 'Ada Muster')
		->assertJsonPath('data.0.reminded_at', null);
});

it('hands the dashboard the mail it would send, to read and edit first', function () {
	rentalLine($this->customer, '2025-12-20', $this->rental);

	$mail = $this->actingAs($this->admin)->getJson('/api/admin/rental-renewals')->assertOk()->json('data.0.mail');

	expect($mail['subject'])->toBe('Deine Jahresmietlizenz läuft bald ab')
		->and($mail['body'])->toContain('Guten Tag Ada Muster')
		->toContain('Deine Jahresmietlizenz läuft am 20.12.2026 ab')
		->toContain('Beste Grüsse');
});

it('sends the customer the text as the admin left it, and records when and by whom', function () {
	Mail::fake();
	$line = rentalLine($this->customer, '2025-12-20', $this->rental);

	$this->actingAs($this->admin)
		->postJson("/api/admin/licence-order-items/{$line->uuid}/remind", ['body' => '<p>Liebe Ada, <strong>denk an Twinmotion</strong>.</p>'])
		->assertOk()
		->assertJsonPath('data.reminded_at', '2026-11-25')
		->assertJsonPath('data.reminded_by', 'Oliver Büro');

	Mail::assertQueued(RentalRenewalReminder::class, fn (RentalRenewalReminder $mail) => $mail->hasTo($this->customer->email)
		&& str_contains($mail->render(), 'Liebe Ada, <strong')
		&& ! str_contains($mail->render(), 'Guten Tag'));
	expect($line->refresh()->reminded_by)->toBe($this->admin->id);
});

it('sends no reminder without a text', function (?string $body) {
	Mail::fake();
	$line = rentalLine($this->customer, '2025-12-20', $this->rental);

	$this->actingAs($this->admin)->postJson("/api/admin/licence-order-items/{$line->uuid}/remind", ['body' => $body])
		->assertJsonValidationErrors(['body' => 'Nachricht muss ausgefüllt sein.']);

	Mail::assertNothingQueued();
	expect($line->refresh()->reminded_at)->toBeNull();
})->with(['missing' => null, 'an emptied editor' => '<p></p>', 'only a script' => '<script>alert(1)</script>']);

it('cleans the text of what the editor cannot write', function () {
	Mail::fake();
	$line = rentalLine($this->customer, '2025-12-20', $this->rental);

	$this->actingAs($this->admin)
		->postJson("/api/admin/licence-order-items/{$line->uuid}/remind", ['body' => '<p>Hallo</p><script>alert(1)</script><p><a href="javascript:alert(2)">hier</a></p>'])
		->assertOk();

	Mail::assertQueued(RentalRenewalReminder::class, fn (RentalRenewalReminder $mail) => str_contains($mail->render(), 'Hallo')
		&& ! str_contains($mail->render(), 'alert('));
});

it('suggests a text with the end date and a link to renew, which survives being sent unedited', function () {
	$sent = fn (LicenceOrderItem $line): string => html_entity_decode(
		(new RentalRenewalReminder(MessageHtml::sanitize(RentalRenewalReminder::suggestion($line))))->render()
	);

	expect($sent(rentalLine($this->customer, '2025-12-20', $this->rental)))
		->toContain('Deine Jahresmietlizenz läuft am 20.12.2026 ab')
		->toContain('Twinmotion Jahresmietlizenz')
		->toContain('Lizenz verlängern')
		->toContain('href="'.url(SiteUrl::licence($this->product, 'de')).'"');

	// A shop line with no variant on the site links the software list.
	expect($sent(rentalLine($this->customer, '2025-12-20', null)))
		->toContain('href="'.url(SiteUrl::softwareIndex('de')).'"');
});

it('keeps the lines apart in the plain-text part, where the editor sends none', function () {
	(new RentalRenewalReminder('<p>Guten Tag</p><p>Software: Twinmotion<br>Bestellung: 000101</p><ul><li><p>Punkt</p></li></ul><p>Beste Grüsse</p>'))
		->assertSeeInText("Guten Tag\nSoftware: Twinmotion\nBestellung: 000101\nPunkt\n")
		->assertSeeInText("\nBeste Grüsse");
});

it('gives a customer every rental still running, and one ended up to 30 days ago, soonest end first', function () {
	$later = rentalLine($this->customer, '2026-06-01', $this->rental);
	$ended = rentalLine($this->customer, '2025-11-01', null);
	rentalLine($this->customer, '2025-10-01', $this->rental);
	rentalLine($this->customer, '2026-06-01', $this->perpetual);
	rentalLine($this->customer, '2026-06-01', $this->rental, ['price' => '0.00']);
	rentalLine(User::factory()->create(), '2026-06-01', $this->rental);
	$renewed = rentalLine($this->customer, '2025-12-20', $this->rental, ['title' => 'Alt']);

	expect(RentalRenewals::running($this->customer)->pluck('id')->all())->toBe([$ended->id, $later->id])
		->and($renewed->id)->not->toBeIn(RentalRenewals::running($this->customer)->pluck('id')->all());
});

it('shows the customer their rentals on Mein Profil, each with its end and Verlängern', function () {
	Country::query()->firstOrCreate(['code' => 'ch'], ['name' => ['de' => 'Schweiz'], 'order' => 1]);
	$this->customer->update(['email_verified_at' => now(), 'country_code' => 'ch']);
	rentalLine($this->customer, '2026-06-01', $this->rental);
	rentalLine($this->customer, '2025-11-01', null);

	$this->actingAs($this->customer)->get(SiteUrl::customerPortal())->assertOk()
		->assertSeeInOrder(['Mietlizenzen', 'Rhino 7 Mietlizenz', 'Gültig bis 01.11.2026', 'Abgelaufen', SiteUrl::softwareIndex('de'),
			'Twinmotion Jahresmietlizenz', 'Gültig bis 01.06.2027', SiteUrl::licence($this->product, 'de'), 'Verlängern', 'Bestellungen'], false);
});

it('leaves Mietlizenzen off the profile of a customer without one', function () {
	Country::query()->firstOrCreate(['code' => 'ch'], ['name' => ['de' => 'Schweiz'], 'order' => 1]);
	$this->customer->update(['email_verified_at' => now(), 'country_code' => 'ch']);
	rentalLine($this->customer, '2026-06-01', $this->perpetual);

	$this->actingAs($this->customer)->get(SiteUrl::customerPortal())->assertOk()->assertDontSee('Mietlizenzen');
});
