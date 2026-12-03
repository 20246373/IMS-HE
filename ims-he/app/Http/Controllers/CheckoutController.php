<?php

namespace App\Http\Controllers;

use App\Models\CartItem;
use App\Models\Customer;
use App\Services\CartService;
use App\Services\CheckoutService;
use App\Support\DeliveryArea;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

// UC20 Checkout. Only logged-in customers reach it (auth:customer, UC20 includes UC01).
// Registration is email + password only (defense comments 1-2), so name and contact number are asked for here,
// and only the ones still missing from the customer's profile. The customer chooses Pickup (default) or Delivery;
// the address is only needed for Delivery.
class CheckoutController extends Controller
{
    private const RULES = [
        'first_name' => ['required', 'string', 'max:50', 'regex:/^[\pL ]+$/u'],
        'last_name' => ['required', 'string', 'max:50', 'regex:/^[\pL ]+$/u'],
        'contact_number' => ['required', 'string', 'regex:/^[0-9]+$/', 'min:7', 'max:14'],
    ];

    private const MESSAGES = [
        'first_name.regex' => 'First name may only contain letters and spaces.',
        'last_name.regex' => 'Last name may only contain letters and spaces.',
        'contact_number.regex' => 'Contact number may only contain digits.',
        'payment_method.in' => 'Please choose a valid payment method.',
        'fulfillment.in' => 'Please choose pickup or delivery.',
        'street.required' => 'Enter your house no. / street / purok, or choose Pick up at store.',
        'barangay.required' => 'Select your barangay, or choose Pick up at store.',
        'pickup_date.required' => 'Choose the day you will pick up your order.',
        'pickup_date.after_or_equal' => 'The pickup day cannot be in the past.',
        'pickup_date.before_or_equal' => 'Pickup can be booked up to :days days ahead.',
        'pickup_time.required' => 'Choose a pickup time.',
        'pickup_time.in' => 'Please choose one of the pickup times.',
    ];

    public function __construct(private CartService $carts, private CheckoutService $checkout) {}

    public function show(Request $request)
    {
        $customer = $request->user('customer');
        $cart = $this->carts->cartFor($customer);

        // Same stock clamp and price-change check as the cart page, so the summary is accurate.
        $warnings = $this->carts->reconcile($cart);
        $items = $cart->items()->with('product')->get()->sortBy('product.product_name');

        if ($items->isEmpty()) {
            return redirect()->route('customer.cart.index')->with('status', 'Your cart is empty. Add something before checking out.');
        }

        return view('checkout.show', [
            'customer' => $customer,
            'missing' => $this->missingDetails($customer),
            'addresses' => $customer->addresses()->orderByDesc('is_default')->orderBy('address_id')->get(),
            'defaultAddressId' => $customer->defaultAddress()->value('address_id'),
            'fulfillmentOptions' => CheckoutService::FULFILLMENT,
            'items' => $items,
            'warnings' => $warnings,
            'total' => $items->sum(fn (CartItem $i) => $i->quantity * $i->product->unit_price),
            'deliveryFee' => $this->checkout->deliveryFee($items),     // charged only when Delivery is picked
            'methods' => CheckoutService::PAYMENT_METHODS,
            'pickupDates' => $this->pickupDates(),
            'pickupSlots' => $this->pickupSlots(),
        ]);
    }

    public function store(Request $request)
    {
        $customer = $request->user('customer');
        $fulfillment = $request->validate(
            ['fulfillment' => ['required', Rule::in(CheckoutService::FULFILLMENT)]],
            self::MESSAGES,
        )['fulfillment'];
        $missing = $this->missingDetails($customer);
        $usingNewAddress = $fulfillment === 'Delivery' && ! $request->filled('address_id');

        // Pickup needs a day and an hourly time slot within the booking window; Delivery does not.
        $pickupRules = $fulfillment === 'Pickup' ? [
            'pickup_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today', 'before_or_equal:'.today()->addDays($this->pickupDaysAhead())->toDateString()],
            'pickup_time' => ['required', Rule::in(config('checkout.pickup.slots'))],
        ] : [];

