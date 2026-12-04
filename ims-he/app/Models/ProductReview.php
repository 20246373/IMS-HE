<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductReview extends Model
{
    protected $table = 'product_reviews';
    protected $primaryKey = 'review_id';
    const UPDATED_AT = null;
    protected $guarded = [];

    protected $casts = ['rating' => 'integer'];

    /** Photos a customer may attach to a review. */
    public const MAX_PHOTOS = 4;

    public function invoice() { return $this->belongsTo(Invoice::class, 'invoice_id', 'invoice_id'); }
    public function customer() { return $this->belongsTo(Customer::class, 'customer_id', 'customer_id'); }
    public function product() { return $this->belongsTo(Product::class, 'product_id', 'product_id'); }
    public function photos() { return $this->hasMany(ReviewPhoto::class, 'review_id', 'review_id'); }

    /** "Juan C." : enough to be recognisable on the storefront without showing a full name. */
    public function reviewerName(): string
    {
        $first = trim((string) $this->customer?->first_name);
        $last = trim((string) $this->customer?->last_name);

        if ($first === '') {
            return 'Customer';
        }

        return $last === '' ? $first : $first.' '.mb_substr($last, 0, 1).'.';
    }
}
