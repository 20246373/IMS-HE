<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\LedgerEntry;
use App\Models\PurchaseOrderItem;
use Illuminate\Validation\ValidationException;

class LedgerService
{
    public function record(
        string $type,
        float $amount,
        string $description,
        ?string $referenceType = null,
        ?int $referenceId = null,
    ): LedgerEntry {
        if (! in_array($type, ['Income', 'Expense'], true)) {
            throw ValidationException::withMessages(['entry_type' => 'The ledger type must be Income or Expense.']);
        }

        $amount = round($amount, 2);

        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'The amount must be greater than zero.']);
        }

        return LedgerEntry::create([
            'entry_date' => today(),
            'entry_type' => $type,
            'amount' => $amount,
            'description' => $description,
            'reference_type' => $referenceType,
            'reference_id' => $referenceId,
            'recorded_by' => auth()->id(),
        ]);
    }

    public function recordSale(Invoice $invoice): ?LedgerEntry
    {
        if (LedgerEntry::query()
            ->where('entry_type', 'Income')
            ->where('reference_type', 'Invoice')
            ->where('reference_id', $invoice->invoice_id)
            ->exists()) {
            return null;
        }

        return $this->record(
            'Income',
            (float) $invoice->total_amount,
            "Sale - Invoice #{$invoice->invoice_id}",
            'Invoice',
            $invoice->invoice_id,
        );
    }

    /**
     * Material purchases are inventory, so their cost is expensed only when the goods are sold.
     * Uses the product's moving-average cost from deliveries, falling back to its latest purchase price.
     */
    public function recordCostOfGoodsSold(Invoice $invoice): ?LedgerEntry
    {
        if (LedgerEntry::query()
            ->where('entry_type', 'Expense')
            ->where('reference_type', 'Invoice')
            ->where('reference_id', $invoice->invoice_id)
            ->where('description', 'like', 'Cost of goods sold%')
            ->exists()) {
            return null;
        }

        $invoice->loadMissing('items.product');

        $cost = 0.0;
        foreach ($invoice->items as $line) {
            $unitCost = (float) ($line->product?->cost_price ?? 0);

            if ($unitCost <= 0) {
                $unitCost = (float) (PurchaseOrderItem::query()
                    ->where('product_id', $line->product_id)
                    ->orderByDesc('po_item_id')
                    ->value('unit_cost') ?? 0);
            }

            $cost += $unitCost * (int) $line->quantity;
        }

        $cost = round($cost, 2);

        if ($cost <= 0) {
            return null;
        }

        return $this->record(
            'Expense',
            $cost,
            "Cost of goods sold - Invoice #{$invoice->invoice_id}",
            'Invoice',
            $invoice->invoice_id,
        );
    }
}