        // Only details that need attention can be submitted; other saved values are reused.
        $rules = collect(self::RULES)->only($missing)->all()
            + $pickupRules
            + ['payment_method' => ['required', Rule::in(CheckoutService::PAYMENT_METHODS)]];
        if ($fulfillment === 'Delivery') {
            $rules += ['address_id' => ['nullable', 'integer']];
            // No saved address picked: the customer fills in the Region > Province > City > Barangay form (Cordon, Isabela only).
            if ($usingNewAddress) {
                $rules += DeliveryArea::rules($request);
            }
        }
        $data = $request->validate($rules, str_replace(':days', (string) $this->pickupDaysAhead(), self::MESSAGES));

        $pickupAt = $fulfillment === 'Pickup' ? $this->pickupMoment($data['pickup_date'], $data['pickup_time']) : null;

        $details = collect(array_keys(self::RULES))
            ->mapWithKeys(fn ($field) => [$field => $data[$field] ?? $customer->{$field}])
            ->all();

        $newAddress = $usingNewAddress ? DeliveryArea::fields($data) : null;

        $invoice = $this->checkout->placeOrder(
            $customer,
            $details,
            $data['payment_method'],
            $fulfillment,
            isset($data['address_id']) ? (int) $data['address_id'] : null,
            $newAddress['address'] ?? null,
            $pickupAt,
            $newAddress ? \Illuminate\Support\Arr::except($newAddress, 'address') : [],
        );

        // Stock deduction can flash a staff-only low-stock/reorder warning (ProcurementService); customers must not see it.
        $request->session()->forget('warning');

        // The confirmation page opens its "order placed" pop-up once, because of this flash.
        return redirect()->route('customer.orders.confirmation', $invoice)->with('order_placed', true);
    }

    private function pickupDaysAhead(): int
    {
        return (int) config('checkout.pickup.days_ahead');
    }

    /**
     * The chosen day and time as one moment. It must be at least the store's notice period from now (for example
     * 2 hours), which only matters for today's slots.
     */
    private function pickupMoment(string $date, string $time): Carbon
    {
        $moment = Carbon::createFromFormat('Y-m-d H:i', "{$date} {$time}");
        $hours = (int) config('checkout.pickup.lead_hours');

        if ($moment->lt(now()->addHours($hours))) {
            throw ValidationException::withMessages(['pickup_time' => "Pickup needs at least {$hours} hours' notice. Choose a later time or day."]);
        }

        return $moment;
    }

    /** @return array<string, string> pickup days for the drop-down: "2026-12-04" => "Fri, Dec 4 (Tomorrow)" */
    private function pickupDates(): array
    {
        $dates = [];
        foreach (range(0, $this->pickupDaysAhead()) as $offset) {
            $day = today()->addDays($offset);
            $dates[$day->toDateString()] = $day->format('D, M j').match ($offset) {
                0 => ' (Today)',
                1 => ' (Tomorrow)',
                default => '',
            };
        }

        return $dates;
    }

    /** @return array<string, string> pickup times for the drop-down: "13:00" => "1:00 PM" */
    private function pickupSlots(): array
    {
        return collect(config('checkout.pickup.slots'))
            ->mapWithKeys(fn (string $slot) => [$slot => Carbon::createFromFormat('H:i', $slot)->format('g:i A')])
            ->all();
    }

    /** @return list<string> profile fields that are empty or require correction */
    private function missingDetails(Customer $customer): array
    {
        return array_values(array_filter(
            array_keys(self::RULES),
            fn ($field) => $field === 'contact_number'
                ? ! preg_match('/^[0-9]{7,14}$/D', (string) $customer->contact_number)
                : trim((string) $customer->{$field}) === '',
        ));
    }
}