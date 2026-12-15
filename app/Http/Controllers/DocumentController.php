<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\DocumentType;
use App\Models\Invoice;
use App\Models\User;
use App\Models\UserDocument;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Hands a customer their own PDF ([[08-accounts]]).
 *
 * The authenticated replacement for legacy's arrangement, where the files sat
 * under the `public/storage` symlink and the only thing standing between an
 * invoice and anyone who wanted it was a uuid in the URL.
 *
 * **Invoices are the exception, since 2026-12-15** (Marcel): VIAK's
 * bookkeeping checks each entry in Run My Accounts against its invoice and
 * has no account here, so an invoice PDF is again reachable by anyone holding
 * its link ([[publicInvoice]], [[legacyInvoice]]). Invoices only: a
 * participation confirmation stays behind the policy.
 */
class DocumentController extends Controller
{
	public function show(UserDocument $document): StreamedResponse
	{
		$this->authorize('view', $document);

		abort_unless(Storage::disk('documents')->exists($document->path()), 404);

		return Storage::disk('documents')->download(
			$document->path(),
			$document->filename,
			['Cache-Control' => 'private, no-store'],
		);
	}

	/** A Firmenkurs's invoice ([[RenderInvoice::forCompany]]); the route lets admins only in. */
	public function companyInvoice(Invoice $invoice): StreamedResponse
	{
		$path = $invoice->companyPdfPath();

		abort_unless($path !== null && Storage::disk('documents')->exists($path), 404);

		return Storage::disk('documents')->download($path, $invoice->filename, ['Cache-Control' => 'private, no-store']);
	}

	/**
	 * An invoice's PDF without a login: the link [[RunMyAccounts]] posts with
	 * every entry. By the invoice's uuid, not its filename, which changes
	 * when the invoice's date does ([[RenderInvoice]]).
	 */
	public function publicInvoice(Invoice $invoice): StreamedResponse
	{
		return $this->inline($invoice->document?->path() ?? $invoice->companyPdfPath(), $invoice->filename);
	}

	/**
	 * Legacy's address, `/storage/files/{user uuid}/{filename}`: the 569
	 * entries already in Run My Accounts link to it. The port kept both the
	 * uuids and the filenames, so the same two segments find the file on the
	 * private disk. Looked up through the document row, never the disk, so
	 * nothing but an invoice can be asked for.
	 */
	public function legacyInvoice(string $uuid, string $filename): StreamedResponse
	{
		$document = UserDocument::query()
			->whereBelongsTo(User::where('uuid', $uuid)->firstOrFail())
			->where('type', DocumentType::Invoice)
			->where('filename', $filename)
			->firstOrFail();

		return $this->inline($document->path(), $document->filename);
	}

	/** Shown in the browser, not downloaded, and kept out of caches and search engines. */
	private function inline(?string $path, ?string $filename): StreamedResponse
	{
		abort_unless($path !== null && Storage::disk('documents')->exists($path), 404);

		return Storage::disk('documents')->response($path, $filename, [
			'Cache-Control' => 'private, no-store',
			'X-Robots-Tag' => 'noindex, nofollow',
		]);
	}
}
