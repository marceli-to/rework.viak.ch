<?php

declare(strict_types=1);

namespace App\Http\Requests\Messages;

use App\Models\Media;
use App\Models\Message;
use App\Support\MessageHtml;
use Illuminate\Foundation\Http\FormRequest;

class PostMessageRequest extends FormRequest
{
	public function authorize(): bool
	{
		return $this->user()?->can('create', [Message::class, $this->route('event')]) ?? false;
	}

	/**
	 * The body is cleaned **before** it is validated, as the form's is
	 * ([[PostEventMessageRequest]]) — and always, because this endpoint has
	 * no plain-text form: what it stores is printed as HTML to every student
	 * on the course and to the dashboard ([[RichText]], which keeps
	 * attributes).
	 *
	 * **It stored the body as sent until 2026-12-18.** The two forms were
	 * cleaned and this was not, so an expert's hand-made request could put
	 * `<a href="javascript:…">` or an `onmouseover` in front of an admin
	 * (`Open-Questions.md`, 92). Nothing on the site posts here; the hole was
	 * the endpoint itself.
	 */
	protected function prepareForValidation(): void
	{
		if (! is_string($this->input('body'))) {
			return;
		}

		$body = MessageHtml::sanitize($this->input('body'));

		$this->merge(['body' => MessageHtml::isBlank($body) ? '' : $body]);
	}

	/** @return array<string, mixed> */
	public function rules(): array
	{
		return [
			'subject' => ['required', 'string', 'max:255'],
			'body' => ['required', 'string'],
			'attachments' => ['sometimes', 'array', 'max:10'],
			'attachments.*' => ['uuid', 'exists:media,uuid'],
			'copy_to_me' => ['sometimes', 'boolean'],
		];
	}

	/** @return array<int, Media> */
	public function attachments(): array
	{
		return Media::query()
			->whereIn('uuid', (array) $this->input('attachments', []))
			->get()
			->all();
	}
}
