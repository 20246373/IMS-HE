@extends('layouts.app')
@section('title','Online order #'.$invoice->invoice_id)
@section('heading')Online Order #{{ $invoice->invoice_id }} @include('orders._status', ['status' => $invoice->status, 'label' => $invoice->trackingStatus()])@endsection
@section('content')
<div class="card">
 <h3 style="margin-top:0">Order tracking</h3>
 @include('orders._tracking', ['invoice' => $invoice])

 <div class="details-layout" style="margin-top:1.5rem">
  <dl class="details">
   <div><dt>Order number</dt><dd>#{{ $invoice->invoice_id }}</dd></div>
   <div><dt>Date</dt><dd>{{ $invoice->invoice_date->format('M d, Y') }}</dd></div>
   <div><dt>Number of items</dt><dd>{{ $invoice->items->sum('quantity') }}</dd></div>
   <div><dt>Pickup or delivery</dt><dd><strong>{{ $invoice->fulfillmentLabel() }}</strong></dd></div>
   @if($invoice->pickup_at)<div><dt>Pickup schedule</dt><dd><strong>{{ $invoice->pickup_at->format('M d, Y \\a\\t g:i A') }}</strong></dd></div>@endif
   <div><dt>Payment method</dt><dd>{{ $invoice->payment?->payment_method }}</dd></div>
   @if($invoice->payment?->reference_no)<div><dt>{{ $invoice->payment->payment_method === 'GCash' ? 'GCash reference no.' : 'Transaction reference no.' }}</dt><dd>{{ $invoice->payment->reference_no }}</dd></div>@endif
   @if((float) $invoice->delivery_fee > 0)<div><dt>Delivery fee</dt><dd>{{ money($invoice->delivery_fee) }}</dd></div>@endif
   <div><dt>Total</dt><dd><strong>{{ money($invoice->total_amount) }}</strong></dd></div>
   <div><dt>VAT included ({{ \App\Support\Vat::percent() }}%)</dt><dd>{{ money($invoice->vatAmount()) }}</dd></div>
  </dl>
  <section class="details-aside">
   <h3>Customer</h3>
   @if($invoice->customer)
    <p><strong>{{ trim($invoice->customer->first_name.' '.$invoice->customer->last_name) ?: $invoice->customer->email }}</strong><br>
    {{ $invoice->customer->email }}<br>
    {{ $invoice->customer->contact_number }}
      @if($invoice->isDelivery())<br>Deliver to: {{ $invoice->delivery_address ?: $invoice->customer->address }}@endif</p>
   @else
    <p>Deleted account</p>
   @endif
  </section>
 </div>

 <table class="cart-table">
  <tr><th>Product</th><th>Price</th><th>Qty</th><th>Subtotal</th></tr>
  @foreach($invoice->items as $line)
   <tr>
    <td>{{ $line->product->product_name }}</td>
    <td>{{ money($line->price) }}</td>
    <td>{{ $line->quantity }}</td>
    <td>{{ money($line->subtotal) }}</td>
   </tr>
  @endforeach
  <tr class="cart-total-row"><th colspan="3">Total</th><th>{{ money($invoice->total_amount) }}</th></tr>
 </table>

 @if($invoice->issues->isNotEmpty())
  <h3>Problem reports</h3>
  <table class="cart-table">
   <tr><th>Report</th><th>Item</th><th>Problem</th><th>Asked for</th><th>Status</th></tr>
   @foreach($invoice->issues as $issue)
    <tr>
     <td><a href="{{ route('order-issues.show', $issue) }}">#{{ $issue->issue_id }}</a></td>
     <td>{{ $issue->item->product->product_name }} &times; {{ $issue->quantity }}</td>
     <td>{{ $issue->reason }}</td>
     <td>{{ $issue->resolution }}</td>
     <td>@include('orders._issue-status', ['status' => $issue->status])</td>
    </tr>
   @endforeach
  </table>
 @endif

 @if($invoice->status === 'Pending' && ! auth('web')->user()->hasRole(\App\Models\User::PRESIDENT))
  @php($next = $invoice->nextTrackingStep())
  @if($invoice->nextStepCompletes())
  {{-- Last step (Delivered / Picked up): completes the order and records the sale; online payments need their reference --}}
  <form method="POST" action="{{ route('online-orders.complete', $invoice) }}" id="complete-order">@csrf @method('PATCH')
   @if($invoice->payment?->payment_method === 'GCash')
    {{-- Paid by GCash: staff enter the Ref. No. from the customer's GCash receipt when completing the order --}}
    <div class="gcash-ref">
     <x-field label="GCash reference no." name="reference_no" inputmode="numeric" maxlength="16" autocomplete="off" placeholder="13-digit Ref. No. on the GCash receipt" />
    </div>
   @elseif(in_array($invoice->payment?->payment_method, \App\Services\CheckoutService::REFERENCE_METHODS, true))
    {{-- Paid by card or online banking: staff enter the transaction reference from the payment confirmation --}}
    <div class="gcash-ref">
     <x-field label="Transaction reference no." name="reference_no" maxlength="30" autocomplete="off" placeholder="Reference no. from the card or bank confirmation" />
    </div>
   @endif
  </form>
  @endif
  <div class="details-actions">
   @if($invoice->nextStepCompletes())
    <button form="complete-order">Mark as {{ $next }}</button>
   @else
    <form method="POST" action="{{ route('online-orders.advance', $invoice) }}" class="inline">@csrf @method('PATCH')
     <button>Mark as {{ $next }}</button>
    </form>
   @endif
   @if($invoice->canBeCancelled())
    <form method="POST" action="{{ route('online-orders.cancel', $invoice) }}" class="inline"
          onsubmit="return confirm('Cancel order #{{ $invoice->invoice_id }}? The items go back into stock. This cannot be undone.')">@csrf @method('PATCH')
     <button class="danger">Cancel order</button>
    </form>
   @endif
  </div>
 @elseif($invoice->status === 'Pending')
  <p><small>This order is pending. The President can view it but cannot change records.</small></p>
 @else
  <p><small>This order is {{ $invoice->trackingStatus() }} and can no longer be changed.</small></p>
 @endif
</div>
@endsection

@push('head')
<style>
 .gcash-ref{max-width:320px;margin-top:1rem}
</style>
@endpush
