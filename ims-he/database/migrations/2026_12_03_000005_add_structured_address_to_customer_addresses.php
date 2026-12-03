<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_addresses', function (Blueprint $table): void {
            $table->string('street', 100)->nullable()->after('label');
            $table->string('barangay', 60)->nullable()->after('street');
            $table->string('city', 60)->nullable()->after('barangay');
            $table->string('province', 60)->nullable()->after('city');
            $table->string('region', 60)->nullable()->after('province');
            $table->string('address', 255)->change();   // the combined one-line text is longer now
        });

        Schema::table('customers', function (Blueprint $table): void {
            $table->string('address', 255)->nullable()->change();
        });

        Schema::table('invoices', function (Blueprint $table): void {
            $table->string('delivery_address', 255)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('customer_addresses', function (Blueprint $table): void {
            $table->dropColumn(['street', 'barangay', 'city', 'province', 'region']);
        });
    }
};
