<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\User;
use App\Services\CartService;
use App\Services\InventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

// UC20 Checkout: order summary, validation, one-transaction order creation, receipt and order history.
class CheckoutTest extends TestCase
{
    use RefreshDatabase;

    private Category $cat;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cat = Category::create(['category_name' => 'Hand Tools']);

        // These tests place many orders quickly; the checkout/login rate limits are not what is being tested here.
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    private function customer(string $email = 'juan@example.com'): Customer
    {
        return Customer::create(['email' => $email, 'password' => 'secret123', 'email_verified_at' => now()]);
    }

    private function product(string $name = 'Claw Hammer', int $stock = 10, float $price = 350, bool $active = true): Product
    {
        return Product::create([
            'category_id' => $this->cat->category_id, 'product_name' => $name, 'unit_price' => $price,
            'stock_quantity' => $stock, 'reorder_level' => 0, 'is_active' => $active,
        ]);
    }

    private function inCart(Customer $customer, Product $product, int $qty): void
    {
        app(CartService::class)->add($customer, $product, $qty);
    }

    // The delivery address form: Region > Province > City > Barangay dropdowns plus the street. We only deliver in Cordon, Isabela.
    private function areaFields(array $overrides = []): array
    {
        return array_merge([
            'street' => 'Purok 3', 'region' => 'Region II (Cagayan Valley)',
            'province' => 'Isabela', 'city' => 'Cordon', 'barangay' => 'Wigan',
        ], $overrides);
    }

    // What the area fields above are saved as: the one-line address shown on orders and receipts.
    private const WIGAN = 'Purok 3, Brgy. Wigan, Cordon, Isabela';

    private function savedAddress(Customer $customer, bool $default = true): CustomerAddress
    {
        return $customer->addresses()->create(['address' => self::WIGAN, 'is_default' => $default] + $this->areaFields());
    }

    private function details(array $overrides = []): array
    {
        return array_merge([
            'first_name' => 'Juan', 'last_name' => 'Cruz', 'contact_number' => '09171234567',
            'payment_method' => 'Cash', 'fulfillment' => 'Delivery',
            'pickup_date' => today()->addDay()->toDateString(), 'pickup_time' => '10:00',      // only used for Pickup
        ], $this->areaFields(), $overrides);
    }

    public function test_guests_must_log_in_first(): void
    {
        $this->get(route('customer.checkout.show'))->assertRedirect(route('customer.login'));
        $this->post(route('customer.checkout.store'), $this->details())->assertRedirect(route('customer.login'));
    }

    public function test_an_empty_cart_cannot_check_out(): void
    {
        $customer = $this->customer();

        $this->actingAs($customer, 'customer')->get(route('customer.checkout.show'))->assertRedirect(route('customer.cart.index'));

        $this->actingAs($customer, 'customer')->post(route('customer.checkout.store'), $this->details())->assertSessionHasErrors('cart');
        $this->assertDatabaseCount('invoices', 0);
    }

    public function test_checkout_page_shows_the_order_summary_and_payment_methods(): void
    {
        $customer = $this->customer();
        $this->inCart($customer, $this->product('Claw Hammer', 10, 350), 2);

        $this->actingAs($customer, 'customer')->get(route('customer.checkout.show'))
            ->assertOk()->assertSee('Claw Hammer')->assertSee('700.00')->assertSee('Cash')->assertSee('GCash');
    }

    public function test_resubmitting_checkout_does_not_create_a_second_order_or_deduct_stock_again(): void
    {
        $customer = $this->customer();
        $product = $this->product(stock: 2);
        $this->inCart($customer, $product, 2);
        $this->actingAs($customer, 'customer');

        $checkout = route('customer.checkout.store');
        $this->post($checkout, $this->details())
            ->assertRedirect(route('customer.orders.confirmation', Invoice::firstOrFail()));
        $this->post($checkout, $this->details())->assertSessionHasErrors('cart');

        $this->assertDatabaseCount('invoices', 1);
        $this->assertDatabaseCount('invoice_items', 1);
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('inventory_transactions', 1);
        $this->assertSame(0, (int) $product->fresh()->stock_quantity);
        $this->assertSame(0, $customer->cart->items()->count());
    }

    public function test_cart_page_has_a_checkout_button(): void
    {
        $customer = $this->customer();
        $this->inCart($customer, $this->product(), 1);

        $this->actingAs($customer, 'customer')->get(route('customer.cart.index'))->assertSee(route('customer.checkout.show'));
    }

