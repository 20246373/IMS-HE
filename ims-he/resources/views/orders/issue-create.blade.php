@extends('layouts.app')
@section('title', 'Return / Refund')
@section('heading')Return / Refund &mdash; Order #{{ $invoice->invoice_id }}@endsection

@section('content')
@php $reportable = $invoice->items->filter(fn ($line) => $line->reportableQuantity() > 0); @endphp
<div class="card" style="max-width: 680px; margin: 0 auto;">
 @if($invoice->issues->isNotEmpty())
  <h3 style="margin-top: 0;">Your requests for this order</h3>
  <table class="cart-table-modern" style="margin-bottom: 1rem;">
   <thead><tr><th>Report</th><th>Item</th><th>Asked for</th><th style="text-align: center;">Status</th></tr></thead>
   <tbody>
    @foreach($invoice->issues as $issue)
     <tr>
      <td><a href="{{ route('customer.issues.show', $issue) }}">#{{ $issue->issue_id }}</a></td>
      <td>{{ $issue->item->product->product_name }} &times; {{ $issue->quantity }}</td>
      <td>{{ $issue->resolution }}</td>
      <td style="text-align: center;">@include('orders._issue-status', ['status' => $issue->status])</td>
     </tr>
    @endforeach
   </tbody>
  </table>
 @endif

 @if(! $invoice->canReportProblem())
  {{-- Return / refund window: REPORT_DAYS after the order was delivered or picked up --}}
  <p>Return and refund requests can be filed within {{ \App\Models\Invoice::REPORT_DAYS }} days after you receive the order. This order was received on {{ $invoice->receivedAt()?->format('M d, Y') }}.</p>
  <div class="actions"><a class="btn btn-alt" href="{{ route('customer.orders.index') }}">Back to My Orders</a></div>
 @elseif($reportable->isEmpty())
  <p>Every item of this order already has a request. You can follow them above.</p>
  <div class="actions"><a class="btn btn-alt" href="{{ route('customer.orders.index') }}">Back to My Orders</a></div>
 @else
  @if($invoice->receivedAt())
   <p><small>You can file a request within {{ \App\Models\Invoice::REPORT_DAYS }} days after receiving the order, until {{ $invoice->receivedAt()->copy()->addDays(\App\Models\Invoice::REPORT_DAYS)->format('M d, Y') }}.</small></p>
  @endif
  @if($invoice->issues->isNotEmpty())<h3>New request</h3>@endif
  <p>Tell us what is wrong with the item and what you would like us to do. Staff will check your report and approve or reject it.</p>
  <form method="POST" action="{{ route('customer.issues.store', $invoice) }}" enctype="multipart/form-data" class="plain-labels">
   @csrf
   <div class="form-grid single">
    <div class="field">
     <label for="invoice_item_id" class="required">Item</label>
     <select id="invoice_item_id" name="invoice_item_id" required>
      @foreach($reportable as $line)
       <option value="{{ $line->invoice_item_id }}" data-max="{{ $line->reportableQuantity() }}" @selected((int) old('invoice_item_id') === $line->invoice_item_id)>
        {{ $line->product->product_name }} (up to {{ $line->reportableQuantity() }})
       </option>
      @endforeach
     </select>
     @error('invoice_item_id')<div class="field-error">{{ $message }}</div>@enderror
    </div>

    <x-field label="How many are affected?" name="quantity" type="number" :value="1" min="1" step="1" inputmode="numeric" />

    <div class="field">
     <label for="reason" class="required">What is wrong?</label>
     <select id="reason" name="reason" required>
      @foreach($reasons as $reason)
       <option value="{{ $reason }}" @selected(old('reason') === $reason)>{{ $reason }}</option>
      @endforeach
     </select>
     @error('reason')<div class="field-error">{{ $message }}</div>@enderror
    </div>

    <div class="field">
     <label for="description" class="required">Describe the problem</label>
     <textarea id="description" name="description" rows="3" maxlength="1000" required>{{ old('description') }}</textarea>
     @error('description')<div class="field-error">{{ $message }}</div>@enderror
    </div>

    <div class="field">
     <label id="photos-label" for="photos" class="{{ old('reason', $reasons[0]) === 'Damaged item' ? 'required' : 'optional' }}">Photos as proof (up to {{ \App\Models\OrderIssue::MAX_PHOTOS }}, 5 MB each)</label>
     @include('partials.image-picker', ['id' => 'photos', 'max' => \App\Models\OrderIssue::MAX_PHOTOS])
     <small>Required for a damaged item. Optional for the other reasons.</small>
    </div>

    <div class="field">
     <label for="resolution" class="required">What would you like?</label>
     <select id="resolution" name="resolution" required>
      @foreach($resolutions as $resolution)
       <option value="{{ $resolution }}" @selected(old('resolution') === $resolution)>
        {{ (new \App\Models\OrderIssue(['resolution' => $resolution]))->resolutionLabel() }}
       </option>
      @endforeach
     </select>
     @error('resolution')<div class="field-error">{{ $message }}</div>@enderror
    </div>
   </div>
   <div class="actions">
    <button type="submit">Submit request</button>
    <a class="btn btn-alt" href="{{ route('customer.orders.index') }}">Cancel</a>
   </div>
  </form>
 @endif
</div>

@push('scripts')
<script>
 // The photo label shows its * only while the reason is "Damaged item" (photos are required then).
 (function () {
  var reason = document.getElementById('reason'), label = document.getElementById('photos-label');
  if (!reason || !label) return;
  function apply() { label.className = reason.value === 'Damaged item' ? 'required' : 'optional'; }
  reason.addEventListener('change', apply);
  apply();
 })();
</script>
@endpush
@endsection
