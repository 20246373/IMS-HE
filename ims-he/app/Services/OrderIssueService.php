<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\OrderIssue;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// Problem reports on completed online orders: the customer reports an item (with photo proof) and picks a Return,
// Refund or free Replacement; staff approve or reject it. Approving does the money and stock work in one transaction:
//   Replacement   -> the replacement leaves stock (OUT movement); approval fails if there is not enough stock.
//   Return        -> the refund is recorded as an Expense in the ledger; the item goes back into stock unless it was damaged.
//   Refund        -> the refund is recorded as an Expense in the ledger; the item is not returned, so stock is unchanged.
// Every change is written to the audit log.
class OrderIssueService
{
    public function __construct(private InventoryService $inventory, private LedgerService $ledger) {}

    /**
     * @param  array{invoice_item_id: int, quantity: int, reason: string, description: string, resolution: string}  $data
     * @param  list<UploadedFile>  $photos
     */
    public function report(Customer $customer, Invoice $invoice, array $data, array $photos = []): OrderIssue
    {
        return DB::transaction(function () use ($customer, $invoice, $data, $photos) {
            $invoice = Invoice::lockForUpdate()->findOrFail($invoice->invoice_id);

            if (! $invoice->isReceived()) {
                throw ValidationException::withMessages(['order' => 'You can report a problem only after the order is completed.']);
            }
            if (! $invoice->canReportProblem()) {
                throw ValidationException::withMessages(['order' => 'Return and refund requests can be filed within '.Invoice::REPORT_DAYS.' days after you receive the order.']);
            }

            $line = InvoiceItem::with('issues', 'product')
                ->where('invoice_id', $invoice->invoice_id)
                ->findOrFail($data['invoice_item_id']);

            $reportable = $line->reportableQuantity();
            if ($reportable < 1) {
                throw ValidationException::withMessages(['invoice_item_id' => 'This item already has a problem report. Wait for the store to answer it.']);
            }
            if ((int) $data['quantity'] > $reportable) {
                throw ValidationException::withMessages(['quantity' => "You can report at most {$reportable} of this item."]);
            }

            $issue = OrderIssue::create([
                'invoice_id' => $invoice->invoice_id,
                'customer_id' => $customer->customer_id,
                'invoice_item_id' => $line->invoice_item_id,
                'quantity' => (int) $data['quantity'],
                'reason' => $data['reason'],
                'description' => $data['description'],
                'resolution' => $data['resolution'],
                'status' => 'Pending',
            ]);

            // Proof photos stay on the private disk and are only served to the customer who sent them and to staff.
            foreach ($photos as $photo) {
                $issue->photos()->create(['path' => $photo->store("order-issues/{$issue->issue_id}")]);
            }

            AuditLog::recordByCustomer('Reported', 'order_issues', $issue->issue_id, $customer->customer_id);

            return $issue;
        });
    }

    public function approve(OrderIssue $issue, User $staff, ?string $note = null): OrderIssue
    {
        return DB::transaction(function () use ($issue, $staff, $note) {
            $issue = $this->lockPending($issue, 'approved');
            $issue->load('item.product');
            $line = $issue->item;
            $refund = null;

            if ($issue->resolution === 'Replacement') {
                $this->inventory->deduct($line->product_id, (int) $issue->quantity, 'Replacement', $issue->invoice_id);
            } else {
                $refund = round((float) $line->price * (int) $issue->quantity, 2);

                if ($refund > 0) {
                    $this->ledger->record(
                        'Expense',
                        $refund,
                        "Refund - Invoice #{$issue->invoice_id} (problem report #{$issue->issue_id})",
                        'Invoice',
                        $issue->invoice_id,
                    );
                }

                // A returned item that was not damaged can be sold again.
                if ($issue->resolution === 'Return' && $issue->reason !== 'Damaged item') {
                    $this->inventory->add($line->product_id, (int) $issue->quantity, 'Return', $issue->invoice_id);
                }
            }

            $issue->update([
                'status' => 'Approved',
                'refund_amount' => $refund,
                'staff_note' => $note,
                'handled_by' => $staff->user_id,
                'handled_at' => now(),
            ]);
            AuditLog::record('Approved', 'order_issues', $issue->issue_id, $staff->user_id);

            return $issue;
        });
    }

    public function reject(OrderIssue $issue, User $staff, string $note): OrderIssue
    {
        return DB::transaction(function () use ($issue, $staff, $note) {
            $issue = $this->lockPending($issue, 'rejected');

            $issue->update([
                'status' => 'Rejected',
                'staff_note' => $note,
                'handled_by' => $staff->user_id,
                'handled_at' => now(),
            ]);
            AuditLog::record('Rejected', 'order_issues', $issue->issue_id, $staff->user_id);

            return $issue;
        });
    }

    // Re-reads the report under a row lock so two staff members cannot approve and reject the same one at once.
    private function lockPending(OrderIssue $issue, string $verb): OrderIssue
    {
        $issue = OrderIssue::lockForUpdate()->findOrFail($issue->issue_id);

        if (! $issue->isPending()) {
            throw ValidationException::withMessages([
                'status' => "Problem report #{$issue->issue_id} is already {$issue->status} and cannot be {$verb}.",
            ]);
        }

        return $issue;
    }
}