    public function test_placing_an_order_creates_the_records_deducts_stock_and_clears_the_cart(): void
    {
        $customer = $this->customer();
        $hammer = $this->product('Claw Hammer', 10, 350);
        $drill = $this->product('Drill', 5, 120);
        $this->inCart($customer, $hammer, 2);
        $this->inCart($customer, $drill, 1);

        $this->actingAs($customer, 'customer')->post(route('customer.checkout.store'), $this->details(['payment_method' => 'GCash']));

        $invoice = Invoice::firstOrFail();
        $this->assertEquals(870.00, (float) $invoice->total_amount);      // 820.00 of goods + 50.00 delivery fee (3 items)
        $this->assertEquals(50.00, (float) $invoice->delivery_fee);
        $this->assertSame('Online', $invoice->channel);
        $this->assertSame('Pending', $invoice->status);
        $this->assertSame($customer->customer_id, (int) $invoice->customer_id);
        $this->assertNull($invoice->employee_id);

        $this->assertDatabaseCount('invoice_items', 2);
        $line = $invoice->items()->where('product_id', $hammer->product_id)->firstOrFail();
        $this->assertSame(2, (int) $line->quantity);
        $this->assertEquals(350.00, (float) $line->price);
        $this->assertEquals(700.00, (float) $line->subtotal);

        $payment = $invoice->payment;
        $this->assertSame('GCash', $payment->payment_method);
        $this->assertEquals(870.00, (float) $payment->amount_paid);

        $this->assertSame(8, (int) $hammer->fresh()->stock_quantity);
        $this->assertSame(4, (int) $drill->fresh()->stock_quantity);
        $this->assertDatabaseHas('inventory_transactions', [
            'product_id' => $hammer->product_id, 'transaction_type' => 'OUT', 'quantity' => 2,
            'reference_type' => 'Invoice', 'reference_id' => $invoice->invoice_id,
        ]);

        $this->assertSame(0, $customer->cart->items()->count());

        $customer->refresh();
        $this->assertSame('Juan', $customer->first_name);
        $this->assertSame(self::WIGAN, $customer->address);
        $this->assertDatabaseHas('customer_addresses', [
            'customer_id' => $customer->customer_id, 'street' => 'Purok 3', 'barangay' => 'Wigan', 'city' => 'Cordon',
            'province' => 'Isabela', 'region' => 'Region II (Cagayan Valley)', 'address' => self::WIGAN,
        ]);
    }

    public function test_the_customer_lands_on_the_order_confirmation(): void
    {
        $customer = $this->customer();
        $this->inCart($customer, $this->product('Claw Hammer', 10, 1234.5), 1);

        $this->actingAs($customer, 'customer')->post(route('customer.checkout.store'), $this->details())
            ->assertRedirect(route('customer.orders.confirmation', $invoice = Invoice::firstOrFail()));

        $this->actingAs($customer, 'customer')->get(route('customer.orders.confirmation', $invoice))
            ->assertOk()->assertSee('Order Successfully Placed!')->assertSee('#'.$invoice->invoice_id)
            ->assertSee('₱1,234.50')->assertSee('Placed')->assertSee(route('customer.orders.show', $invoice));
    }

    public function test_missing_details_or_a_bad_payment_method_save_nothing(): void
    {
        $customer = $this->customer();
        $product = $this->product();
        $this->inCart($customer, $product, 2);

        $this->actingAs($customer, 'customer')->post(route('customer.checkout.store'), $this->details(['street' => '', 'barangay' => '', 'contact_number' => 'abc', 'payment_method' => 'Bitcoin']))
            ->assertSessionHasErrors(['street', 'barangay', 'contact_number', 'payment_method']);

        $this->assertDatabaseCount('invoices', 0);
        $this->assertSame(10, (int) $product->fresh()->stock_quantity);
        $this->assertSame(1, $customer->cart->items()->count());
    }

    public function test_stock_that_ran_out_blocks_the_order_and_keeps_the_cart(): void
    {
        $customer = $this->customer();
        $product = $this->product('Claw Hammer', 10, 350);
        $this->inCart($customer, $product, 3);
        $product->update(['stock_quantity' => 1]);                 // someone else bought it meanwhile

        // Opening checkout clamps the line to what is left and says so.
        $this->actingAs($customer, 'customer')->get(route('customer.checkout.show'))
            ->assertSee('Only 1 of Claw Hammer left, so your quantity was changed to 1.');
        $this->assertSame(1, (int) $customer->cart->items()->first()->quantity);

        // Stock runs out after the page loaded: the order is refused and nothing is saved.
        $product->update(['stock_quantity' => 0]);
        $this->actingAs($customer, 'customer')->post(route('customer.checkout.store'), $this->details())->assertSessionHasErrors('cart');

        $this->assertDatabaseCount('invoices', 0);
        $this->assertSame(0, (int) $product->fresh()->stock_quantity);
        $this->assertSame(1, $customer->cart->items()->count());
    }

