<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\OrderIssue;
use App\Models\OrderIssuePhoto;
use App\Services\OrderIssueService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

// The customer side of problem reports: report a damaged, wrong or misdescribed item of a completed order with
// photo proof and choose Return, Refund or Replacement. A customer only ever sees their own reports.
class OrderIssueController extends Controller
{
    public function __construct(private OrderIssueService $issues) {}

    public function create(Request $request, Invoice $invoice)
    {
        $this->authorizeOwner($request, $invoice);

        if (! $invoice->isReceived()) {
            return redirect()->route('customer.orders.index')
                ->with('warning', 'You can request a return or refund only after you receive the order.');
        }

        $invoice->load('items.product', 'items.issues', 'issues.item.product', 'statusUpdates');

        return view('orders.issue-create', [
            'invoice' => $invoice,
            'reasons' => OrderIssue::REASONS,
            'resolutions' => OrderIssue::RESOLUTIONS,
        ]);
    }

    public function store(Request $request, Invoice $invoice)
    {
        $this->authorizeOwner($request, $invoice);

        $request->merge(['description' => trim((string) $request->input('description', ''))]);

        $data = $request->validate([
            'invoice_item_id' => ['required', 'integer'],
            'quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'reason' => ['required', Rule::in(OrderIssue::REASONS)],
            'description' => ['required', 'string', 'min:5', 'max:1000'],
            'resolution' => ['required', Rule::in(OrderIssue::RESOLUTIONS)],
            // Photos are the proof, so a damaged item needs at least one.
            'photos' => [Rule::requiredIf($request->input('reason') === 'Damaged item'), 'nullable', 'array', 'max:'.OrderIssue::MAX_PHOTOS],
            'photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ], [
            'photos.required' => 'Attach at least one photo of the damage as proof.',
            'photos.*.uploaded' => 'A photo could not be uploaded. It may be too large; try a smaller photo.',
            'photos.max' => 'You can attach up to '.OrderIssue::MAX_PHOTOS.' photos.',
            'photos.*.image' => 'Each proof file must be a photo (JPG, PNG or WebP).',
            'photos.*.mimes' => 'Each proof file must be a photo (JPG, PNG or WebP).',
            'photos.*.max' => 'Each photo must be 5 MB or smaller.',
            'description.required' => 'Describe the problem so the store can check it.',
            'description.min' => 'Describe the problem so the store can check it.',
        ]);

        $issue = $this->issues->report($request->user('customer'), $invoice, $data, $request->file('photos', []));

        return redirect()->route('customer.issues.show', $issue)
            ->with('status', 'Your report was sent. The store will approve or reject it and you can follow it here.');
    }

    public function show(Request $request, OrderIssue $issue)
    {
        $this->authorizeIssueOwner($request, $issue);

        return view('orders.issue-show', ['issue' => $issue->load('invoice', 'item.product', 'photos')]);
    }

    public function photo(Request $request, OrderIssue $issue, OrderIssuePhoto $photo)
    {
        $this->authorizeIssueOwner($request, $issue);
        abort_unless((int) $photo->issue_id === (int) $issue->issue_id && Storage::exists($photo->path), 404);

        return Storage::response($photo->path);
    }

    private function authorizeOwner(Request $request, Invoice $invoice): void
    {
        abort_unless((int) $invoice->customer_id === (int) $request->user('customer')->customer_id, 404);
    }

    private function authorizeIssueOwner(Request $request, OrderIssue $issue): void
    {
        abort_unless((int) $issue->customer_id === (int) $request->user('customer')->customer_id, 404);
    }
}
