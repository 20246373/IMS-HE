<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_addresses', function (Blueprint $table): void {
            $table->increments('address_id');
            $table->unsignedInteger('customer_id');
            $table->string('label', 50)->nullable();
            $table->string('address', 100);
            $table->boolean('is_default')->default(false);
            $table->timestamps();
            $table->foreign('customer_id')->references('customer_id')->on('customers')->cascadeOnDelete();
            $table->index(['customer_id', 'is_default']);
        });

        Schema::table('invoices', function (Blueprint $table): void {
            $table->unsignedInteger('delivery_address_id')->nullable()->after('customer_id');
            $table->string('delivery_address', 100)->nullable()->after('fulfillment');
            $table->foreign('delivery_address_id')->references('address_id')->on('customer_addresses')->nullOnDelete();
        });

        DB::table('customers')->whereNotNull('address')->where('address', '<>', '')
            ->orderBy('customer_id')->get(['customer_id', 'address'])->each(function ($customer): void {
                $addressId = DB::table('customer_addresses')->insertGetId([
                    'customer_id' => $customer->customer_id,
                    'address' => $customer->address,
                    'is_default' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                DB::table('invoices')->where('customer_id', $customer->customer_id)
                    ->where('fulfillment', 'Delivery')->whereNull('delivery_address_id')
                    ->update(['delivery_address_id' => $addressId, 'delivery_address' => $customer->address]);
            });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table): void {
            $table->dropForeign(['delivery_address_id']);
            $table->dropColumn(['delivery_address_id', 'delivery_address']);
        });

        Schema::dropIfExists('customer_addresses');
    }
};