<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\CartItem;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// Checkout part of the Cart & Checkout Module (SDD 4.1, UC20).
// Everything happens in ONE database transaction: if any step fails (for example the stock changed while the
// customer was paying), nothing is saved and the cart stays as it was.
class CheckoutService
{
    public const PAYMENT_METHODS = ['Cash', 'GCash', 'Credit/Debit Card', 'Online Banking'];     // SDD 7.2.14. No online payment gateway yet (SDD 1.2).

    /** Methods paid outside the system: staff record the transaction reference when they complete the order. */
    public const REFERENCE_METHODS = ['GCash', 'Credit/Debit Card', 'Online Banking'];

    /** How an online order reaches the customer. Pickup is the default; Delivery also needs an address. */
    public const FULFILLMENT = ['Pickup', 'Delivery'];

    public function __construct(private CartService $carts, private InventoryService $inventory) {}

    /**
     * @param  array{first_name:string,last_name:string,contact_number:string}  $details
     * @param  'Pickup'|'Delivery'  $fulfillment
     * @param  CarbonInterface|null  $pickupAt  the date and time the customer will collect the order (Pickup only)
     */
    public function placeOrder(
        Customer $customer,
        array $details,
        string $paymentMethod,
        string $fulfillment = 'Pickup',
        ?int $deliveryAddressId = null,
        ?string $newDeliveryAddress = null,
        ?CarbonInterface $pickupAt = null,
        array $newAddressParts = [],             // street, barangay, city, province, region of a new delivery address
    ): Invoice {
        $newDeliveryAddress ??= isset($details['address']) ? (string) $details['address'] : null;
        unset($details['address']);

        return DB::transaction(function () use ($customer, $details, $paymentMethod, $fulfillment, $deliveryAddressId, $newDeliveryAddress, $pickupAt, $newAddressParts) {
            $cart = $this->carts->cartFor($customer);
            $items = $cart->items()->with('product')->get();

            if ($items->isEmpty()) {
                throw ValidationException::withMessages(['cart' => 'Your cart is empty.']);
            }

            // UC20 4a: report every line that cannot be bought, so the customer can fix the cart in one go.
            $problems = [];
            foreach ($items as $item) {
                $product = $item->product;

                if ($product->minimum_age !== null && ($customer->age === null || $customer->age < (int) $product->minimum_age)) {
                    $problems[] = $customer->age === null
                        ? "Add your date of birth to your profile to buy {$product->product_name}."
                        : "You must be at least {$product->minimum_age} to buy {$product->product_name}.";
                }

                if ($item->quantity > $product->stock_quantity) {
                    $problems[] = $product->isInStock()
                        ? "Only {$product->stock_quantity} of {$product->product_name} in stock."
                        : "{$product->product_name} is out of stock.";
                }
            }
            if ($problems) {
                throw ValidationException::withMessages(['cart' => $problems]);
            }

            $deliveryAddress = null;
            if ($fulfillment === 'Delivery') {
                $lockedCustomer = Customer::whereKey($customer->customer_id)->lockForUpdate()->firstOrFail();
                if ($deliveryAddressId !== null) {
                    $deliveryAddress = $lockedCustomer->addresses()->whereKey($deliveryAddressId)->lockForUpdate()->first();
                    if (! $deliveryAddress) {
                        throw ValidationException::withMessages(['address_id' => 'Select one of your saved addresses.']);
                    }
                } else {
                    $addressText = trim((string) ($newDeliveryAddress ?: $lockedCustomer->address));
                    if ($addressText === '') {
                        throw ValidationException::withMessages(['new_address' => 'Select a saved delivery address or enter a new one.']);
                    }
                    $hasDefault = $lockedCustomer->addresses()->where('is_default', true)->exists();
                    $deliveryAddress = $lockedCustomer->addresses()->create([
                        'address' => $addressText,
                        'is_default' => ! $hasDefault,
                    ] + $newAddressParts);
                    if (! $hasDefault) {
                        $lockedCustomer->update(['address' => $addressText]);
                    }
                }
            }

            $customer->update($details);              // the details entered at checkout become the profile

            $invoice = Invoice::create([
                'invoice_date' => today(),
                'customer_id' => $customer->customer_id,
                'employee_id' => null,                // online order: no employee involved
                'channel' => 'Online',
                'fulfillment' => $fulfillment,
                'delivery_address_id' => $deliveryAddress?->address_id,
                'delivery_address' => $deliveryAddress?->address,
                'pickup_at' => $fulfillment === 'Pickup' ? $pickupAt : null,
                'status' => 'Pending',                // staff confirm and fulfil the order later
                'tracking_status' => 'Placed',        // first step of the order tracking timeline
                'total_amount' => 0,
            ]);
            $invoice->statusUpdates()->create(['status' => 'Placed']);

            $total = 0.0;
            foreach ($items as $item) {
                $price = (float) $item->product->unit_price;      // price at the time of the order (SDD 7.2.13)
                $subtotal = round($price * $item->quantity, 2);

                $invoice->items()->create([
                    'product_id' => $item->product_id,
                    'quantity' => $item->quantity,
                    'price' => $price,
                    'subtotal' => $subtotal,
                ]);

                // Locks the product row, re-checks the stock and writes the OUT movement (SDD 4.2).
                $this->inventory->deduct($item->product_id, $item->quantity, 'Invoice', $invoice->invoice_id);

                $total += $subtotal;
            }

            // The delivery fee is worked out here from the cart, never taken from the browser. total_amount is what the
            // customer pays: the goods plus the delivery fee.
            $deliveryFee = $fulfillment === 'Delivery' ? $this->deliveryFee($items) : 0.0;
            $total = round($total + $deliveryFee, 2);
            $invoice->update(['total_amount' => $total, 'delivery_fee' => $deliveryFee]);

            Payment::create([
                'invoice_id' => $invoice->invoice_id,
                'payment_date' => today(),
                'amount_paid' => $total,
                'change_amount' => 0,
                'payment_method' => $paymentMethod,
            ]);

            $cart->items()->delete();
            $cart->touch();

            AuditLog::recordByCustomer('Placed', 'invoices', $invoice->invoice_id, $customer->customer_id);   // "Placed online order #12"

            return $invoice->load('items.product', 'payment', 'customer');
        });
    }

    /**
     * Delivery fee for a cart: the higher of the fee for the number of items and the fee for the package weight,
     * like a courier's rate table. Products without a weight count as weightless, so the item-count fee applies.
     *
     * @param  Collection<int, CartItem>  $items  cart lines with their product loaded
     */
    public function deliveryFee(Collection $items): float
    {
        $count = (float) $items->sum('quantity');
        $kg = (float) $items->sum(fn ($item) => $item->quantity * (float) $item->product->weight_kg);

        return max(
            $this->tierFee(config('checkout.delivery_fee_by_items'), $count),
            $this->tierFee(config('checkout.delivery_fee_by_weight'), $kg),
        );
    }

    /** @param  list<array{max:int|float|null,fee:int|float}>  $tiers */
    private function tierFee(array $tiers, float $value): float
    {
        foreach ($tiers as $tier) {
            if ($tier['max'] === null || $value <= $tier['max']) {
                return (float) $tier['fee'];
            }
        }

        return (float) end($tiers)['fee'];
    }
}
