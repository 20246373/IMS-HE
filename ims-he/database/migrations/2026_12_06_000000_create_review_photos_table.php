<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Photos a customer can attach to a product review (shown under the review on the product page). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('review_photos', function (Blueprint $t) {
            $t->increments('photo_id');
            $t->unsignedInteger('review_id');
            $t->string('path', 255);

            $t->foreign('review_id')->references('review_id')->on('product_reviews')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('review_photos');
    }
};