    public function test_age_restricted_items_require_a_sufficient_age_derived_from_date_of_birth(): void
    {
        $customer = $this->customer();
        $product = $this->product();
        $product->update(['minimum_age' => 18]);
        $this->inCart($customer, $product, 1);
        $this->actingAs($customer, 'customer');

        $this->post(route('customer.checkout.store'), $this->details())
            ->assertSessionHasErrors('cart');
        $this->assertStringContainsString('date of birth', strtolower(session('errors')->first('cart')));
        $this->assertDatabaseCount('invoices', 0);

        $customer->update(['date_of_birth' => today()->subYears(17)]);
        $this->post(route('customer.checkout.store'), $this->details())
            ->assertSessionHasErrors('cart');
        $this->assertStringContainsString('at least 18', session('errors')->first('cart'));
        $this->assertDatabaseCount('invoices', 0);

        $customer->update(['date_of_birth' => today()->subYears(18)]);
        $this->assertSame(18, $customer->fresh()->age);
        $response = $this->post(route('customer.checkout.store'), $this->details());
        $this->assertSame(302, $response->getStatusCode());
        $this->assertDatabaseCount('invoices', 1);
    }

    public function test_a_product_marked_inactive_can_still_be_ordered(): void
    {
        $customer = $this->customer();
        $product = $this->product();
        $this->inCart($customer, $product, 1);
        $product->update(['is_active' => false]);

        $this->actingAs($customer, 'customer')->post(route('customer.checkout.store'), $this->details())
            ->assertRedirect(route('customer.orders.confirmation', Invoice::firstOrFail()));
        $this->assertDatabaseCount('invoices', 1);
    }

    public function test_a_failure_while_deducting_stock_rolls_everything_back(): void
    {
        $customer = $this->customer();
        $a = $this->product('Claw Hammer', 10, 350);
        $b = $this->product('Drill', 5, 120);
        $this->inCart($customer, $a, 2);
        $this->inCart($customer, $b, 1);

        // The second stock deduction fails, after the first one already went through.
        $this->app->bind(InventoryService::class, fn () => new class extends InventoryService
        {
            private int $calls = 0;

            public function deduct(int $productId, int $qty, string $referenceType, int $referenceId): Product
            {
                if (++$this->calls === 2) {
                    throw ValidationException::withMessages(['items' => 'Inventory update failed.']);
                }

                return parent::deduct($productId, $qty, $referenceType, $referenceId);
            }
        });

        $this->actingAs($customer, 'customer')->post(route('customer.checkout.store'), $this->details())->assertSessionHasErrors('items');

        $this->assertDatabaseCount('invoices', 0);
        $this->assertDatabaseCount('invoice_items', 0);
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('inventory_transactions', 0);
        $this->assertSame(10, (int) $a->fresh()->stock_quantity);
        $this->assertSame(5, (int) $b->fresh()->stock_quantity);
        $this->assertSame(2, $customer->cart->items()->count());
    }

    public function test_the_receipt_keeps_the_price_from_the_time_of_the_order(): void
    {
        $customer = $this->customer();
        $product = $this->product('Claw Hammer', 10, 350);
        $this->inCart($customer, $product, 1);
        $this->actingAs($customer, 'customer')->post(route('customer.checkout.store'), $this->details());

        $product->update(['unit_price' => 999]);

        $this->actingAs($customer, 'customer')->get(route('customer.orders.show', Invoice::firstOrFail()))
            ->assertOk()->assertSee('Claw Hammer')->assertSee('350.00')->assertDontSee('999.00');
    }

    public function test_only_the_owner_can_open_a_receipt(): void
    {
        $owner = $this->customer('owner@example.com');
        $other = $this->customer('other@example.com');
        $this->inCart($owner, $this->product(), 1);
        $this->actingAs($owner, 'customer')->post(route('customer.checkout.store'), $this->details());
        $invoice = Invoice::firstOrFail();

        $this->actingAs($owner, 'customer')->get(route('customer.orders.show', $invoice))->assertOk();
        $this->actingAs($other, 'customer')->get(route('customer.orders.show', $invoice))->assertNotFound();
    }

