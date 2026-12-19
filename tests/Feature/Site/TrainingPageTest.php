<?php

declare(strict_types=1);

use App\Mail\TrainingEnquiry;
use App\Models\Page;
use App\Models\Testimonial;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Firmenschulung (`04-content.md`, #25): legacy's copy at a new URL, an
 * enquiry mailed to the office, and the testimonials picked for it.
 */
beforeEach(function () {
	Mail::fake();
	config(['mail.admin' => 'office@viak.test']);
	RateLimiter::clear('training:127.0.0.1');
});

function trainingPayload(array $overrides = []): array
{
	return [
		'company' => 'Architekturbüro Muster',
		'name' => 'Anna Muster',
		'email' => 'anna@example.test',
		'phone' => '044 123 45 67',
		'message' => "Rhino für sechs Leute, im Frühling.\nBei uns im Büro.",
		...$overrides,
	];
}

it('renders at /de/firmenschulung with Oliver’s copy, then the enquiry', function () {
	$this->get('/de/firmenschulung')
		->assertOk()
		->assertSee('<title>Firmenschulung • Visualisierungs-Akademie</title>', false)
		->assertSeeInOrder([
			'Individualschulungen für Firmen und Einzelpersonen',
			// `<br />` and the `+` as its entity since 2026-12-18: [[RichText]]'s
			// sanitizer writes the tree out again, a line break in its closed
			// form and an address's punctuation as entities. A browser reads
			// both back as before, `tel:+41435014040`.
			'Was ist Ihr Thema?<br />Gemeinsam finden wir',
			'href="tel:&#43;41435014040"',
			'Anfrage', 'Firmenschulung anfragen',
			'name="company"', 'name="name"', 'name="email"', 'name="phone"', 'name="message"',
			'Anfrage senden',
		], false);
});

it('shows the heading and text as edited in the dashboard', function () {
	Page::for('firmenschulung')->update(['content' => ['heading' => 'Für Teams', 'text' => '<p>Neu geschrieben.</p>']]);

	$this->get('/de/firmenschulung')->assertOk()->assertSeeInOrder(['Für Teams', 'Neu geschrieben.'])
		->assertDontSee('Individualschulungen für Firmen und Einzelpersonen');
});

it('301s legacy’s indexed url to it, and lists it in the sitemap', function () {
	$this->get('/de/individualschulungen')->assertMovedPermanently()->assertRedirect('/de/firmenschulung');

	$this->get('/sitemap.xml')->assertSee('/de/firmenschulung');
});

it('stays out of the nav, and Kontakt and the Kurse filter link to it', function () {
	$html = $this->get('/de/angebote/kurse')->assertSee('href="/de/firmenschulung"', false)->getContent();
	$nav = Str::between($html, 'aria-label="Hauptnavigation"', '</nav>');

	expect($nav)->toContain('Kontakt')->not->toContain('/de/firmenschulung');
	$this->get('/de/kontakt')->assertSee('href="/de/firmenschulung"', false)->assertSee('Anfrage für eine Firmenschulung?');
});

it('mails the enquiry to the office only, with the contact person to reply to', function () {
	$this->post('/de/firmenschulung', trainingPayload())
		->assertRedirect('/de/firmenschulung#anfrage')
		->assertSessionHas('training', 'sent');

	Mail::assertQueued(TrainingEnquiry::class, fn (TrainingEnquiry $mail) => $mail->hasTo('office@viak.test')
		&& $mail->hasReplyTo('anna@example.test', 'Anna Muster')
		&& $mail->company === 'Architekturbüro Muster'
		&& $mail->phone === '044 123 45 67');
	Mail::assertQueuedCount(1);
});

it('renders the mail as a table, the message last and top-aligned', function () {
	$html = (new TrainingEnquiry('Büro <AG>', 'Anna Muster', 'anna@example.test', '044 123 45 67', "eins\nzwei"))->render();

	expect($html)->toContain('Über die Seite Firmenschulung')->not->toContain('Büro <AG>')
		->and($html)->toContain('Büro &lt;AG&gt;')
		->toMatch('/>Telefon<\/td>\s*<td[^>]*><a href="tel:0441234567"[^>]*>044 123 45 67<\/a>/')
		->toMatch('/>Nachricht<\/td>\s*<td[^>]*vertical-align: top[^>]*>eins<br>/');
});

it('lets the phone number be empty, and leaves its row out of the mail', function () {
	$this->post('/de/firmenschulung', trainingPayload(['phone' => '']))->assertSessionHasNoErrors();

	Mail::assertQueued(TrainingEnquiry::class, fn (TrainingEnquiry $mail) => $mail->phone === null);
	expect((new TrainingEnquiry('Büro', 'Anna', 'anna@example.test', null, 'Text'))->render())->not->toContain('>Telefon</td>');
});

it('asks for all four fields, in German, and sends nothing', function () {
	// To the form, not the page top: a referrer carries no fragment.
	$this->from('/de/firmenschulung')->post('/de/firmenschulung', trainingPayload(['company' => '', 'name' => '', 'email' => 'x', 'message' => '']))
		->assertRedirect('/de/firmenschulung#anfrage')
		->assertSessionHasErrors([
			'company' => 'Firma muss ausgefüllt sein.',
			'name' => 'Ansprechperson muss ausgefüllt sein.',
			'email' => 'E-Mail muss eine gültige E-Mail-Adresse sein.',
			'message' => 'Nachricht muss ausgefüllt sein.',
		]);

	Mail::assertNothingQueued();
});

it('tells a bot it worked and sends nothing, and takes five an hour', function () {
	$this->post('/de/firmenschulung', trainingPayload(['website' => 'x']))->assertSessionHas('training', 'sent');
	Mail::assertNothingQueued();

	foreach (range(1, 5) as $i) {
		$this->post('/de/firmenschulung', trainingPayload())->assertSessionHasNoErrors();
	}
	$this->post('/de/firmenschulung', trainingPayload())->assertSessionHasErrors('message');
});

it('shows the testimonials picked for it, in their order, published only', function () {
	$page = Page::for('firmenschulung');
	$first = Testimonial::factory()->create(['quote' => ['de' => 'Erstes Zitat'], 'name' => 'Erste Person']);
	$second = Testimonial::factory()->create(['quote' => ['de' => 'Zweites Zitat'], 'name' => 'Zweite Person']);
	$hidden = Testimonial::factory()->create(['quote' => ['de' => 'Verstecktes Zitat'], 'publish' => false]);
	Testimonial::factory()->create(['quote' => ['de' => 'Nicht gewählt']]);

	$page->testimonials()->attach([$second->id => ['order' => 2], $first->id => ['order' => 1], $hidden->id => ['order' => 3]]);

	$this->get('/de/firmenschulung')
		->assertSeeInOrder(['Firmenschulung anfragen', 'Kundenmeinungen', '„Erstes Zitat“', 'Erste Person', '„Zweites Zitat“', 'Zweite Person'], false)
		->assertDontSee('Verstecktes Zitat')
		->assertDontSee('Nicht gewählt');
});

it('shows no testimonial cards until one is picked', function () {
	Testimonial::factory()->create();

	$this->get('/de/firmenschulung')->assertDontSee('<blockquote', false);
});

// No prefill from the account (Marcel, 2026-10-06). A refused send still
// keeps what was typed (`old()` in the field).
it('leaves the fields empty for a signed-in visitor', function () {
	$user = User::factory()->create(['first_name' => 'Remo', 'last_name' => 'Kast', 'company' => 'Kast AG', 'email' => 'remo@example.test']);

	$this->actingAs($user)->get('/de/firmenschulung')
		->assertDontSee('value="Kast AG"', false)
		->assertDontSee('value="Remo Kast"', false)
		->assertDontSee('value="remo@example.test"', false);
});

/** `generate_lead` for Google ([[Tracking]], [[19-conversion-tracking]]). */
it('counts a sent enquiry as a Firmenschulung lead, and a bot’s not at all', function () {
	$this->post('/de/firmenschulung', trainingPayload(['website' => 'x']));
	$this->get('/de/firmenschulung')->assertDontSee('generate_lead', false);

	$this->post('/de/firmenschulung', trainingPayload());
	$this->get('/de/firmenschulung')->assertSee('"event":"generate_lead","form_name":"firmenschulung"', false);
});
