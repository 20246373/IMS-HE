<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Customer;
use App\Models\InventoryTransaction;
use App\Models\Invoice;
use App\Models\LedgerEntry;
use App\Models\OrderIssue;
use App\Models\Product;
use App\Models\User;
use App\Services\CartService;
use App\Services\CheckoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

// Problem reports on completed online orders: report with photo proof, pick Return / Refund / Replacement,
// staff approve (stock and ledger follow) or reject.
class OrderIssueTest extends TestCase
{
    use RefreshDatabase;

    private Category $cat;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
        $this->cat = Category::create(['category_name' => 'Hand Tools']);
    }

    private function staff(string $role = User::EMPLOYEE): User
    {
        static $n = 0;
        $n++;

        return User::create([
            'email' => "issue-staff{$n}@example.com", 'password' => 'secret123',
            'role' => $role, 'status' => User::STATUS_ACTIVE,
        ]);
    }

    private function customer(): Customer
    {
        static $n = 0;
        $n++;

        return Customer::create([
            'email' => "issue-buyer{$n}@example.com", 'password' => 'secret123', 'email_verified_at' => now(),
            'first_name' => 'Juan', 'last_name' => 'Cruz', 'contact_number' => '09171234567', 'address' => 'Baguio City',
        ]);
    }

    private function product(int $stock = 10, float $price = 350): Product
    {
        static $n = 0;
        $n++;

        return Product::create([
            'category_id' => $this->cat->category_id, 'product_name' => "Claw Hammer {$n}", 'unit_price' => $price,
            'stock_quantity' => $stock, 'reorder_level' => 0,
        ]);
    }

    private function order(Customer $customer, Product $product, int $qty = 3, string $status = 'Completed'): Invoice
    {
        app(CartService::class)->add($customer, $product, $qty);
        $order = app(CheckoutService::class)->placeOrder($customer, $customer->only(['first_name', 'last_name', 'contact_number', 'address']), 'Cash');
        $order->update(['status' => $status]);

        return $order->load('items');
    }

    /** @return array<string, mixed> */
    private function report(Invoice $order, array $overrides = []): array
    {
        return $overrides + [
            'invoice_item_id' => $order->items->first()->invoice_item_id,
            'quantity' => 1,
            'reason' => 'Damaged item',
            'description' => 'The handle arrived cracked.',
            'resolution' => 'Refund',
            'photos' => [UploadedFile::fake()->image('damage.jpg', 200, 200)],
        ];
    }

    private function reported(string $resolution = 'Refund', string $reason = 'Damaged item', int $stock = 10, int $qty = 1): array
    {
        $customer = $this->customer();
        $product = $this->product($stock);
        $order = $this->order($customer, $product, 3);
        $this->actingAs($customer, 'customer')->post(route('customer.issues.store', $order), $this->report($order, [
            'resolution' => $resolution, 'reason' => $reason, 'quantity' => $qty,
        ]))->assertSessionHasNoErrors();

        return [$customer, $product, $order, OrderIssue::firstOrFail()];
    }

    public function test_customer_reports_a_damaged_item_with_photo_proof(): void
    {
        $customer = $this->customer();
        $order = $this->order($customer, $this->product());

        // My Orders offers File for Refund for the completed order; the receipt page is just the receipt.
        $this->actingAs($customer, 'customer')->get(route('customer.orders.index'))
            ->assertOk()->assertSee('File for Refund');
        $this->actingAs($customer, 'customer')->get(route('customer.orders.show', $order))
            ->assertOk()->assertDontSee('Report a problem');
        $this->actingAs($customer, 'customer')->get(route('customer.issues.create', $order))->assertOk()->assertSee('name="photos[]"', false);

        $this->actingAs($customer, 'customer')->post(route('customer.issues.store', $order), $this->report($order, ['resolution' => 'Replacement']))
            ->assertSessionHasNoErrors();

        $issue = OrderIssue::firstOrFail();
        $this->assertSame('Pending', $issue->status);
        $this->assertSame('Replacement', $issue->resolution);
        $this->assertSame($customer->customer_id, (int) $issue->customer_id);
        $this->assertCount(1, $issue->photos);
        Storage::assertExists($issue->photos->first()->path);
        $this->assertDatabaseHas('audit_logs', ['customer_id' => $customer->customer_id, 'action' => 'Reported', 'table_name' => 'order_issues', 'record_id' => $issue->issue_id]);

        $this->actingAs($customer, 'customer')->get(route('customer.issues.show', $issue))
            ->assertOk()->assertSee('The handle arrived cracked.')->assertSee('Pending');
    }

    public function test_a_damaged_item_needs_a_photo_but_other_reasons_do_not(): void
    {
        $customer = $this->customer();
        $order = $this->order($customer, $this->product());

        $this->actingAs($customer, 'customer')->post(route('customer.issues.store', $order), $this->report($order, ['photos' => []]))
            ->assertSessionHasErrors('photos');
        $this->assertSame(0, OrderIssue::count());

        $this->actingAs($customer, 'customer')->post(route('customer.issues.store', $order), $this->report($order, ['reason' => 'Wrong item', 'photos' => []]))
            ->assertSessionHasNoErrors();
        $this->assertSame(1, OrderIssue::count());
    }

    public function test_only_photos_are_accepted_as_proof(): void
    {
        $customer = $this->customer();
        $order = $this->order($customer, $this->product());

        $this->actingAs($customer, 'customer')->post(route('customer.issues.store', $order), $this->report($order, [
            'photos' => [UploadedFile::fake()->create('proof.pdf', 100, 'application/pdf')],
        ]))->assertSessionHasErrors('photos.0');

        $this->assertSame(0, OrderIssue::count());
    }

    public function test_the_reported_quantity_cannot_exceed_what_was_bought_or_already_reported(): void
    {
        $customer = $this->customer();
        $order = $this->order($customer, $this->product(), 3);

        $this->actingAs($customer, 'customer')->post(route('customer.issues.store', $order), $this->report($order, ['quantity' => 4]))
            ->assertSessionHasErrors('quantity');

        $this->actingAs($customer, 'customer')->post(route('customer.issues.store', $order), $this->report($order, ['quantity' => 2]))
            ->assertSessionHasNoErrors();
        $this->actingAs($customer, 'customer')->post(route('customer.issues.store', $order), $this->report($order, ['quantity' => 2]))
            ->assertSessionHasErrors('quantity');
        $this->actingAs($customer, 'customer')->post(route('customer.issues.store', $order), $this->report($order, ['quantity' => 1]))
            ->assertSessionHasNoErrors();
        $this->actingAs($customer, 'customer')->post(route('customer.issues.store', $order), $this->report($order, ['quantity' => 1]))
            ->assertSessionHasErrors('invoice_item_id');

        $this->assertSame(2, OrderIssue::count());
    }

    public function test_problems_can_only_be_reported_on_completed_orders_of_the_customer(): void
    {
        $customer = $this->customer();
        $pending = $this->order($customer, $this->product(), 1, 'Pending');

        $this->actingAs($customer, 'customer')->get(route('customer.issues.create', $pending))
            ->assertRedirect(route('customer.orders.index'))->assertSessionHas('warning');
        $this->actingAs($customer, 'customer')->post(route('customer.issues.store', $pending), $this->report($pending))
            ->assertSessionHasErrors('order');

        $done = $this->order($customer, $this->product());
        $this->actingAs($this->customer(), 'customer')->get(route('customer.issues.create', $done))->assertNotFound();
        $this->actingAs($this->customer(), 'customer')->post(route('customer.issues.store', $done), $this->report($done))->assertNotFound();

        $this->assertSame(0, OrderIssue::count());
    }

    public function test_proof_photos_are_private_to_the_customer_and_staff(): void
    {
        [$customer, , , $issue] = $this->reported();
        $photo = $issue->photos->first();

        $this->actingAs($customer, 'customer')->get(route('customer.issues.photo', [$issue, $photo]))->assertOk();
        $this->actingAs($this->customer(), 'customer')->get(route('customer.issues.show', $issue))->assertNotFound();
        $this->actingAs($this->customer(), 'customer')->get(route('customer.issues.photo', [$issue, $photo]))->assertNotFound();
        $this->actingAs($this->staff(), 'web')->get(route('order-issues.photo', [$issue, $photo]))->assertOk();
    }

    public function test_only_staff_who_manage_online_orders_open_the_list(): void
    {
        foreach ([User::PRESIDENT, User::STORE_SUPERVISOR, User::EMPLOYEE] as $role) {
            $this->actingAs($this->staff($role), 'web')->get(route('order-issues.index'))->assertOk();
        }
        foreach ([User::ADMINISTRATOR, User::FINANCE_MANAGER, User::PROCUREMENT_CLERK] as $role) {
            $this->actingAs($this->staff($role), 'web')->get(route('order-issues.index'))->assertForbidden();
        }
    }

    public function test_staff_see_the_report_with_its_photos_and_can_filter_by_status(): void
    {
        [, $product, , $issue] = $this->reported();
        $employee = $this->staff();

        $this->actingAs($employee, 'web')->get(route('order-issues.index'))
            ->assertOk()->assertSee('#'.$issue->issue_id)->assertSee($product->product_name);
        $this->actingAs($employee, 'web')->get(route('order-issues.index', ['status' => 'Approved']))
            ->assertDontSee($product->product_name);
        $this->actingAs($employee, 'web')->get(route('order-issues.show', $issue))
            ->assertOk()->assertSee('The handle arrived cracked.')
            ->assertSee(route('order-issues.photo', [$issue, $issue->photos->first()]), false);
    }

    public function test_approving_a_replacement_takes_the_stock_out(): void
    {
        [$customer, $product, $order, $issue] = $this->reported('Replacement', 'Damaged item', 10, 2);
        $this->assertSame(7, (int) $product->fresh()->stock_quantity);   // 3 sold
        $employee = $this->staff();

        $this->actingAs($employee, 'web')->patch(route('order-issues.approve', $issue), ['staff_note' => 'We will ship a new one.'])
            ->assertRedirect(route('order-issues.show', $issue))->assertSessionHasNoErrors();

        $issue->refresh();
        $this->assertSame('Approved', $issue->status);
        $this->assertSame($employee->user_id, (int) $issue->handled_by);
        $this->assertSame('We will ship a new one.', $issue->staff_note);
        $this->assertNull($issue->refund_amount);
        $this->assertSame(5, (int) $product->fresh()->stock_quantity);
        $this->assertDatabaseHas('inventory_transactions', [
            'product_id' => $product->product_id, 'transaction_type' => 'OUT', 'quantity' => 2,
            'reference_type' => 'Replacement', 'reference_id' => $order->invoice_id,
        ]);
        $this->assertSame(0, LedgerEntry::where('description', 'like', 'Refund%')->count());
        $this->assertDatabaseHas('audit_logs', ['user_id' => $employee->user_id, 'action' => 'Approved', 'table_name' => 'order_issues', 'record_id' => $issue->issue_id]);

        $this->actingAs($customer, 'customer')->get(route('customer.issues.show', $issue))
            ->assertSee('Approved')->assertSee('We will ship a new one.');
    }

    public function test_a_replacement_cannot_be_approved_without_enough_stock(): void
    {
        [, $product, , $issue] = $this->reported('Replacement', 'Damaged item', 3, 2);   // 3 bought, 0 left
        $this->assertSame(0, (int) $product->fresh()->stock_quantity);

        $this->actingAs($this->staff(), 'web')->patch(route('order-issues.approve', $issue))->assertSessionHasErrors('items');

        $this->assertSame('Pending', $issue->fresh()->status);
        $this->assertSame(0, (int) $product->fresh()->stock_quantity);
    }

    public function test_approving_a_refund_records_an_expense_and_leaves_stock_alone(): void
    {
        [, $product, $order, $issue] = $this->reported('Refund', 'Damaged item', 10, 2);
        $stockBefore = (int) $product->fresh()->stock_quantity;

        $this->actingAs($this->staff(), 'web')->patch(route('order-issues.approve', $issue))->assertSessionHasNoErrors();

        $this->assertSame('700.00', $issue->fresh()->refund_amount);   // 2 x 350
        $this->assertSame($stockBefore, (int) $product->fresh()->stock_quantity);
        $this->assertDatabaseHas('ledger_entries', [
            'entry_type' => 'Expense', 'amount' => 700, 'reference_type' => 'Invoice', 'reference_id' => $order->invoice_id,
        ]);
    }

    public function test_an_undamaged_return_goes_back_into_stock_but_a_damaged_one_does_not(): void
    {
        [, $wrongProduct, $wrongOrder, $wrong] = $this->reported('Return', 'Wrong item', 10, 2);
        $this->actingAs($this->staff(), 'web')->patch(route('order-issues.approve', $wrong))->assertSessionHasNoErrors();
        $this->assertSame(9, (int) $wrongProduct->fresh()->stock_quantity);   // 7 left after the sale, +2 back
        $this->assertDatabaseHas('inventory_transactions', [
            'product_id' => $wrongProduct->product_id, 'transaction_type' => 'IN', 'quantity' => 2,
            'reference_type' => 'Return', 'reference_id' => $wrongOrder->invoice_id,
        ]);
        $this->assertDatabaseHas('ledger_entries', ['entry_type' => 'Expense', 'amount' => 700, 'reference_id' => $wrongOrder->invoice_id]);

        OrderIssue::query()->delete();
        [, $brokenProduct, , $broken] = $this->reported('Return', 'Damaged item', 10, 2);
        $this->actingAs($this->staff(), 'web')->patch(route('order-issues.approve', $broken))->assertSessionHasNoErrors();
        $this->assertSame(7, (int) $brokenProduct->fresh()->stock_quantity);
        $this->assertSame(0, InventoryTransaction::where('product_id', $brokenProduct->product_id)->where('reference_type', 'Return')->count());
    }

    public function test_rejecting_needs_a_reason_and_changes_nothing_else(): void
    {
        [$customer, $product, , $issue] = $this->reported('Refund');
        $employee = $this->staff();
        $stock = (int) $product->fresh()->stock_quantity;

        $this->actingAs($employee, 'web')->patch(route('order-issues.reject', $issue), ['reject_reason' => ''])
            ->assertSessionHasErrors('reject_reason');
        $this->assertSame('Pending', $issue->fresh()->status);

        $this->actingAs($employee, 'web')->patch(route('order-issues.reject', $issue), ['reject_reason' => 'The photo shows normal wear.'])
            ->assertRedirect(route('order-issues.show', $issue))->assertSessionHasNoErrors();

        $issue->refresh();
        $this->assertSame('Rejected', $issue->status);
        $this->assertSame('The photo shows normal wear.', $issue->staff_note);
        $this->assertSame($stock, (int) $product->fresh()->stock_quantity);
        $this->assertSame(0, LedgerEntry::where('description', 'like', 'Refund%')->count());
        $this->assertDatabaseHas('audit_logs', ['user_id' => $employee->user_id, 'action' => 'Rejected', 'table_name' => 'order_issues', 'record_id' => $issue->issue_id]);

        $this->actingAs($customer, 'customer')->get(route('customer.issues.show', $issue))->assertSee('The photo shows normal wear.');
    }

    public function test_a_rejected_report_frees_the_quantity_so_the_customer_can_report_again(): void
    {
        [$customer, , $order, $issue] = $this->reported('Refund', 'Damaged item', 10, 3);
        $this->actingAs($this->staff(), 'web')->patch(route('order-issues.reject', $issue), ['reject_reason' => 'Photo is unclear.']);

        $this->actingAs($customer, 'customer')->post(route('customer.issues.store', $order), $this->report($order, ['quantity' => 3]))
            ->assertSessionHasNoErrors();

        $this->assertSame(2, OrderIssue::count());
    }

    public function test_a_report_is_answered_only_once(): void
    {
        [, , , $issue] = $this->reported('Refund');
        $employee = $this->staff();

        $this->actingAs($employee, 'web')->patch(route('order-issues.approve', $issue))->assertSessionHasNoErrors();
        $this->actingAs($employee, 'web')->patch(route('order-issues.approve', $issue))->assertSessionHasErrors('status');
        $this->actingAs($employee, 'web')->patch(route('order-issues.reject', $issue), ['reject_reason' => 'Too late.'])->assertSessionHasErrors('status');

        $this->assertSame(1, LedgerEntry::where('description', 'like', 'Refund%')->count());
    }

    public function test_the_president_can_view_but_not_answer_reports(): void
    {
        [, , , $issue] = $this->reported();
        $president = $this->staff(User::PRESIDENT);

        $this->actingAs($president, 'web')->get(route('order-issues.show', $issue))->assertOk();
        $this->actingAs($president, 'web')->patch(route('order-issues.approve', $issue))->assertForbidden();
        $this->actingAs($this->staff(User::PROCUREMENT_CLERK), 'web')->patch(route('order-issues.approve', $issue))->assertForbidden();

        $this->assertSame('Pending', $issue->fresh()->status);
    }
}
