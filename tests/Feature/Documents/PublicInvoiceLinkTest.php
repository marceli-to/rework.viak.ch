<?php

declare(strict_types=1);

use App\Actions\Documents\RenderInvoice;
use App\Enums\DocumentType;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\User;
use App\Models\UserDocument;
use Illuminate\Support\Facades\Storage;

/**
 * An invoice's PDF for whoever holds its link ([[DocumentController]]).
 *
 * VIAK's bookkeeping checks every entry in Run My Accounts against its
 * invoice and has no account here. Invoices only, and only through a
 * document row: nothing else on the private disk may be reachable this way.
 */
beforeEach(function () {
	Storage::fake('documents');
});

function renderedInvoice(): Invoice
{
	$invoice = Invoice::factory()->create(['user_id' => User::factory()->create()->id]);
	InvoiceItem::factory()->create(['invoice_id' => $invoice->id]);

	app(RenderInvoice::class)->execute($invoice);

	return $invoice->fresh();
}

it('shows an invoice to a guest holding its link', function () {
	$invoice = renderedInvoice();

	$response = $this->get(route('documents.public-invoice', $invoice))->assertOk();

	expect($response->headers->get('Content-Disposition'))->toStartWith('inline')
		->and($response->headers->get('X-Robots-Tag'))->toBe('noindex, nofollow')
		->and($response->streamedContent())->toStartWith('%PDF-');
});

it('answers 404 for an invoice whose PDF does not exist', function () {
	$this->get(route('documents.public-invoice', Invoice::factory()->create()))->assertNotFound();
});

it('serves an invoice at the address legacy linked to', function () {
	$invoice = renderedInvoice();

	$response = $this->get('/storage/files/'.$invoice->user->uuid.'/'.$invoice->filename)->assertOk();

	expect($response->streamedContent())->toStartWith('%PDF-');
});

it('does not serve another customer\'s invoice under a uuid it does not belong to', function () {
	$invoice = renderedInvoice();

	$this->get('/storage/files/'.User::factory()->create()->uuid.'/'.$invoice->filename)->assertNotFound();
});

it('keeps a participation confirmation behind the login', function () {
	$user = User::factory()->create();
	$document = UserDocument::factory()->create([
		'user_id' => $user->id,
		'type' => DocumentType::ParticipationConfirmation,
		'filename' => 'viak-teilnahmebestaetigung-test.pdf',
	]);
	Storage::disk('documents')->put($document->path(), '%PDF-');

	$this->get('/storage/files/'.$user->uuid.'/'.$document->filename)->assertNotFound();
});

it('serves nothing that has no document row, even when the file is on the disk', function () {
	$user = User::factory()->create();
	Storage::disk('documents')->put('documents/'.$user->uuid.'/viak-rechnung-loose.pdf', '%PDF-');

	$this->get('/storage/files/'.$user->uuid.'/viak-rechnung-loose.pdf')->assertNotFound();
});