    public function test_guests_cannot_open_receipts_or_order_history(): void
    {
        $invoice = Invoice::create(['invoice_date' => today(), 'customer_id' => $this->customer()->customer_id, 'channel' => 'Online', 'status' => 'Pending', 'total_amount' => 10]);

        $this->get(route('customer.orders.show', $invoice))->assertRedirect(route('customer.login'));
        $this->get(route('customer.orders.index'))->assertRedirect(route('customer.login'));
    }

    public function test_order_history_lists_only_my_orders(): void
    {
        $me = $this->customer('me@example.com');
        $other = $this->customer('other@example.com');
        Invoice::create(['invoice_date' => today(), 'customer_id' => $me->customer_id, 'channel' => 'Online', 'status' => 'Pending', 'total_amount' => 111]);
        Invoice::create(['invoice_date' => today(), 'customer_id' => $other->customer_id, 'channel' => 'Online', 'status' => 'Pending', 'total_amount' => 222]);

        $this->actingAs($me, 'customer')->get(route('customer.orders.index'))
            ->assertOk()->assertSee('111.00')->assertDontSee('222.00');
    }

    // J2: the details removed from registration are asked for at checkout, and only when missing.
    public function test_new_customer_is_asked_for_all_details_marked_required(): void
    {
        $customer = $this->customer();                       // registered with email + password only
        $this->inCart($customer, $this->product(), 1);

        $this->actingAs($customer, 'customer')->get(route('customer.checkout.show'))->assertOk()
            ->assertDontSee('All fields are required')
            ->assertSee('name="first_name"', false)->assertSee('name="last_name"', false)
            ->assertSee('name="contact_number"', false)->assertSee('name="address_id"', false)
            ->assertSee('name="street"', false)->assertSee('name="barangay"', false)
            ->assertSee('Wigan');          // the address form carries Cordon's barangay list (and nothing outside Cordon)
    }

    public function test_customer_with_a_complete_profile_is_not_asked_again(): void
    {
        $customer = $this->customer();
        $customer->update(['first_name' => 'Maria', 'last_name' => 'Santos', 'contact_number' => '09170000000']);
        $saved = $this->savedAddress($customer);
        $this->inCart($customer, $this->product(), 1);

        $this->actingAs($customer, 'customer')->get(route('customer.checkout.show'))->assertOk()
            ->assertSee('Name:')->assertSee('Maria Santos')->assertSee(self::WIGAN)
            ->assertDontSee('name="first_name"', false)->assertDontSee('name="address"', false);

        // Only the payment method and the chosen saved address are sent; the saved details are used and left unchanged.
        $this->actingAs($customer, 'customer')->post(route('customer.checkout.store'), ['fulfillment' => 'Delivery', 'payment_method' => 'Cash', 'address_id' => $saved->address_id])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseCount('invoices', 1);
        $this->assertSame(self::WIGAN, Invoice::firstOrFail()->delivery_address);
        $this->assertDatabaseCount('customer_addresses', 1);        // the saved address was reused, not copied
    }

    public function test_checkout_requires_correction_of_a_saved_short_contact_number(): void
    {
        $customer = $this->customer();
        $customer->update([
            'first_name' => 'Juan', 'last_name' => 'Cruz',
            'contact_number' => '123',
        ]);
        $saved = $this->savedAddress($customer);
        $this->inCart($customer, $this->product(), 1);
        $this->actingAs($customer, 'customer');

        $this->get(route('customer.checkout.show'))->assertOk()->assertSee('name="contact_number"', false);
        $this->post(route('customer.checkout.store'), ['fulfillment' => 'Delivery', 'payment_method' => 'Cash', 'address_id' => $saved->address_id])
            ->assertSessionHasErrors('contact_number');
        $this->assertDatabaseCount('invoices', 0);

        $this->post(route('customer.checkout.store'), [
            'fulfillment' => 'Delivery', 'payment_method' => 'Cash', 'contact_number' => '0123456', 'address_id' => $saved->address_id,
        ])->assertRedirect(route('customer.orders.confirmation', Invoice::firstOrFail()));
        $this->assertSame('0123456', $customer->fresh()->contact_number);
    }

