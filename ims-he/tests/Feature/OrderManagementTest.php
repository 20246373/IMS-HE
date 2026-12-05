<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Customer;
use App\Models\InventoryTransaction;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use App\Services\CartService;
use App\Services\CheckoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// Task J4: staff manage online orders. Pending -> Completed or Cancelled; cancelling restores stock.
class OrderManagementTest extends TestCase
{
    use RefreshDatabase;

    private Category $cat;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cat = Category::create(['category_name' => 'Hand Tools']);
    }

    private function staff(string $role): User
    {
        static $n = 0;
        $n++;

        return User::create([
            'email' => "staff{$n}@example.com", 'password' => 'secret123',
            'role' => $role, 'status' => User::STATUS_ACTIVE,
        ]);
    }

    private function product(string $name, int $stock, float $price): Product
    {
        return Product::create([
            'category_id' => $this->cat->category_id, 'product_name' => $name, 'unit_price' => $price,
            'stock_quantity' => $stock, 'reorder_level' => 0,
        ]);
    }

    // A real online order placed through checkout: invoice, items, payment and OUT movements.
    private function onlineOrder(array $lines, string $paymentMethod = 'Cash'): Invoice
    {
        static $n = 0;
        $n++;
        $customer = Customer::create([
            'email' => "buyer{$n}@example.com", 'password' => 'secret123', 'email_verified_at' => now(),
            'first_name' => 'Juan', 'last_name' => 'Cruz', 'contact_number' => '09171234567', 'address' => 'Baguio City',
        ]);
        foreach ($lines as [$product, $qty]) {
            app(CartService::class)->add($customer, $product, $qty);
        }

        return app(CheckoutService::class)->placeOrder($customer, $customer->only(['first_name', 'last_name', 'contact_number', 'address']), $paymentMethod);
    }

    public function test_only_president_supervisor_and_employee_can_open_online_orders(): void
    {
        foreach ([User::PRESIDENT, User::STORE_SUPERVISOR, User::EMPLOYEE] as $role) {
            $this->actingAs($this->staff($role))->get(route('online-orders.index'))->assertOk();
        }
        foreach ([User::ADMINISTRATOR, User::FINANCE_MANAGER, User::PROCUREMENT_CLERK] as $role) {
            $this->actingAs($this->staff($role))->get(route('online-orders.index'))->assertForbidden();
        }
    }

    public function test_guests_and_customers_cannot_reach_it(): void
    {
        $this->get(route('online-orders.index'))->assertRedirect(route('staff.login'));
    }

    public function test_list_shows_online_orders_filtered_by_status_and_hides_in_store_sales(): void
    {
        $pending = $this->onlineOrder([[$this->product('Claw Hammer', 10, 1500), 1]]);
        $done = $this->onlineOrder([[$this->product('Drill', 10, 2750.5), 1]]);
        $done->update(['status' => 'Completed']);
        $inStore = Invoice::create(['invoice_date' => today(), 'channel' => 'In-store', 'status' => 'Completed', 'total_amount' => 999]);
        $supervisor = $this->staff(User::STORE_SUPERVISOR);

        // All statuses is the default view (first in the list), like every other filter.
        $this->actingAs($supervisor)->get(route('online-orders.index'))
            ->assertSeeInOrder(['All statuses', 'Pending'])
            ->assertSee('#'.$pending->invoice_id)->assertSee('₱1,500.00')->assertSee('₱2,750.50')->assertDontSee('₱999.00');

        $this->actingAs($supervisor)->get(route('online-orders.index', ['status' => 'Pending']))
            ->assertSee('₱1,500.00')->assertDontSee('₱2,750.50');

        $this->actingAs($supervisor)->get(route('online-orders.show', $inStore))->assertNotFound();
    }

    public function test_completing_a_pending_order_is_audited(): void
    {
        $order = $this->onlineOrder([[$product = $this->product('Claw Hammer', 10, 350), 2]]);
        $order = $this->readyToHandOver($order);
        $employee = $this->staff(User::EMPLOYEE);

        $this->actingAs($employee)->patch(route('online-orders.complete', $order))
            ->assertRedirect(route('online-orders.show', $order))->assertSessionHasNoErrors();

        $this->assertSame('Completed', $order->fresh()->status);
        $this->assertSame(8, (int) $product->fresh()->stock_quantity);      // stock stays deducted
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $employee->user_id, 'action' => 'Completed', 'table_name' => 'invoices', 'record_id' => $order->invoice_id,
        ]);
    }

    public function test_cancelling_restores_stock_with_in_transactions_and_is_audited(): void
    {
        $hammer = $this->product('Claw Hammer', 10, 350);
        $drill = $this->product('Drill', 5, 1200);
        $order = $this->onlineOrder([[$hammer, 3], [$drill, 1]]);
        $this->assertSame(7, (int) $hammer->fresh()->stock_quantity);
        $president = $this->staff(User::STORE_SUPERVISOR);

        $this->actingAs($president)->patch(route('online-orders.cancel', $order))->assertSessionHasNoErrors();

        $this->assertSame('Cancelled', $order->fresh()->status);
        $this->assertSame(10, (int) $hammer->fresh()->stock_quantity);
        $this->assertSame(5, (int) $drill->fresh()->stock_quantity);
        $this->assertDatabaseHas('inventory_transactions', [
            'product_id' => $hammer->product_id, 'transaction_type' => 'IN', 'quantity' => 3,
            'reference_type' => 'Invoice', 'reference_id' => $order->invoice_id,
        ]);
        $this->assertDatabaseHas('inventory_transactions', [
            'product_id' => $drill->product_id, 'transaction_type' => 'IN', 'quantity' => 1,
            'reference_type' => 'Invoice', 'reference_id' => $order->invoice_id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $president->user_id, 'action' => 'Cancelled', 'table_name' => 'invoices', 'record_id' => $order->invoice_id,
        ]);
    }

    public function test_president_can_view_pending_orders_but_cannot_manage_them_or_record_deliveries(): void
    {
        $product = $this->product('Claw Hammer', 10, 350);
        $order = $this->onlineOrder([[$product, 2]]);
        $supplier = Supplier::create(['supplier_name' => 'Supply Co', 'contact_number' => '09170000000', 'address' => 'Baguio City']);
        $purchaseOrder = PurchaseOrder::create([
            'supplier_id' => $supplier->supplier_id,
            'order_date' => today(),
            'status' => 'Pending',
        ]);
        $president = $this->staff(User::PRESIDENT);

        $this->actingAs($president)->get(route('online-orders.show', $order))->assertOk()
            ->assertSee('This order is pending')
            ->assertDontSee('Mark as Completed')
            ->assertDontSee('Cancel order');
        $this->actingAs($president)->patch(route('online-orders.cancel', $order))->assertForbidden();
        $this->assertSame('Pending', $order->fresh()->status);
        $this->assertSame(8, (int) $product->fresh()->stock_quantity);

        $this->actingAs($president)->get(route('purchase-orders.index'))->assertOk()
            ->assertDontSee(route('purchase-orders.create'), false)
            ->assertDontSee('+ New purchase order');
        $this->actingAs($president)->get(route('purchase-orders.create'))->assertForbidden();
        $this->actingAs($president)->get(route('purchase-orders.show', $purchaseOrder))->assertOk()
            ->assertDontSee('Record delivery')
            ->assertDontSee('Cancel purchase order');
        $this->actingAs($president)->get(route('deliveries.create'))->assertForbidden();
    }

    public function test_only_pending_orders_can_change(): void
    {
        $order = $this->onlineOrder([[$product = $this->product('Claw Hammer', 10, 350), 2]]);
        $supervisor = $this->staff(User::STORE_SUPERVISOR);
        $this->actingAs($supervisor)->patch(route('online-orders.cancel', $order));

        // Cancelling twice must not put the stock back twice; a cancelled order cannot be completed.
        $this->actingAs($supervisor)->patch(route('online-orders.cancel', $order))->assertSessionHasErrors('status');
        $this->actingAs($supervisor)->patch(route('online-orders.complete', $order))->assertSessionHasErrors('status');

        $this->assertSame('Cancelled', $order->fresh()->status);
        $this->assertSame(10, (int) $product->fresh()->stock_quantity);
        $this->assertSame(1, InventoryTransaction::where('transaction_type', 'IN')->count());
    }

    public function test_detail_page_shows_actions_only_while_pending(): void
    {
        $order = $this->onlineOrder([[$this->product('Claw Hammer', 10, 1234.5), 1]]);
        $employee = $this->staff(User::EMPLOYEE);

        $this->actingAs($employee)->get(route('online-orders.show', $order))->assertOk()
            ->assertSee('Claw Hammer')->assertSee('₱1,234.50')->assertSee('Mark as Confirmed')->assertSee('Cancel order');

        $order->update(['status' => 'Completed']);
        $this->actingAs($employee)->get(route('online-orders.show', $order))
            ->assertDontSee('Mark as Completed')->assertSee('can no longer be changed');
    }

    public function test_customer_sees_the_new_status_in_order_history(): void
    {
        $order = $this->onlineOrder([[$this->product('Claw Hammer', 10, 350), 1]]);
        $this->actingAs($this->staff(User::EMPLOYEE))->patch(route('online-orders.cancel', $order));

        $this->actingAs($order->customer, 'customer')->get(route('customer.orders.show', $order))
            ->assertSee('Cancelled')->assertSee('This order was cancelled.');
    }

    public function test_staff_enter_the_gcash_reference_when_completing_a_gcash_order(): void
    {
        $staff = $this->staff(User::STORE_SUPERVISOR);
        $gcash = $this->onlineOrder([[$this->product('GCash Hammer', 10, 350), 1]], 'GCash');
        $cash = $this->onlineOrder([[$this->product('Cash Hammer', 10, 350), 1]]);
        $gcash = $this->readyToHandOver($gcash);
        $cash = $this->readyToHandOver($cash);

        // Only the GCash order asks for the reference.
        $this->actingAs($staff)->get(route('online-orders.show', $gcash))->assertOk()->assertSee('name="reference_no"', false);
        $this->actingAs($staff)->get(route('online-orders.show', $cash))->assertOk()->assertDontSee('name="reference_no"', false);

        $this->actingAs($staff)->patch(route('online-orders.complete', $gcash))
            ->assertSessionHasErrors(['reference_no' => 'Enter the GCash reference number from the GCash receipt.']);
        $this->actingAs($staff)->patch(route('online-orders.complete', $gcash), ['reference_no' => '123'])
            ->assertSessionHasErrors('reference_no');
        $this->assertSame('Pending', $gcash->fresh()->status);

        $this->actingAs($staff)->patch(route('online-orders.complete', $gcash), ['reference_no' => '1234 567 890123'])
            ->assertSessionHasNoErrors();
        $this->assertSame('Completed', $gcash->fresh()->status);
        $this->assertSame('1234567890123', $gcash->fresh()->payment->reference_no);
        $this->actingAs($staff)->get(route('online-orders.show', $gcash))->assertSee('1234567890123');

        // A cash order completes without one, and the GCash number cannot be reused.
        $this->actingAs($staff)->patch(route('online-orders.complete', $cash), ['reference_no' => '1234567890123'])
            ->assertSessionHasErrors('reference_no');
        $this->actingAs($staff)->patch(route('online-orders.complete', $cash))->assertSessionHasNoErrors();
        $this->assertSame('Completed', $cash->fresh()->status);
    }

    public function test_staff_move_an_order_along_the_tracking_steps_and_the_customer_sees_them(): void
    {
        $order = $this->onlineOrder([[$this->product('Claw Hammer', 10, 350), 1]]);
        $order->update(['fulfillment' => 'Delivery']);
        $staff = $this->staff(User::STORE_SUPERVISOR);

        $this->assertSame('Placed', $order->fresh()->trackingStatus());
        $this->actingAs($staff)->get(route('online-orders.show', $order))->assertOk()
            ->assertSee('Order tracking')->assertSee('Mark as Confirmed')->assertSee('Cancel order');

        // Delivered cannot be skipped to; each step is set in order, with who and when.
        $this->actingAs($staff)->patch(route('online-orders.complete', $order))->assertSessionHasErrors('status');
        foreach (['Confirmed', 'Packed', 'Out for delivery'] as $step) {
            $this->actingAs($staff)->patch(route('online-orders.advance', $order))->assertSessionHasNoErrors();
            $this->assertSame($step, $order->fresh()->tracking_status);
            $this->assertDatabaseHas('order_status_updates', ['invoice_id' => $order->invoice_id, 'status' => $step, 'user_id' => $staff->user_id]);
        }

        // Once it has left the store it cannot be cancelled, and the last step is Delivered.
        $this->actingAs($staff)->get(route('online-orders.show', $order))->assertOk()
            ->assertSee('Mark as Delivered')->assertDontSee('Cancel order');
        $this->actingAs($staff)->patch(route('online-orders.cancel', $order))->assertSessionHasErrors('status');
        $this->actingAs($staff)->patch(route('online-orders.advance', $order))->assertSessionHasErrors('status');

        $this->actingAs($staff)->patch(route('online-orders.complete', $order))->assertSessionHasNoErrors();
        $order = $order->fresh();
        $this->assertSame('Completed', $order->status);
        $this->assertSame('Delivered', $order->tracking_status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'Out for delivery', 'table_name' => 'invoices', 'record_id' => $order->invoice_id]);

        // The customer follows the same steps on their order page and in My Orders.
        $this->actingAs($order->customer, 'customer')->get(route('customer.orders.show', $order))->assertOk()
            ->assertSeeInOrder(['Order Tracking', 'Placed', 'Confirmed', 'Packed', 'Out for delivery', 'Delivered']);
        $this->actingAs($order->customer, 'customer')->get(route('customer.orders.index'))->assertOk()->assertSee('Delivered');
    }

    public function test_pickup_orders_use_ready_for_pickup_and_picked_up(): void
    {
        $order = $this->onlineOrder([[$this->product('Claw Hammer', 10, 350), 1]]);
        $this->assertSame('Pickup', $order->fulfillment);

        $order = $this->readyToHandOver($order);
        $this->assertSame('Ready for pickup', $order->tracking_status);

        $this->actingAs($this->staff(User::EMPLOYEE))->get(route('online-orders.show', $order))->assertOk()->assertSee('Mark as Picked up');
        $this->actingAs($order->customer, 'customer')->get(route('customer.orders.index'))->assertOk()->assertSee('Ready for pickup')->assertSee('Track Order');
    }

    public function test_return_or_refund_can_be_requested_within_seven_days_of_receiving_the_order(): void
    {
        $order = $this->readyToHandOver($this->onlineOrder([[$this->product('Claw Hammer', 10, 350), 1]]));
        $this->actingAs($this->staff(User::EMPLOYEE))->patch(route('online-orders.complete', $order))->assertSessionHasNoErrors();
        $customer = $order->customer;

        $this->assertTrue($order->fresh()->canReportProblem());
        $this->actingAs($customer, 'customer')->get(route('customer.orders.index'))->assertSee('Return / Refund');

        // Eight days later the window has closed: no button, the page explains why, and a report is refused.
        $this->travel(8)->days();
        $this->assertFalse($order->fresh()->canReportProblem());
        $this->actingAs($customer, 'customer')->get(route('customer.orders.index'))->assertDontSee('Return / Refund');
        $this->actingAs($customer, 'customer')->get(route('customer.issues.create', $order))->assertOk()
            ->assertSee('within 7 days')->assertDontSee('name="resolution"', false);
        $this->actingAs($customer, 'customer')->post(route('customer.issues.store', $order), [
            'invoice_item_id' => $order->items->first()->invoice_item_id, 'quantity' => 1, 'reason' => 'Wrong item',
            'description' => 'Not what I ordered.', 'resolution' => 'Refund',
        ])->assertSessionHasErrors('order');
    }
}
