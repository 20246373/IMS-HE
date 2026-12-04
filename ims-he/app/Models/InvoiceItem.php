<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InvoiceItem extends Model
{
    protected $table = 'invoice_items';
    protected $primaryKey = 'invoice_item_id';
    public $timestamps = false;
    protected $guarded = [];

    public function invoice() { return $this->belongsTo(Invoice::class, 'invoice_id', 'invoice_id'); }
    public function product() { return $this->belongsTo(Product::class, 'product_id', 'product_id'); }
    public function issues() { return $this->hasMany(OrderIssue::class, 'invoice_item_id', 'invoice_item_id'); }

    /** How many of this line can still be reported: Pending and Approved reports use up quantity, Rejected ones do not. */
    public function reportableQuantity(): int
    {
        $reported = (int) $this->issues->where('status', '!=', 'Rejected')->sum('quantity');

        return max(0, (int) $this->quantity - $reported);
    }
}
