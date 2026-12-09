<?php

declare(strict_types=1);

namespace App\Swops\Models;

use App\Swops\Domain\ComLineMail;
use App\Swops\Domain\ViakOrderMail;
use App\Swops\Support\AppTime;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * A mail of the VIAK mailbox as Software Ops stores it, classified by `ComLineMail::classify`. Closest Python counterpart is `MailItem` in `flow/comline_mail.py`; `fromMailArray` and `toMailArray` convert from and to the mail dicts of `ctx.mails` in `core/tools.py`.
 */
final class SwopsMail extends Model
{
	protected $table = 'swops_mails';

	protected $guarded = [];

	protected function casts(): array
	{
		return [
			'sent_at' => 'datetime',
			'created_at' => 'datetime',
			'updated_at' => 'datetime',
			'shop_number' => 'integer',
			'from_comline' => 'boolean',
			'viak_sent' => 'boolean',
			'to_comline' => 'boolean',
			'own' => 'boolean',
		];
	}

	/**
	 * Stores a mail in the domain shape (`id`, `date`, `from`, `to`, `cc`, `reply_to`, `subject`,
	 * `body`, `thread_id`, `message_id`, `dkim`) with its derived columns. Idempotent by `id`
	 * (`gmail_id`): an existing row is returned unchanged. A list of addresses is stored as one
	 * header line ("a, b"). A mail without a date is dated now.
	 *
	 * @param  array<string, mixed>  $mail
	 */
	public static function fromMailArray(array $mail): self
	{
		$existing = self::where('gmail_id', (string) $mail['id'])->first();
		if ($existing !== null) {
			return $existing;
		}
		$parsed = ComLineMail::parse($mail);
		$messageId = $mail['message_id'] ?? null;
		$date = $mail['date'] ?? null;

		return self::create([
			'gmail_id' => (string) $mail['id'],
			'message_id' => $messageId,
			'thread_id' => $mail['thread_id'] ?? null,
			'sent_at' => AppTime::of($date === null || $date === '' ? CarbonImmutable::now() : CarbonImmutable::parse((string) $date)),
			'from' => self::header($mail['from'] ?? null),
			'to' => self::header($mail['to'] ?? null),
			'cc' => self::header($mail['cc'] ?? null),
			'reply_to' => self::header($mail['reply_to'] ?? null),
			'subject' => (string) ($mail['subject'] ?? ''),
			'body' => (string) ($mail['body'] ?? ''),
			'dkim' => $mail['dkim'] ?? null,
			'kind' => ComLineMail::classify($mail),
			'shop_number' => $parsed?->shopNumber,
			'comline_order_no' => $parsed?->comlineOrderNo,
			'invoice_no' => $parsed?->invoiceNo,
			'from_comline' => ViakOrderMail::fromComline($mail),
			'viak_sent' => ViakOrderMail::isViakSent($mail),
			'to_comline' => array_filter(ViakOrderMail::recipients($mail), ViakOrderMail::isComline(...)) !== [],
			'own' => filled($messageId) && SwopsAction::where('message_id', $messageId)->exists(),
		]);
	}

	/**
	 * The mail in the domain shape, `id` = `gmail_id` and `date` = `sent_at` as UTC ISO 8601.
	 *
	 * @return array<string, mixed>
	 */
	public function toMailArray(): array
	{
		return [
			'id' => $this->gmail_id,
			'message_id' => $this->message_id,
			'thread_id' => $this->thread_id,
			'date' => CarbonImmutable::instance($this->sent_at)->utc()->toIso8601String(),
			'from' => $this->from,
			'to' => $this->to,
			'cc' => $this->cc,
			'reply_to' => $this->reply_to,
			'subject' => $this->subject,
			'body' => $this->body,
			'dkim' => $this->dkim,
		];
	}

	/** A header value as one line: a list of addresses joined by ", ", an empty value null. */
	private static function header(mixed $value): ?string
	{
		if (is_array($value)) {
			$value = implode(', ', array_map(strval(...), $value));
		}

		return $value === null || $value === '' ? null : (string) $value;
	}
}