    public function test_only_the_missing_details_are_required_and_saved(): void
    {
        $customer = $this->customer();
        $customer->update(['first_name' => 'Maria', 'last_name' => 'Santos']);     // contact + delivery address still missing
        $this->inCart($customer, $this->product(), 1);

        $this->actingAs($customer, 'customer')->get(route('customer.checkout.show'))
            ->assertDontSee('name="first_name"', false)->assertSee('name="contact_number"', false)
            ->assertSee('name="address_id"', false)->assertSee('name="street"', false)->assertSee('name="barangay"', false);

        $this->actingAs($customer, 'customer')->post(route('customer.checkout.store'), ['fulfillment' => 'Delivery', 'payment_method' => 'Cash'])
            ->assertSessionHasErrors(['contact_number', 'street', 'barangay'])->assertSessionDoesntHaveErrors('first_name');
        $this->assertDatabaseCount('invoices', 0);

        // A name sent for a field that is already saved is ignored.
        $this->actingAs($customer, 'customer')->post(route('customer.checkout.store'), [
            'fulfillment' => 'Delivery', 'first_name' => 'Hacked', 'contact_number' => '09171112222', 'payment_method' => 'GCash',
        ] + $this->areaFields())->assertSessionHasNoErrors();

        $customer->refresh();
        $this->assertSame('Maria', $customer->first_name);
        $this->assertSame('09171112222', $customer->contact_number);
        $this->assertSame(self::WIGAN, $customer->address);
    }

    public function test_guest_is_returned_to_checkout_after_logging_in(): void
    {
        $customer = $this->customer();
        $this->inCart($customer, $this->product(), 1);

        $this->get(route('customer.checkout.show'))->assertRedirect(route('customer.login'));
        $this->post(route('customer.login.submit'), ['login' => 'juan@example.com', 'password' => 'secret123'])
            ->assertRedirect(route('customer.checkout.show'));
    }

    public function test_customer_never_sees_the_staff_low_stock_warning(): void
    {
        $customer = $this->customer();
        $product = Product::create([
            'category_id' => $this->cat->category_id, 'product_name' => 'Cordless Drill', 'unit_price' => 3200,
            'stock_quantity' => 3, 'reorder_level' => 3,                 // checkout drops it to the reorder level
        ]);
        $this->inCart($customer, $product, 1);

        $this->actingAs($customer, 'customer')->post(route('customer.checkout.store'), $this->details())
            ->assertSessionMissing('warning');
        $this->actingAs($customer, 'customer')->get(route('customer.orders.confirmation', Invoice::firstOrFail()))
            ->assertDontSee('Assign a supplier');
    }

    public function test_checkout_shows_money_format(): void
    {
        $customer = $this->customer();
        $this->inCart($customer, $this->product('Claw Hammer', 10, 1234.5), 2);

        $this->actingAs($customer, 'customer')->get(route('customer.checkout.show'))
            ->assertSee('₱1,234.50')->assertSee('₱2,469.00');
    }

    // J3: confirmation, history and receipt.
    public function test_only_the_owner_can_open_the_confirmation(): void
    {
        $owner = $this->customer('owner@example.com');
        $other = $this->customer('other@example.com');
        $invoice = Invoice::create(['invoice_date' => today(), 'customer_id' => $owner->customer_id, 'channel' => 'Online', 'status' => 'Pending', 'total_amount' => 10]);

        $this->get(route('customer.orders.confirmation', $invoice))->assertRedirect(route('customer.login'));   // guest first: actingAs() stays logged in
        $this->actingAs($other, 'customer')->get(route('customer.orders.confirmation', $invoice))->assertNotFound();
        $this->actingAs($owner, 'customer')->get(route('customer.orders.confirmation', $invoice))->assertOk();
    }

    public function test_order_history_shows_status_and_can_filter_by_it(): void
    {
        $me = $this->customer('me@example.com');
        Invoice::create(['invoice_date' => today(), 'customer_id' => $me->customer_id, 'channel' => 'Online', 'status' => 'Pending', 'total_amount' => 1500]);
        Invoice::create(['invoice_date' => today(), 'customer_id' => $me->customer_id, 'channel' => 'Online', 'status' => 'Completed', 'total_amount' => 2750.5]);

        $this->actingAs($me, 'customer')->get(route('customer.orders.index'))->assertOk()
            ->assertSee('₱1,500.00')->assertSee('₱2,750.50')
            ->assertSee('status-pending', false)->assertSee('status-completed', false);

        $this->actingAs($me, 'customer')->get(route('customer.orders.index', ['status' => 'Completed']))
            ->assertSee('₱2,750.50')->assertDontSee('₱1,500.00');
    }

