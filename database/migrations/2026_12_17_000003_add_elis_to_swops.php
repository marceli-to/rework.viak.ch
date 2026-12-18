<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Software Ops' eLIS path (`app/Swops/Elis`, `.rework/20-elis.md`).
 *
 * - **`swops_orders`**: the one eLIS delivery of an order. `elis_attempted_at` is set before the
 *   call that delivers, so a call whose answer was lost is recognised; `elis_order_id` is eLIS's
 *   id of the delivery (null when it was only found again by our order number);
 *   `elis_delivered_by` is the person who pressed the button, null for Software Ops on its own;
 *   `elis_mail_at` is when our own mail to the customer went out.
 * - **`swops_elis_stock`**: the stock per eLIS product as last read, and when a low-stock warning
 *   went out for it. No licence and no key is stored anywhere.
 */
return new class extends Migration
{
	public function up(): void
	{
		Schema::table('swops_orders', function (Blueprint $table): void {
			$table->dateTime('elis_attempted_at')->nullable();
			$table->string('elis_order_id', 40)->nullable();
			$table->dateTime('elis_delivered_at')->nullable();
			$table->foreignId('elis_delivered_by')->nullable()->constrained('users')->nullOnDelete();
			$table->dateTime('elis_mail_at')->nullable();
		});

		Schema::create('swops_elis_stock', function (Blueprint $table): void {
			$table->string('product_id', 40)->primary();
			$table->unsignedInteger('valid');
			$table->dateTime('read_at');
			$table->dateTime('alerted_at')->nullable();
			$table->timestamps();
		});
	}

	public function down(): void
	{
		Schema::dropIfExists('swops_elis_stock');

		Schema::table('swops_orders', function (Blueprint $table): void {
			$table->dropConstrainedForeignId('elis_delivered_by');
			$table->dropColumn(['elis_attempted_at', 'elis_order_id', 'elis_delivered_at', 'elis_mail_at']);
		});
	}
};
