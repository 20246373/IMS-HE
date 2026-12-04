<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Invoice;
use App\Models\ProductReview;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

// A customer rates and comments on each product of a completed online order, once per product per order.
class ReviewController extends Controller
{
    public function store(Request $request, Invoice $invoice)
    {
        $customer = $request->user('customer');
        abort_unless((int) $invoice->customer_id === (int) $customer->customer_id, 404);

        $data = $request->validate([
            'product_id' => ['required', 'integer'],
            'rating' => ['required', 'integer', 'between:1,5'],
            'comment' => ['nullable', 'string', 'max:1000'],
        ], [
            'rating.required' => 'Choose a star rating from 1 to 5.',
            'rating.between' => 'Choose a star rating from 1 to 5.',
        ]);

        if (! $invoice->isReceived()) {
            throw ValidationException::withMessages(['review' => 'You can review items only after the order is completed.']);
        }

        if (! $invoice->items()->where('product_id', $data['product_id'])->exists()) {
            throw ValidationException::withMessages(['review' => 'That product is not part of this order.']);
        }

        if ($invoice->reviews()->where('product_id', $data['product_id'])->exists()) {
            throw ValidationException::withMessages(['review' => 'You already reviewed this item.']);
        }

        $comment = trim((string) ($data['comment'] ?? ''));

        $review = ProductReview::create([
            'invoice_id' => $invoice->invoice_id,
            'customer_id' => $customer->customer_id,
            'product_id' => (int) $data['product_id'],
            'rating' => (int) $data['rating'],
            'comment' => $comment === '' ? null : $comment,
        ]);
        AuditLog::recordByCustomer('Reviewed', 'product_reviews', $review->review_id, $customer->customer_id);

        return redirect()->route('customer.orders.show', $invoice)->with('status', 'Thank you for your review!');
    }
}