    public function test_receipt_is_printable_and_uses_money_format(): void
    {
        $customer = $this->customer();
        $this->inCart($customer, $this->product('Claw Hammer', 10, 1234.5), 2);
        $this->actingAs($customer, 'customer')->post(route('customer.checkout.store'), $this->details());

        $this->actingAs($customer, 'customer')->get(route('customer.orders.show', Invoice::firstOrFail()))
            ->assertOk()->assertSee('₱1,234.50')->assertSee('₱2,469.00')
            ->assertSee('window.print()', false)->assertSee('Placed')->assertSee('Order Tracking');
    }

    public function test_pickup_is_the_default_and_needs_no_address(): void
    {
        $customer = $this->customer();
        $this->inCart($customer, $this->product(), 1);
        $this->actingAs($customer, 'customer');

        // The choice is on the page with Pickup already selected; the address field only belongs to Delivery.
        $this->get(route('customer.checkout.show'))->assertOk()
            ->assertSee('How will you get your order?')
            ->assertSee('value="Pickup" checked', false)
            ->assertSee('data-show-for="Delivery"', false);

        $this->post(route('customer.checkout.store'), $this->details(['fulfillment' => 'Pickup', 'street' => '', 'barangay' => '']))
            ->assertSessionHasNoErrors();

        $invoice = Invoice::firstOrFail();
        $this->assertSame('Pickup', $invoice->fulfillment);
        $this->assertNull($customer->fresh()->address);

        $this->get(route('customer.orders.confirmation', $invoice))->assertOk()
            ->assertSee('Pick up at store')->assertSee('prepare your order for pickup')->assertDontSee('Delivery Address');
        $this->get(route('customer.orders.show', $invoice))->assertOk()->assertSee('Pick up at store');
    }

    public function test_delivery_needs_an_address_and_staff_see_where_to_deliver(): void
    {
        $customer = $this->customer();
        $this->inCart($customer, $this->product(), 1);

        $this->actingAs($customer, 'customer')->post(route('customer.checkout.store'), $this->details(['street' => '', 'barangay' => '']))
            ->assertSessionHasErrors([
                'street' => 'Enter your house no. / street / purok, or choose Pick up at store.',
                'barangay' => 'Select your barangay, or choose Pick up at store.',
            ]);
        $this->actingAs($customer, 'customer')->post(route('customer.checkout.store'), $this->details(['fulfillment' => 'Shipping']))
            ->assertSessionHasErrors('fulfillment');
        $this->assertDatabaseCount('invoices', 0);

        // We only deliver within Cordon, Isabela: another town, a barangay that is not in Cordon or another province is refused.
        $this->actingAs($customer, 'customer')->post(route('customer.checkout.store'), $this->details(['city' => 'Ilagan', 'barangay' => 'Alibagu']))
            ->assertSessionHasErrors(['barangay' => config('delivery.message')]);
        $this->actingAs($customer, 'customer')->post(route('customer.checkout.store'), $this->details(['barangay' => 'Not A Barangay']))
            ->assertSessionHasErrors(['barangay' => config('delivery.message')]);
        $this->actingAs($customer, 'customer')->post(route('customer.checkout.store'), $this->details(['province' => 'Benguet']))
            ->assertSessionHasErrors(['barangay' => config('delivery.message')]);
        $this->assertDatabaseCount('invoices', 0);

        $this->actingAs($customer, 'customer')->post(route('customer.checkout.store'), $this->details(['street' => 'Session Road']))
            ->assertSessionHasNoErrors();
        $invoice = Invoice::firstOrFail();
        $this->assertSame('Delivery', $invoice->fulfillment);

        $staff = User::create(['email' => 'supervisor-x@example.com', 'password' => 'secret123', 'role' => User::STORE_SUPERVISOR, 'status' => User::STATUS_ACTIVE]);
        $this->actingAs($staff, 'web')->get(route('online-orders.show', $invoice))->assertOk()
            ->assertSee('Delivery')->assertSee('Deliver to: Session Road, Brgy. Wigan, Cordon, Isabela');
    }

    // Defense revisions: delivery fee, pickup schedule, payment methods, VAT, confirmation and the empty-cart badge.

    public function test_delivery_fee_follows_the_number_of_items(): void
    {
        $customer = $this->customer();
        $this->inCart($customer, $this->product('Nails', 100, 10), 6);          // 6 items: second tier

        $this->actingAs($customer, 'customer')->post(route('customer.checkout.store'), $this->details())->assertSessionHasNoErrors();

        $invoice = Invoice::firstOrFail();
        $this->assertEquals(100.00, (float) $invoice->delivery_fee);
        $this->assertEquals(160.00, (float) $invoice->total_amount);            // 60.00 of goods + 100.00 fee
        $this->assertEquals(160.00, (float) $invoice->payment->amount_paid);
    }

