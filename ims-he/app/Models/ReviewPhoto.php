<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/** A photo attached to a product review. Stored on the public disk so it can be shown on the product page. */
class ReviewPhoto extends Model
{
    protected $table = 'review_photos';
    protected $primaryKey = 'photo_id';
    public $timestamps = false;
    protected $guarded = [];

    public function review() { return $this->belongsTo(ProductReview::class, 'review_id', 'review_id'); }

    public function url(): string
    {
        return Storage::disk('public')->url($this->path);
    }
}
