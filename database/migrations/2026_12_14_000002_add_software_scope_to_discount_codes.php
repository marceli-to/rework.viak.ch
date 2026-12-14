<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Discount codes for software ([[13-checkout]], *Software codes*): a code
 * covers courses, software or both, and may be limited to given products or
 * manufacturers. Every existing code stays a course code.
 *
 * A licence order remembers its code and, in a mixed basket, the checkout it
 * belongs to, so a code used once on courses and licences together counts
 * once ([[DiscountCode::timesUsed]]). Each order line keeps its share of the
 * discount, which is what its invoice line was raised with.
 */
return new class extends Migration
{
	public function up(): void
	{
		Schema::table('discount_codes', function (Blueprint $table) {
			$table->string('applies_to', 10)->default('courses')->after('type');
		});

		Schema::create('discount_code_licence_product', function (Blueprint $table) {
			$table->foreignId('discount_code_id')->constrained()->cascadeOnDelete();
			$table->foreignId('licence_product_id')->constrained()->cascadeOnDelete();
			$table->primary(['discount_code_id', 'licence_product_id']);
		});

		Schema::create('discount_code_manufacturer', function (Blueprint $table) {
			$table->foreignId('discount_code_id')->constrained()->cascadeOnDelete();
			$table->foreignId('manufacturer_id')->constrained()->cascadeOnDelete();
			$table->primary(['discount_code_id', 'manufacturer_id']);
		});

		Schema::table('licence_orders', function (Blueprint $table) {
			$table->foreignId('discount_code_id')->nullable()->after('invoice_id')->constrained()->nullOnDelete();
			$table->foreignId('checkout_id')->nullable()->after('discount_code_id')->constrained()->nullOnDelete();
		});

		Schema::table('licence_order_items', function (Blueprint $table) {
			$table->decimal('discount', 10, 2)->default(0)->after('quantity');
		});
	}

	public function down(): void
	{
		Schema::table('licence_order_items', fn (Blueprint $table) => $table->dropColumn('discount'));
		Schema::table('licence_orders', function (Blueprint $table) {
			$table->dropConstrainedForeignId('checkout_id');
			$table->dropConstrainedForeignId('discount_code_id');
		});
		Schema::dropIfExists('discount_code_manufacturer');
		Schema::dropIfExists('discount_code_licence_product');
		Schema::table('discount_codes', fn (Blueprint $table) => $table->dropColumn('applies_to'));
	}
};