    public function test_delivery_fee_follows_the_package_weight_when_it_is_higher(): void
    {
        $customer = $this->customer();
        $cement = $this->product('Cement', 100, 250);
        $cement->update(['weight_kg' => 5]);
        $this->inCart($customer, $cement, 3);                                   // 3 items (50) but 15 kg (200)

        $this->actingAs($customer, 'customer')->post(route('customer.checkout.store'), $this->details())->assertSessionHasNoErrors();

        $this->assertEquals(200.00, (float) Invoice::firstOrFail()->delivery_fee);
    }

    public function test_pickup_orders_have_no_delivery_fee(): void
    {
        $customer = $this->customer();
        $this->inCart($customer, $this->product('Claw Hammer', 10, 350), 2);

        $this->actingAs($customer, 'customer')->post(route('customer.checkout.store'), $this->details(['fulfillment' => 'Pickup']))->assertSessionHasNoErrors();

        $invoice = Invoice::firstOrFail();
        $this->assertEquals(0.00, (float) $invoice->delivery_fee);
        $this->assertEquals(700.00, (float) $invoice->total_amount);
    }

    public function test_pickup_needs_a_day_and_time_and_saves_them(): void
    {
        $customer = $this->customer();
        $this->inCart($customer, $this->product(), 1);
        $this->actingAs($customer, 'customer');

        $this->post(route('customer.checkout.store'), $this->details(['fulfillment' => 'Pickup', 'pickup_date' => '', 'pickup_time' => '']))
            ->assertSessionHasErrors(['pickup_date', 'pickup_time']);
        $this->post(route('customer.checkout.store'), $this->details(['fulfillment' => 'Pickup', 'pickup_time' => '23:00']))
            ->assertSessionHasErrors('pickup_time');
        $this->post(route('customer.checkout.store'), $this->details(['fulfillment' => 'Pickup', 'pickup_date' => today()->subDay()->toDateString()]))
            ->assertSessionHasErrors('pickup_date');
        $this->post(route('customer.checkout.store'), $this->details(['fulfillment' => 'Pickup', 'pickup_date' => today()->addDays(30)->toDateString()]))
            ->assertSessionHasErrors('pickup_date');
        $this->assertDatabaseCount('invoices', 0);

        $day = today()->addDays(2);
        $this->post(route('customer.checkout.store'), $this->details(['fulfillment' => 'Pickup', 'pickup_date' => $day->toDateString(), 'pickup_time' => '14:00']))
            ->assertSessionHasNoErrors();

        $invoice = Invoice::firstOrFail();
        $this->assertSame($day->setTime(14, 0)->toDateTimeString(), $invoice->pickup_at->toDateTimeString());
        $this->get(route('customer.orders.show', $invoice))->assertSee('Pickup Schedule')->assertSee($day->format('M d, Y').' at 2:00 PM');
    }

    public function test_same_day_pickup_needs_notice(): void
    {
        $this->travelTo(now()->setTime(9, 0));
        $customer = $this->customer();
        $this->inCart($customer, $this->product(), 1);
        $this->actingAs($customer, 'customer');

        $this->post(route('customer.checkout.store'), $this->details(['fulfillment' => 'Pickup', 'pickup_date' => today()->toDateString(), 'pickup_time' => '10:00']))
            ->assertSessionHasErrors('pickup_time');
        $this->assertDatabaseCount('invoices', 0);

        $this->post(route('customer.checkout.store'), $this->details(['fulfillment' => 'Pickup', 'pickup_date' => today()->toDateString(), 'pickup_time' => '12:00']))
            ->assertSessionHasNoErrors();
        $this->assertDatabaseCount('invoices', 1);
    }

    public function test_delivery_orders_have_no_pickup_time(): void
    {
        $customer = $this->customer();
        $this->inCart($customer, $this->product(), 1);

        $this->actingAs($customer, 'customer')->post(route('customer.checkout.store'), $this->details())->assertSessionHasNoErrors();

        $this->assertNull(Invoice::firstOrFail()->pickup_at);
    }

    public function test_checkout_offers_card_and_online_banking_and_the_pickup_schedule(): void
    {
        $customer = $this->customer();
        $this->inCart($customer, $this->product(), 1);

        $this->actingAs($customer, 'customer')->get(route('customer.checkout.show'))->assertOk()
            ->assertSee('Credit/Debit Card')->assertSee('Online Banking')
            ->assertSee('name="pickup_date"', false)->assertSee('name="pickup_time"', false)
            ->assertSee('Delivery fee')->assertSee('id="confirm-order"', false);
    }

