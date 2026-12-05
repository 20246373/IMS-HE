<?php

namespace App\Models;

use App\Support\Vat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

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

    /** Order tracking steps, like e-commerce apps. The last step is the one that completes the order. */
    public const TRACKING_DELIVERY = ['Placed', 'Confirmed', 'Packed', 'Out for delivery', 'Delivered'];

    public const TRACKING_PICKUP = ['Placed', 'Confirmed', 'Packed', 'Ready for pickup', 'Picked up'];

    /** Customers can report a damaged, wrong or not-as-described item up to this many days after receiving it. */
    public const REPORT_DAYS = 7;

    public function statusUpdates()
    {
        return $this->hasMany(OrderStatusUpdate::class, 'invoice_id', 'invoice_id')->orderBy('created_at')->orderBy('update_id');
    }

    /** @return list<string> the tracking steps for this order: delivery or pickup */
    public function trackingSteps(): array
    {
        return $this->fulfillment === 'Pickup' ? self::TRACKING_PICKUP : self::TRACKING_DELIVERY;
    }

    /** The current step, e.g. "Packed" (orders from before tracking fall back to their status). */
    public function trackingStatus(): string
    {
        if ($this->tracking_status) {
            return $this->tracking_status;
        }

        return match ($this->status) {
            'Completed' => last($this->trackingSteps()),
            'Cancelled' => 'Cancelled',
            default => 'Placed',
        };
    }

    /** The step staff move the order to next, or null when it is finished or cancelled. */
    public function nextTrackingStep(): ?string
    {
        if ($this->status !== 'Pending') {
            return null;
        }

        $steps = $this->trackingSteps();
        $index = array_search($this->trackingStatus(), $steps, true);

        return $index === false ? null : ($steps[$index + 1] ?? null);
    }

    /** True when the next step is the last one (Delivered / Picked up), which completes the order and records the sale. */
    public function nextStepCompletes(): bool
    {
        $next = $this->nextTrackingStep();

        return $next !== null && $next === last($this->trackingSteps());
    }

    /** An order can be cancelled until it leaves the store (before Out for delivery / Ready for pickup). */
    public function canBeCancelled(): bool
    {
        return $this->status === 'Pending'
            && array_search($this->trackingStatus(), $this->trackingSteps(), true) < 3;
    }

    /** Reviews and problem reports open only once the customer has the order (Delivered / Picked up). */
    public function isReceived(): bool
    {
        return $this->channel === 'Online' && $this->status === 'Completed';
    }

    /** When the customer got the order (the Delivered / Picked up step), or null if not yet. */
    public function receivedAt(): ?Carbon
    {
        if (! $this->isReceived()) {
            return null;
        }

        $final = last($this->trackingSteps());

        return $this->statusUpdates->firstWhere('status', $final)?->created_at;
    }

    /** A problem (damage, wrong item, not as described) can be reported within REPORT_DAYS of receiving the order. */
    public function canReportProblem(): bool
    {
        if (! $this->isReceived()) {
            return false;
        }

        $receivedAt = $this->receivedAt();

        return $receivedAt === null || $receivedAt->copy()->addDays(self::REPORT_DAYS)->endOfDay()->isFuture();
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
