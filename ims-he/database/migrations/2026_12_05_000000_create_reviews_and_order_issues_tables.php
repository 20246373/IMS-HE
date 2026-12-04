<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * After an online order is Completed the customer can rate each product in it (one review per product per order),
 * and report a problem with an item (damaged, wrong or not as described) with photo proof, choosing a Return,
 * Refund or free Replacement that staff then approve or reject.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_reviews', function (Blueprint $t) {
            $t->increments('review_id');
            $t->unsignedInteger('invoice_id');
            $t->unsignedInteger('customer_id');
            $t->unsignedInteger('product_id');
            $t->unsignedTinyInteger('rating');
            $t->text('comment')->nullable();
            $t->dateTime('created_at')->useCurrent();

            $t->unique(['invoice_id', 'product_id']);
            $t->foreign('invoice_id')->references('invoice_id')->on('invoices')->cascadeOnDelete();
            $t->foreign('customer_id')->references('customer_id')->on('customers')->cascadeOnDelete();
            $t->foreign('product_id')->references('product_id')->on('products')->cascadeOnDelete();
        });

        Schema::create('order_issues', function (Blueprint $t) {
            $t->increments('issue_id');
            $t->unsignedInteger('invoice_id');
            $t->unsignedInteger('customer_id');
            $t->unsignedInteger('invoice_item_id');
            $t->unsignedInteger('quantity');
            $t->string('reason', 30);
            $t->text('description');
            $t->string('resolution', 20);
            $t->string('status', 20)->default('Pending');
            $t->decimal('refund_amount', 10, 2)->nullable();
            $t->text('staff_note')->nullable();
            $t->unsignedInteger('handled_by')->nullable();
            $t->dateTime('handled_at')->nullable();
            $t->dateTime('created_at')->useCurrent();

            $t->foreign('invoice_id')->references('invoice_id')->on('invoices')->cascadeOnDelete();
            $t->foreign('customer_id')->references('customer_id')->on('customers')->cascadeOnDelete();
            $t->foreign('invoice_item_id')->references('invoice_item_id')->on('invoice_items')->cascadeOnDelete();
            $t->foreign('handled_by')->references('user_id')->on('users')->nullOnDelete();
        });

        Schema::create('order_issue_photos', function (Blueprint $t) {
            $t->increments('photo_id');
            $t->unsignedInteger('issue_id');
            $t->string('path', 255);

            $t->foreign('issue_id')->references('issue_id')->on('order_issues')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_issue_photos');
        Schema::dropIfExists('order_issues');
        Schema::dropIfExists('product_reviews');
    }
};
