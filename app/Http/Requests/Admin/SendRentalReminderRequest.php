<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Support\MessageHtml;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The text of a renewal reminder, as the admin left it in the box
 * ([[RentalRenewalReminder]]). Cleaned before it is judged, as a course
 * message is ([[PostEventMessageRequest]]): an emptied editor, or one with
 * nothing left once cleaned, is no text.
 */
class SendRentalReminderRequest extends FormRequest
{
	public function authorize(): bool
	{
		return $this->user()?->isAdmin() ?? false;
	}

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
		return ['body' => ['required', 'string']];
	}

	/** @return array<string, string> */
	public function attributes(): array
	{
		return ['body' => 'Nachricht'];
	}
}
