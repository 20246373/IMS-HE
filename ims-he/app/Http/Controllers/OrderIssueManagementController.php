<?php

namespace App\Http\Controllers;

use App\Models\OrderIssue;
use App\Models\OrderIssuePhoto;
use App\Services\OrderIssueService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

// Staff side of problem reports (same people as online orders: Employee, Store Supervisor, President).
// Business rules live in OrderIssueService.
class OrderIssueManagementController extends Controller
{
    public function __construct(private OrderIssueService $issues) {}

    public function index(Request $request)
    {
        $status = $request->validate(['status' => ['nullable', Rule::in([...OrderIssue::STATUSES, 'All'])]])['status'] ?? 'All';

        $issues = OrderIssue::with('customer', 'item.product')
            ->when($status !== 'All', fn ($q) => $q->where('status', $status))
            ->orderByDesc('issue_id')
            ->paginate(15)
            ->withQueryString();

        return view('order-issues.index', ['issues' => $issues, 'status' => $status, 'statuses' => OrderIssue::STATUSES]);
    }

    public function show(OrderIssue $issue)
    {
        return view('order-issues.show', ['issue' => $issue->load('invoice', 'customer', 'item.product', 'photos', 'handler')]);
    }

    public function photo(OrderIssue $issue, OrderIssuePhoto $photo)
    {
        abort_unless((int) $photo->issue_id === (int) $issue->issue_id && Storage::exists($photo->path), 404);

        return Storage::response($photo->path);
    }

    public function approve(Request $request, OrderIssue $issue)
    {
        $data = $request->validate(['staff_note' => ['nullable', 'string', 'max:500']]);

        $this->issues->approve($issue, $request->user(), $this->clean($data['staff_note'] ?? null));

        return redirect()->route('order-issues.show', $issue)->with('status', "Problem report #{$issue->issue_id} approved.");
    }

    public function reject(Request $request, OrderIssue $issue)
    {
        $data = $request->validate(
            ['reject_reason' => ['required', 'string', 'max:500']],
            ['reject_reason.required' => 'Write the reason for rejecting, so the customer knows why.'],
        );

        $this->issues->reject($issue, $request->user(), trim($data['reject_reason']));

        return redirect()->route('order-issues.show', $issue)->with('status', "Problem report #{$issue->issue_id} rejected.");
    }

    private function clean(?string $note): ?string
    {
        $note = trim((string) $note);

        return $note === '' ? null : $note;
    }
}
