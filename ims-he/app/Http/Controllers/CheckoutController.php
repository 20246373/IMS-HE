<?php

namespace App\Http\Controllers;

use App\Models\CartItem;
use App\Models\Customer;
use App\Services\CartService;
use App\Services\CheckoutService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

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
        'new_address.required_without' => 'Select a saved delivery address or enter a new one.',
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
            'methods' => CheckoutService::PAYMENT_METHODS,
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
        $request->merge(['new_address' => $request->input('new_address', $request->input('address', $customer->address))]);

        // Only details that need attention can be submitted; other saved values are reused.
        $rules = collect(self::RULES)->only($missing)->all()
            + ['payment_method' => ['required', Rule::in(CheckoutService::PAYMENT_METHODS)]];
        if ($fulfillment === 'Delivery') {
            $rules += [
                'address_id' => ['nullable', 'integer'],
                'new_address' => ['nullable', 'required_without:address_id', 'string', 'max:100'],
            ];
        }
        $data = $request->validate($rules, self::MESSAGES);

        $details = collect(array_keys(self::RULES))
            ->mapWithKeys(fn ($field) => [$field => $data[$field] ?? $customer->{$field}])
            ->all();

        $invoice = $this->checkout->placeOrder(
            $customer,
            $details,
            $data['payment_method'],
            $fulfillment,
            isset($data['address_id']) ? (int) $data['address_id'] : null,
            $data['new_address'] ?? null,
        );

        // Stock deduction can flash a staff-only low-stock/reorder warning (ProcurementService); customers must not see it.
        $request->session()->forget('warning');

        return redirect()->route('customer.orders.confirmation', $invoice);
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
