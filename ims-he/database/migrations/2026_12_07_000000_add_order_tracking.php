<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Order tracking for online orders, like e-commerce apps:
 *   Delivery: Placed > Confirmed > Packed > Out for delivery > Delivered
 *   Pickup:   Placed > Confirmed > Packed > Ready for pickup > Picked up
 * invoices.tracking_status is the current step; order_status_updates keeps when each step happened and who set it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->string('tracking_status', 30)->nullable()->after('status');
        });

        Schema::create('order_status_updates', function (Blueprint $t) {
            $t->increments('update_id');
            $t->unsignedInteger('invoice_id');
            $t->string('status', 30);
            $t->unsignedInteger('user_id')->nullable();     // staff who set it; empty when the customer placed the order
            $t->dateTime('created_at')->useCurrent();

            $t->foreign('invoice_id')->references('invoice_id')->on('invoices')->cascadeOnDelete();
            $t->foreign('user_id')->references('user_id')->on('users')->nullOnDelete();
        });

        // Existing online orders: Pending ones are "Placed"; finished ones get their final step.
        foreach (DB::table('invoices')->where('channel', 'Online')->get(['invoice_id', 'status', 'fulfillment', 'invoice_date']) as $order) {
            $final = $order->fulfillment === 'Pickup' ? 'Picked up' : 'Delivered';
            $step = match ($order->status) {
                'Completed' => $final,
                'Cancelled' => 'Cancelled',
                default => 'Placed',
            };

            DB::table('invoices')->where('invoice_id', $order->invoice_id)->update(['tracking_status' => $step]);
            DB::table('order_status_updates')->insert(['invoice_id' => $order->invoice_id, 'status' => 'Placed', 'created_at' => $order->invoice_date]);
            if ($step !== 'Placed') {
                DB::table('order_status_updates')->insert(['invoice_id' => $order->invoice_id, 'status' => $step, 'created_at' => $order->invoice_date]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('order_status_updates');
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn('tracking_status');
        });
    }
};