    public function test_card_and_online_banking_orders_are_accepted_and_staff_record_the_reference(): void
    {
        $customer = $this->customer();
        $this->inCart($customer, $this->product('Claw Hammer', 10, 350), 1);
        $this->inCart($customer, $this->product('Drill', 10, 120), 1);
        $this->actingAs($customer, 'customer');

        $this->post(route('customer.checkout.store'), $this->details(['payment_method' => 'Credit/Debit Card']))->assertSessionHasNoErrors();
        $this->post(route('customer.checkout.store'), $this->details(['payment_method' => 'Bitcoin']))->assertSessionHasErrors('payment_method');

        $invoice = Invoice::firstOrFail();
        $this->assertSame('Credit/Debit Card', $invoice->payment->payment_method);

        $staff = User::create(['email' => 'supervisor-pay@example.com', 'password' => 'secret123', 'role' => User::STORE_SUPERVISOR, 'status' => User::STATUS_ACTIVE]);
        $invoice = $this->readyToHandOver($invoice);   // the reference is asked for at the last step
        $this->actingAs($staff, 'web')->get(route('online-orders.show', $invoice))->assertOk()->assertSee('Transaction reference no.');
        $this->actingAs($staff, 'web')->patch(route('online-orders.complete', $invoice), [])->assertSessionHasErrors('reference_no');
        $this->actingAs($staff, 'web')->patch(route('online-orders.complete', $invoice), ['reference_no' => 'AB-12'])->assertSessionHasErrors('reference_no');
        $this->actingAs($staff, 'web')->patch(route('online-orders.complete', $invoice), ['reference_no' => 'TXN-20261203-01'])->assertSessionHasNoErrors();

        $this->assertSame('TXN-20261203-01', $invoice->fresh()->payment->reference_no);
        $this->assertSame('Completed', $invoice->fresh()->status);
    }

    public function test_the_receipt_shows_the_vat_included_in_the_total(): void
    {
        $customer = $this->customer();
        $this->inCart($customer, $this->product('Generator', 10, 1120), 1);

        $this->actingAs($customer, 'customer')->post(route('customer.checkout.store'), $this->details(['fulfillment' => 'Pickup']));

        $invoice = Invoice::firstOrFail();
        $this->assertEquals(120.00, $invoice->vatAmount());          // 1,120.00 x 12 / 112
        $this->assertEquals(1000.00, $invoice->vatableSales());
        $this->actingAs($customer, 'customer')->get(route('customer.orders.show', $invoice))
            ->assertOk()->assertSee('Vatable Sales')->assertSee('₱1,000.00')->assertSee('VAT (12%) included in total')->assertSee('₱120.00');
    }

    public function test_the_receipt_lists_the_delivery_fee_separately(): void
    {
        $customer = $this->customer();
        $this->inCart($customer, $this->product('Claw Hammer', 10, 350), 1);
        $this->actingAs($customer, 'customer')->post(route('customer.checkout.store'), $this->details());

        $this->actingAs($customer, 'customer')->get(route('customer.orders.show', Invoice::firstOrFail()))
            ->assertOk()->assertSee('Items Subtotal')->assertSee('Delivery Fee')->assertSee('₱400.00');
    }

    public function test_a_pop_up_confirms_the_order_once_right_after_checkout(): void
    {
        $customer = $this->customer();
        $this->inCart($customer, $this->product(), 1);
        $this->actingAs($customer, 'customer');

        $this->post(route('customer.checkout.store'), $this->details())->assertSessionHas('order_placed');
        $invoice = Invoice::firstOrFail();

        $this->get(route('customer.orders.confirmation', $invoice))->assertOk()->assertSee('id="order-placed"', false)->assertSee('Order placed!');
        $this->get(route('customer.orders.confirmation', $invoice))->assertOk()->assertDontSee('id="order-placed"', false);
    }

    public function test_the_cart_count_is_hidden_while_the_cart_is_empty(): void
    {
        $customer = $this->customer();

        $this->actingAs($customer, 'customer')->get(route('catalog.index'))->assertOk()->assertSee('id="cart-count" hidden', false);

        $this->inCart($customer, $this->product(), 2);
        $customer->unsetRelation('cart');       // the first request cached "no cart" on this same user object; a real visitor gets a fresh one each request
        $this->actingAs($customer, 'customer')->get(route('catalog.index'))->assertOk()->assertDontSee('id="cart-count" hidden', false);
    }
}
