<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A customer's report of a problem with an item of a completed online order, and the resolution they asked for. */
class OrderIssue extends Model
{
    public const REASONS = ['Damaged item', 'Wrong item', 'Not as described'];

    public const RESOLUTIONS = ['Return', 'Refund', 'Replacement'];

    public const STATUSES = ['Pending', 'Approved', 'Rejected'];

    /** Photos a customer may attach, and the most the form accepts. */
    public const MAX_PHOTOS = 4;

    protected $table = 'order_issues';
    protected $primaryKey = 'issue_id';
    const UPDATED_AT = null;
    protected $guarded = [];

    protected $casts = ['refund_amount' => 'decimal:2', 'handled_at' => 'datetime'];

    public function invoice() { return $this->belongsTo(Invoice::class, 'invoice_id', 'invoice_id'); }
    public function customer() { return $this->belongsTo(Customer::class, 'customer_id', 'customer_id'); }
    public function item() { return $this->belongsTo(InvoiceItem::class, 'invoice_item_id', 'invoice_item_id'); }
    public function photos() { return $this->hasMany(OrderIssuePhoto::class, 'issue_id', 'issue_id'); }
    public function handler() { return $this->belongsTo(User::class, 'handled_by', 'user_id'); }

    public function isPending(): bool
    {
        return $this->status === 'Pending';
    }

    /** What the customer asked for, in words for the order and staff pages. */
    public function resolutionLabel(): string
    {
        return match ($this->resolution) {
            'Return' => 'Return the item and get a refund',
            'Refund' => 'Refund without returning the item',
            'Replacement' => 'Free replacement',
            default => $this->resolution,
        };
    }
}
