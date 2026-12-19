<?php

declare(strict_types=1);

use App\Models\Booking;
use App\Models\Event;
use App\Models\Invoice;
use App\Models\Media;
use App\Models\Message;
use App\Models\User;
use App\Models\UserAddress;
use App\Models\UserDocument;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

/*
 * One customer reaching for another's data, route by route ([[21-security]],
 * *Who may call what*). Every route that takes the uuid of something a person
 * owns is asked here by somebody who does not own it, and has to refuse.
 *
 * Some of these are pinned elsewhere as well, next to the feature they belong
 * to (DocumentTest, BookingApiTest, CourseDocumentsTest, the MCP tests). They
 * are repeated here on purpose: this file is the list the review stands on,
 * and it should read complete without the others.
 *
 * The uuids are unguessable, so none of this is reachable by counting. The
 * point is the second line of defence: a uuid that leaks — in a mail
 * forwarded, a screenshot, a log — must not be enough.
 */

beforeEach(function () {
	Storage::fake('documents');
	Storage::fake('attachments');

	$this->owner = User::factory()->create();
	$this->stranger = User::factory()->create();
});

describe('addresses', function () {
	beforeEach(function () {
		$this->address = UserAddress::factory()->for($this->owner)->create(['city' => 'Chur']);
	});

	it('refuses another customer’s address through the API', function () {
		Sanctum::actingAs($this->stranger);

		$this->putJson("/api/addresses/{$this->address->uuid}", ['city' => 'Bern'])->assertForbidden();
		$this->deleteJson("/api/addresses/{$this->address->uuid}")->assertForbidden();

		expect($this->address->fresh())->city->toBe('Chur')->deleted_at->toBeNull();
	});

	it('refuses another customer’s address in the portal', function () {
		$this->actingAs($this->stranger);

		$this->get("/de/konto/adresse/bearbeiten/{$this->address->uuid}")->assertForbidden();
		$this->put("/de/konto/adresse/{$this->address->uuid}", ['city' => 'Bern'])->assertForbidden();
		$this->delete("/de/konto/adresse/{$this->address->uuid}")->assertForbidden();

		expect($this->address->fresh())->city->toBe('Chur')->deleted_at->toBeNull();
	});

	it('will not put another customer’s address on an order at checkout', function () {
		$this->actingAs($this->stranger)
			->post('/de/checkout/address', ['invoice_address' => $this->address->uuid])
			->assertSessionHasErrors('invoice_address');
	});

	it('lists only the customer’s own addresses', function () {
		Sanctum::actingAs($this->stranger);

		$this->getJson('/api/addresses')->assertOk()->assertJsonCount(0, 'data');
	});
});

describe('bookings', function () {
	beforeEach(function () {
		$this->booking = Booking::factory()->for($this->owner)->create();
	});

	it('refuses another customer’s booking: reading, cancelling, adding a rental', function () {
		Sanctum::actingAs($this->stranger);

		$this->getJson("/api/bookings/{$this->booking->uuid}")->assertForbidden();
		$this->patchJson("/api/bookings/{$this->booking->uuid}/cancel")->assertForbidden();
		$this->patchJson("/api/bookings/{$this->booking->uuid}/rental", ['rental' => true])->assertForbidden();

		expect($this->booking->fresh())->cancelled_at->toBeNull()->has_rental->toBeFalse();
	});

	it('does not show a course page to someone who has not booked it', function () {
		$this->actingAs($this->stranger)
			->get("/de/konto/kurs/veranstaltung/{$this->booking->event->uuid}")
			->assertNotFound();
	});
});

describe('documents and invoices', function () {
	it('refuses another customer’s document', function () {
		$document = UserDocument::factory()->for($this->owner)->onDisk()->create();

		$this->actingAs($this->stranger)->get("/dokumente/{$document->uuid}")->assertForbidden();
	});

	it('will not show or start paying another customer’s invoice', function () {
		$invoice = Invoice::factory()->for($this->owner)->create();

		$this->actingAs($this->stranger);

		$this->get("/de/zahlung/rechnung/{$invoice->uuid}")->assertNotFound();
		$this->post("/de/zahlung/rechnung/{$invoice->uuid}")->assertNotFound();
	});

	it('keeps a Firmenkurs invoice to the office', function () {
		$invoice = Invoice::factory()->create();

		$this->actingAs($this->stranger)->get("/dokumente/firmenrechnung/{$invoice->uuid}")->assertForbidden();
		$this->actingAs(User::factory()->expert()->create())->get("/dokumente/firmenrechnung/{$invoice->uuid}")->assertForbidden();
	});
});

