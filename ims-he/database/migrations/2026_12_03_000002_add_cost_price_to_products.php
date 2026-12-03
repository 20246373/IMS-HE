<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Material purchases are inventory/assets, not losses. Deliveries no longer post an Expense
 * ledger entry; instead each product keeps a moving-average unit cost that is used to record
 * cost of goods sold when the item is sold.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->decimal('cost_price', 12, 2)->default(0)->after('unit_price');
        });

        // Seed the cost basis from the latest purchase order line for existing products.
        DB::statement(
            'UPDATE products SET cost_price = COALESCE((SELECT poi.unit_cost FROM purchase_order_items poi '
            .'WHERE poi.product_id = products.product_id ORDER BY poi.po_item_id DESC LIMIT 1), 0)'
        );

        // Historical delivery postings were Expenses; remove them so they stop counting as losses.
        DB::table('ledger_entries')
            ->where('entry_type', 'Expense')
            ->where('reference_type', 'PO')
            ->where('description', 'like', 'Delivery - PO #%')
            ->delete();
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('cost_price');
        });
    }
};
