<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Defense revisions for checkout: a delivery fee on the invoice (already part of total_amount), the pickup date and
 * time the customer chose, and a product weight so the delivery fee can be based on package weight.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->decimal('delivery_fee', 10, 2)->default(0)->after('total_amount');
            $table->dateTime('pickup_at')->nullable()->after('fulfillment');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->decimal('weight_kg', 8, 2)->nullable()->after('unit_price');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('weight_kg');
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn(['delivery_fee', 'pickup_at']);
        });
    }
};
