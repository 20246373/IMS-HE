<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// Staff side of online orders (UC20 follow-up): staff move a Pending order along its tracking steps until it is
// Delivered / Picked up (Completed), or Cancel it before it leaves the store.
// Cancelling puts the stock back through InventoryService (IN movements). Each change is written to the audit log.
// Ledger entries for these transitions are added by the Financial Recording module (task R4).
class OrderManagementService
{
    public function __construct(private InventoryService $inventory, private LedgerService $ledger) {}

    /**
     * Moves an order one step along its tracking timeline (Placed > Confirmed > Packed > Out for delivery / Ready
     * for pickup). The last step (Delivered / Picked up) goes through complete(), which also records the sale.
     */
    public function advance(Invoice $invoice, User $staff): Invoice
    {
        return DB::transaction(function () use ($invoice, $staff) {
            $invoice = $this->lockPending($invoice, 'updated');
            $next = $invoice->nextTrackingStep();

            if ($next === null || $invoice->nextStepCompletes()) {
                throw ValidationException::withMessages([
                    'status' => "Order #{$invoice->invoice_id} is ready to be marked ".mb_strtolower((string) $next).'.',
                ]);
            }

            $this->moveTo($invoice, $next, $staff);
            AuditLog::record($next, 'invoices', $invoice->invoice_id, $staff->user_id);

            return $invoice;
        });
    }

    /** @param  string|null  $referenceNo  GCash Ref. No. from the customer's receipt (GCash orders only) */
    public function complete(Invoice $invoice, User $staff, ?string $referenceNo = null): Invoice
    {
        return DB::transaction(function () use ($invoice, $staff, $referenceNo) {
            $invoice = $this->lockPending($invoice, 'completed');

            // Delivered / Picked up comes right after Out for delivery / Ready for pickup.
            if (! $invoice->nextStepCompletes()) {
                $steps = $invoice->trackingSteps();
                throw ValidationException::withMessages([
                    'status' => "Order #{$invoice->invoice_id} must be {$steps[count($steps) - 2]} before it can be marked ".mb_strtolower(last($steps)).'.',
                ]);
            }

            if ($referenceNo !== null) {
                $invoice->payment()->update(['reference_no' => $referenceNo]);
            }

            $this->moveTo($invoice, last($invoice->trackingSteps()), $staff);
            $invoice->update(['status' => 'Completed']);
            $this->ledger->recordSale($invoice);
            $this->ledger->recordCostOfGoodsSold($invoice);
            AuditLog::record('Completed', 'invoices', $invoice->invoice_id, $staff->user_id);

            return $invoice;
        });
    }

    public function cancel(Invoice $invoice, User $staff): Invoice
    {
        return DB::transaction(function () use ($invoice, $staff) {
            $invoice = $this->lockPending($invoice, 'cancelled');

            if (! $invoice->canBeCancelled()) {
                throw ValidationException::withMessages([
                    'status' => "Order #{$invoice->invoice_id} is already {$invoice->trackingStatus()} and can no longer be cancelled.",
                ]);
            }

            $this->moveTo($invoice, 'Cancelled', $staff);

            // Restore every line's stock; each call writes an IN inventory transaction referencing the invoice.
            foreach ($invoice->items as $line) {
                $this->inventory->add($line->product_id, (int) $line->quantity, 'Invoice', $invoice->invoice_id);
            }

            $invoice->update(['status' => 'Cancelled']);
            AuditLog::record('Cancelled', 'invoices', $invoice->invoice_id, $staff->user_id);

            return $invoice;
        });
    }

    /** Sets the order's current tracking step and adds it, with the time and the staff member, to its timeline. */
    private function moveTo(Invoice $invoice, string $step, User $staff): void
    {
        $invoice->update(['tracking_status' => $step]);
        $invoice->statusUpdates()->create(['status' => $step, 'user_id' => $staff->user_id]);
    }

    // Re-reads the invoice under a row lock so two staff members cannot complete and cancel the same order at once.
    private function lockPending(Invoice $invoice, string $verb): Invoice
    {
        $invoice = Invoice::with('items')->lockForUpdate()->findOrFail($invoice->invoice_id);

        if ($invoice->channel !== 'Online') {
            throw ValidationException::withMessages(['status' => 'Only online orders are managed here.']);
        }

        if ($invoice->status !== 'Pending') {
            throw ValidationException::withMessages([
                'status' => "Order #{$invoice->invoice_id} is already {$invoice->status} and cannot be {$verb}.",
            ]);
        }

        return $invoice;
    }
}
