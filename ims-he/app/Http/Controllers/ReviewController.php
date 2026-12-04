<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Invoice;
use App\Models\ProductReview;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// A customer rates and comments on each product of a completed online order (with optional photos),
// once per product per order. The page is reached from the "Add Review" action on My Orders.
class ReviewController extends Controller
{
    public function create(Request $request, Invoice $invoice)
    {
        $this->authorizeOwner($request, $invoice);

        if (! $invoice->isReceived()) {
            return redirect()->route('customer.orders.index')
                ->with('warning', 'You can review items only after the order is completed.');
        }

        return view('orders.review-create', [
            'invoice' => $invoice->load('items.product', 'reviews.photos'),
        ]);
    }

    public function store(Request $request, Invoice $invoice)
    {
        $customer = $request->user('customer');
        $this->authorizeOwner($request, $invoice);

        $data = $request->validate([
            'product_id' => ['required', 'integer'],
            'rating' => ['required', 'integer', 'between:1,5'],
            'comment' => ['nullable', 'string', 'max:1000'],
            'photos' => ['nullable', 'array', 'max:'.ProductReview::MAX_PHOTOS],
            'photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ], [
            'rating.required' => 'Choose a star rating from 1 to 5.',
            'rating.between' => 'Choose a star rating from 1 to 5.',
            'photos.max' => 'You can attach up to '.ProductReview::MAX_PHOTOS.' photos.',
            'photos.*.uploaded' => 'A photo could not be uploaded. It may be too large; try a smaller photo.',
            'photos.*.image' => 'Each file must be a photo (JPG, PNG or WebP).',
            'photos.*.mimes' => 'Each file must be a photo (JPG, PNG or WebP).',
            'photos.*.max' => 'Each photo must be 5 MB or smaller.',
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

        DB::transaction(function () use ($invoice, $customer, $data, $comment, $request) {
            $review = ProductReview::create([
                'invoice_id' => $invoice->invoice_id,
                'customer_id' => $customer->customer_id,
                'product_id' => (int) $data['product_id'],
                'rating' => (int) $data['rating'],
                'comment' => $comment === '' ? null : $comment,
            ]);

            // Review photos go on the public disk so they can be shown with the review on the product page.
            foreach ($request->file('photos', []) as $photo) {
                $review->photos()->create(['path' => $photo->store("review-photos/{$review->review_id}", 'public')]);
            }

            AuditLog::recordByCustomer('Reviewed', 'product_reviews', $review->review_id, $customer->customer_id);
        });

        return redirect()->route('customer.reviews.create', $invoice)->with('status', 'Thank you for your review!');
    }

    private function authorizeOwner(Request $request, Invoice $invoice): void
    {
        abort_unless((int) $invoice->customer_id === (int) $request->user('customer')->customer_id, 404);
    }
}
