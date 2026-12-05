<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\Payment;
use App\Services\CheckoutService;
use App\Services\OrderManagementService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

// Staff list of online orders (Employee, Store Supervisor, President). Business rules live in OrderManagementService.
class OrderManagementController extends Controller
{
    public const STATUSES = ['Pending', 'Completed', 'Cancelled'];

    public function __construct(private OrderManagementService $orders) {}

    public function index(Request $request)
    {
        // All orders by default, like every other filter; staff can narrow it to Pending.
        $status = $request->validate(['status' => ['nullable', Rule::in([...self::STATUSES, 'All'])]])['status'] ?? 'All';

        $orders = Invoice::with('customer', 'payment')->withCount('items')
            ->where('channel', 'Online')
            ->when($status !== 'All', fn ($q) => $q->where('status', $status))
            ->orderByDesc('invoice_id')
            ->paginate(15)
            ->withQueryString();

        return view('orders.manage.index', ['orders' => $orders, 'status' => $status, 'statuses' => self::STATUSES]);
    }

    public function show(Invoice $invoice)
    {
        abort_unless($invoice->channel === 'Online', 404);

        return view('orders.manage.show', ['invoice' => $invoice->load('items.product', 'customer', 'payment', 'issues.item.product', 'statusUpdates.user')]);
    }

    /** Next tracking step: Confirmed, Packed, then Out for delivery / Ready for pickup. */
    public function advance(Request $request, Invoice $invoice)
    {
        abort_unless($invoice->channel === 'Online', 404);

        $invoice = $this->orders->advance($invoice, $request->user());

        return redirect()->route('online-orders.show', $invoice)
            ->with('status', "Order #{$invoice->invoice_id} is now {$invoice->trackingStatus()}.");
    }

    public function complete(Request $request, Invoice $invoice)
    {
        abort_unless($invoice->channel === 'Online', 404);

        // A GCash order needs the 13-digit Ref. No. from the customer's GCash receipt; a card or online banking order
        // needs the transaction reference. Staff enter it when completing the order. Cash needs none.
        $method = $invoice->payment?->payment_method;
        $messages = Payment::referenceMessages();
        $rules = ['nullable', 'prohibited'];
        if ($method === 'GCash') {
            $rules = ['required', ...Payment::referenceFormat()];
        } elseif (in_array($method, CheckoutService::REFERENCE_METHODS, true)) {
            $rules = ['required', ...Payment::transactionReferenceFormat()];
            $messages = [
                'reference_no.required' => 'Enter the transaction reference number of the payment.',
                'reference_no.regex' => 'The reference number has 6 to 30 letters or digits.',
                'reference_no.unique' => 'This reference number was already used for another payment.',
            ];
        }

        $request->merge(['reference_no' => Payment::normalizeReference($request->input('reference_no'))]);
        $data = $request->validate(['reference_no' => $rules], $messages);

        $invoice = $this->orders->complete($invoice, $request->user(), $data['reference_no'] ?? null);

        return redirect()->route('online-orders.show', $invoice)->with('status', "Order #{$invoice->invoice_id} marked as {$invoice->trackingStatus()}.");
    }

    public function cancel(Request $request, Invoice $invoice)
    {
        abort_unless($invoice->channel === 'Online', 404);
        $this->orders->cancel($invoice, $request->user());

        return redirect()->route('online-orders.show', $invoice)->with('status', "Order #{$invoice->invoice_id} cancelled. Its stock was returned to inventory.");
    }
}
