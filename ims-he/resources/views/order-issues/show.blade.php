@extends('layouts.app')
@section('title','Problem report #'.$issue->issue_id)
@section('heading')Problem Report #{{ $issue->issue_id }} @include('orders._issue-status', ['status' => $issue->status])@endsection
@section('content')
<div class="card">
 <div class="details-layout">
  <dl class="details">
   <div><dt>Order</dt><dd><a href="{{ route('online-orders.show', $issue->invoice_id) }}">#{{ $issue->invoice_id }}</a></dd></div>
   <div><dt>Reported on</dt><dd>{{ $issue->created_at->format('M d, Y g:i A') }}</dd></div>
   <div><dt>Item</dt><dd>{{ $issue->item->product->product_name }} &times; {{ $issue->quantity }} (unit price {{ money($issue->item->price) }})</dd></div>
   <div><dt>Problem</dt><dd>{{ $issue->reason }}</dd></div>
   <div><dt>Customer's description</dt><dd>{!! nl2br(e($issue->description)) !!}</dd></div>
   <div><dt>Customer asks for</dt><dd><strong>{{ $issue->resolutionLabel() }}</strong></dd></div>
   @if($issue->status === 'Approved' && $issue->refund_amount !== null)<div><dt>Refund recorded</dt><dd><strong>{{ money($issue->refund_amount) }}</strong></dd></div>@endif
   @if(! $issue->isPending())
    <div><dt>Answered by</dt><dd>{{ $issue->handler?->displayName() ?? 'Deleted account' }} on {{ $issue->handled_at?->format('M d, Y g:i A') }}</dd></div>
   @endif
   @if($issue->staff_note)<div><dt>Staff note</dt><dd>{!! nl2br(e($issue->staff_note)) !!}</dd></div>@endif
  </dl>
  <section class="details-aside">
   <h3>Customer</h3>
   @if($issue->customer)
    <p><strong>{{ trim($issue->customer->first_name.' '.$issue->customer->last_name) ?: $issue->customer->email }}</strong><br>
    {{ $issue->customer->email }}<br>{{ $issue->customer->contact_number }}</p>
   @else
    <p>Deleted account</p>
   @endif
  </section>
 </div>

 <h3>Photo proof</h3>
 @if($issue->photos->isEmpty())
  <p><small>The customer did not attach photos.</small></p>
 @else
  <div class="proof-photos">
   @foreach($issue->photos as $photo)
    <a href="{{ route('order-issues.photo', [$issue, $photo]) }}" target="_blank" rel="noopener">
     <img src="{{ route('order-issues.photo', [$issue, $photo]) }}" alt="Proof photo {{ $loop->iteration }}">
    </a>
   @endforeach
  </div>
 @endif

 @if($issue->isPending() && ! auth('web')->user()->hasRole(\App\Models\User::PRESIDENT))
  <p><small>
   @if($issue->resolution === 'Replacement')
    Approving sends the replacement out of stock ({{ $issue->quantity }} &times; {{ $issue->item->product->product_name }}).
   @elseif($issue->resolution === 'Return' && $issue->reason !== 'Damaged item')
    Approving records a refund of {{ money((float) $issue->item->price * $issue->quantity) }} in the ledger and puts the returned item back into stock.
   @elseif($issue->resolution === 'Return')
    Approving records a refund of {{ money((float) $issue->item->price * $issue->quantity) }} in the ledger. The item is damaged, so it does not go back into stock.
   @else
    Approving records a refund of {{ money((float) $issue->item->price * $issue->quantity) }} in the ledger. The item is not returned.
   @endif
  </small></p>
  <div class="details-actions" style="align-items: flex-start;">
   <form method="POST" action="{{ route('order-issues.approve', $issue) }}">@csrf @method('PATCH')
    <x-field label="Note to the customer (optional)" name="staff_note" :required="false" maxlength="500" id="approve_note" />
    <button>Approve</button>
   </form>
   <form method="POST" action="{{ route('order-issues.reject', $issue) }}">@csrf @method('PATCH')
    <x-field label="Reason for rejecting" name="reject_reason" maxlength="500" id="reject_note" />
    <button class="danger">Reject</button>
   </form>
  </div>
 @elseif($issue->isPending())
  <p><small>This report is pending. The President can view it but cannot change records.</small></p>
 @else
  <p><small>This report is {{ $issue->status }} and can no longer be changed.</small></p>
 @endif
</div>
@endsection
