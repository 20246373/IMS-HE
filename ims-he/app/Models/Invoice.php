<?php

namespace App\Models;

use App\Support\Vat;
use Illuminate\Database\Eloquent\Model;

class Invoice extends Model
{
    protected $table = 'invoices';

    protected $primaryKey = 'invoice_id';

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['invoice_date' => 'date', 'pickup_at' => 'datetime', 'delivery_fee' => 'decimal:2'];

    public function customer()
    {
        return $this->belongsTo(Customer::class, 'customer_id', 'customer_id');
    }

    public function deliveryAddress()
    {
        return $this->belongsTo(CustomerAddress::class, 'delivery_address_id', 'address_id');
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class, 'employee_id', 'employee_id');
    }

    public function items()
    {
        return $this->hasMany(InvoiceItem::class, 'invoice_id', 'invoice_id');
    }

    public function payment()
    {
        return $this->hasOne(Payment::class, 'invoice_id', 'invoice_id');
    }

    public function reviews()
    {
        return $this->hasMany(ProductReview::class, 'invoice_id', 'invoice_id');
    }

    public function issues()
    {
        return $this->hasMany(OrderIssue::class, 'invoice_id', 'invoice_id');
    }

    /** Reviews and problem reports open only once staff have marked the online order Completed (the customer has it). */
    public function isReceived(): bool
    {
        return $this->channel === 'Online' && $this->status === 'Completed';
    }

    /** True when an online order is delivered; Pickup orders and in-store sales are not. */
    public function isDelivery(): bool
    {
        return $this->fulfillment === 'Delivery';
    }

    /** How the customer gets the order, in words for receipts and order pages. */
    public function fulfillmentLabel(): string
    {
        return match ($this->fulfillment) {
            'Delivery' => 'Delivery',
            'Pickup' => 'Pick up at store',
            default => 'In-store purchase',
        };
    }

    /** The goods only: the total without the delivery fee. */
    public function itemsSubtotal(): float
    {
        return round((float) $this->total_amount - (float) $this->delivery_fee, 2);
    }

    /** VAT already included in the total (prices are VAT-inclusive). */
    public function vatAmount(): float
    {
        return Vat::includedIn((float) $this->total_amount);
    }

    /** The total without its VAT, as shown on the receipt. */
    public function vatableSales(): float
    {
        return round((float) $this->total_amount - $this->vatAmount(), 2);
    }
}