describe('a course’s thread and files', function () {
	beforeEach(function () {
		$this->event = Event::factory()->create();
		Booking::factory()->for($this->owner)->for($this->event)->create();

		$this->expert = User::factory()->expert()->create();
		$this->event->experts()->attach($this->expert);

		$this->message = Message::factory()->for($this->event)->for($this->expert, 'author')->create();
		$this->file = Media::factory()->for($this->event, 'mediable')->create(['file' => 'skript.pdf', 'mime_type' => 'application/pdf']);
		$this->attachment = Media::factory()->for($this->message, 'mediable')->create(['file' => 'beilage.pdf', 'mime_type' => 'application/pdf']);
	});

	it('refuses the thread to someone without a seat', function () {
		Sanctum::actingAs($this->stranger);

		$this->getJson("/api/events/{$this->event->uuid}/messages")->assertForbidden();
	});

	it('lets nobody but the course’s staff write to it, a student with a seat included', function () {
		Sanctum::actingAs($this->owner);

		$this->postJson("/api/events/{$this->event->uuid}/messages", ['subject' => 'x', 'body' => 'y'])->assertForbidden();
	});

	it('lets only the author or an admin delete a message', function () {
		Sanctum::actingAs($this->owner);
		$this->deleteJson("/api/messages/{$this->message->uuid}")->assertForbidden();

		Sanctum::actingAs(User::factory()->expert()->create());
		$this->deleteJson("/api/messages/{$this->message->uuid}")->assertForbidden();

		expect($this->message->fresh())->not->toBeNull();
	});

	it('refuses the course’s files and a message’s attachment to someone without a seat', function () {
		$this->actingAs($this->stranger);

		$this->get("/medien/{$this->file->uuid}")->assertForbidden();
		$this->get("/medien/{$this->attachment->uuid}")->assertForbidden();
	});

	it('closes the files again when the seat is cancelled', function () {
		$this->owner->bookings()->update(['cancelled_at' => now()]);

		$this->actingAs($this->owner)->get("/medien/{$this->file->uuid}")->assertForbidden();
	});
});

describe('the expert portal', function () {
	beforeEach(function () {
		$this->event = Event::factory()->create();
		$this->event->experts()->attach(User::factory()->expert()->create());
		Booking::factory()->for($this->event)->create();

		$this->file = Media::factory()->for($this->event, 'mediable')->create(['file' => 'skript.pdf', 'mime_type' => 'application/pdf']);
		$this->other = User::factory()->expert()->create();
	});

	/*
	 * Legacy's participant list was gated by the role alone: any of its 18
	 * experts could fetch the students of any course ([[08-accounts]],
	 * finding 5). Here every portal route goes through one check.
	 */
	it('shows an expert nothing of a course they do not teach', function (string $method, string $path, int $status = 404) {
		$path = str_replace(['{event}', '{media}'], [$this->event->uuid, $this->file->uuid], $path);

		$this->actingAs($this->other)->call($method, $path)->assertStatus($status);

		expect($this->event->messages()->count())->toBe(0)
			->and($this->file->fresh())->not->toBeNull();
	})->with([
		'the course' => ['GET', '/de/experte/profil/kurs/veranstaltung/{event}'],
		'the participant list' => ['GET', '/de/experte/profil/kurs/veranstaltung/{event}/teilnehmerliste'],
		'the message form' => ['GET', '/de/experte/profil/kurs/veranstaltung/{event}/message'],
		// Refused by PostEventMessageRequest before the controller looks.
		'posting a message' => ['POST', '/de/experte/profil/kurs/veranstaltung/{event}/message', 403],
		'the upload form' => ['GET', '/de/experte/profil/kurs/veranstaltung/{event}/file-upload'],
		'deleting a file' => ['DELETE', '/de/experte/profil/kurs/veranstaltung/{event}/dokumente/{media}'],
	]);

	it('keeps the portal from customers altogether', function () {
		$this->actingAs($this->stranger)
			->get("/de/experte/profil/kurs/veranstaltung/{$this->event->uuid}")
			->assertForbidden();
	});

	it('does not let an expert delete a course file through a course they do teach', function () {
		$own = Event::factory()->create();
		$own->experts()->attach($this->other);

		$this->actingAs($this->other)
			->delete("/de/experte/profil/kurs/veranstaltung/{$own->uuid}/dokumente/{$this->file->uuid}")
			->assertForbidden();

		expect($this->file->fresh())->not->toBeNull();
	});
});

describe('staff routes', function () {
	it('keeps the dashboard API and the licence warehouse from customers and experts', function (string $role) {
		$user = $role === 'expert' ? User::factory()->expert()->create() : $this->stranger;

		Sanctum::actingAs($user);
		$this->getJson('/api/admin/customers')->assertForbidden();
		$this->getJson("/api/admin/customers/{$this->owner->uuid}")->assertForbidden();
		$this->getJson('/api/admin/invoices')->assertForbidden();

		$this->actingAs($user)->get('/software-ops')->assertForbidden();
	})->with(['customer', 'expert']);
});
