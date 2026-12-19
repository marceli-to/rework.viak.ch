<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Which reminder an admin has had before the two-factor switch date
 * ([[RemindTwoFactor]], [[21-security]], *Two-factor for admins*; TASK-9):
 * each kind goes to each person once, whatever happens to the date or to the
 * schedule.
 */
return new class extends Migration
{
	public function up(): void
	{
		Schema::create('two_factor_reminders', function (Blueprint $table) {
			$table->id();
			$table->foreignId('user_id')->constrained()->cascadeOnDelete();
			// announce, week or day ([[TwoFactorReminderMail]]).
			$table->string('kind', 16);
			// `dateTime`: a lone `timestamp NOT NULL` gets `ON UPDATE
			// CURRENT_TIMESTAMP` on production's MariaDB ([[add_two_factor_to_users]]).
			$table->dateTime('sent_at');
			$table->unique(['user_id', 'kind']);
		});
	}

	public function down(): void
	{
		Schema::dropIfExists('two_factor_reminders');
	}
};
