<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Software Ops tables (`swops_*`). Self-contained: the only links into the
 * app are foreign keys to `licence_orders` and `licence_order_items`.
 *
 * - **`swops_orders` / `swops_lines`**: the automation fields of an app order
 *   and line, one row each (`core/models.py`).
 * - **`swops_events`**: the inbox the processor reads in time order.
 * - **`swops_outcomes`**: one row per `flow/replay.py` `_event_rows` row.
 * - **`swops_history`, `swops_mails`, `swops_actions`, `swops_alerts`**: the
 *   order history, the mailbox copy, what `core/standin.py` recorded, and the
 *   deadline alerts already raised.
 * - **`swops_supplier_articles`**: the article numbers (`flow/articles.py`).
 */
return new class extends Migration
{
	public function up(): void
	{
		Schema::create('swops_orders', function (Blueprint $table): void {
			$table->id();
			$table->foreignId('licence_order_id')->unique()->constrained()->cascadeOnDelete();
			$table->dateTime('paid_at')->nullable();
			$table->boolean('frozen')->default(false);
			$table->dateTime('other_handed_at')->nullable();
			$table->timestamps();
		});

		Schema::create('swops_lines', function (Blueprint $table): void {
			$table->id();
			$table->foreignId('licence_order_item_id')->unique()->constrained()->cascadeOnDelete();
			$table->dateTime('supplier_ordered_at')->nullable();
			$table->dateTime('confirmed_at')->nullable();
			$table->dateTime('issued_at')->nullable();
			$table->dateTime('delivered_at')->nullable();
			$table->string('supplier_order_no', 20)->nullable();
			$table->string('licence_id')->nullable();
			$table->date('licence_end')->nullable();
			$table->boolean('licence_end_estimated')->default(false);
			$table->date('renews_end')->nullable();
			$table->timestamps();
		});

		Schema::create('swops_events', function (Blueprint $table): void {
			$table->id();
			$table->string('event_id', 191)->unique();
			$table->string('type', 20);
			$table->unsignedTinyInteger('priority');
			$table->dateTime('occurred_at');
			$table->json('payload');
			$table->dateTime('processed_at')->nullable();
			$table->dateTime('failed_at')->nullable();
			$table->text('error')->nullable();
			$table->timestamps();
			$table->index(['processed_at', 'occurred_at', 'priority', 'id']);
		});

		Schema::create('swops_outcomes', function (Blueprint $table): void {
			$table->id();
			$table->foreignId('swops_event_id')->nullable()->constrained('swops_events')->nullOnDelete();
			$table->dateTime('time');
			$table->string('event_type', 20);
			$table->unsignedTinyInteger('rule')->nullable();
			$table->string('kind', 20);
			$table->string('reason', 40)->nullable();
			$table->string('route', 10)->nullable();
			$table->string('order_number', 10)->nullable();
			$table->string('event_id', 191);
			$table->text('detail')->nullable();
			$table->json('item_uuids');
			$table->timestamps();
		});

		Schema::create('swops_history', function (Blueprint $table): void {
			$table->id();
			$table->foreignId('licence_order_id')->constrained()->cascadeOnDelete();
			$table->dateTime('occurred_at');
			$table->string('actor', 60);
			$table->string('kind', 40);
			$table->text('text');
			$table->timestamp('created_at')->nullable();
		});

		Schema::create('swops_mails', function (Blueprint $table): void {
			$table->id();
			$table->string('gmail_id', 64)->unique();
			$table->string('message_id', 255)->nullable()->index();
			$table->string('thread_id', 255)->nullable()->index();
			$table->dateTime('sent_at');
			$table->text('from')->nullable();
			$table->text('to')->nullable();
			$table->text('cc')->nullable();
			$table->text('reply_to')->nullable();
			$table->text('subject');
			$table->longText('body');
			$table->string('dkim', 10)->nullable();
			$table->string('kind', 30);
			$table->unsignedInteger('shop_number')->nullable()->index();
			$table->string('comline_order_no', 8)->nullable();
			$table->string('invoice_no', 8)->nullable();
			$table->boolean('from_comline');
			$table->boolean('viak_sent');
			$table->boolean('to_comline');
			$table->boolean('own');
			$table->timestamps();
		});

		Schema::create('swops_actions', function (Blueprint $table): void {
			$table->id();
			$table->string('kind', 30);
			$table->string('key', 100)->nullable();
			$table->foreignId('licence_order_id')->nullable()->constrained()->nullOnDelete();
			$table->foreignId('licence_order_item_id')->nullable()->constrained()->nullOnDelete();
			$table->string('message_id', 255)->nullable();
			$table->json('to')->nullable();
			$table->text('subject')->nullable();
			$table->text('body')->nullable();
			$table->json('data');
			$table->string('mode', 10);
			$table->timestamps();
			$table->unique(['kind', 'key']);
		});

		Schema::create('swops_alerts', function (Blueprint $table): void {
			$table->id();
			$table->foreignId('licence_order_item_id')->constrained()->cascadeOnDelete();
			$table->string('status', 12);
			$table->string('stage', 12);
			$table->dateTime('at');
			$table->timestamps();
			$table->unique(['licence_order_item_id', 'status', 'stage']);
		});

		Schema::create('swops_supplier_articles', function (Blueprint $table): void {
			$table->id();
			$table->string('sku', 40)->unique();
			$table->string('article_no', 40);
			$table->string('comline_title')->nullable();
			$table->boolean('checked');
			$table->string('source')->nullable();
			$table->timestamps();
		});
	}

	public function down(): void
	{
		foreach (['supplier_articles', 'alerts', 'actions', 'mails', 'history', 'outcomes', 'events', 'lines', 'orders'] as $name) {
			Schema::dropIfExists('swops_'.$name);
		}
	}
};
