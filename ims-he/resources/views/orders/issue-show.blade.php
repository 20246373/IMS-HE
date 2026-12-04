@extends('layouts.app')
@section('title', 'Problem report #'.$issue->issue_id)
@section('heading')Problem Report #{{ $issue->issue_id }} @include('orders._issue-status', ['status' => $issue->status])@endsection

@section('content')
<div class="card" style="max-width: 680px; margin: 0 auto;">
 <dl class="details">
  <div><dt>Order</dt><dd><a href="{{ route('customer.orders.show', $issue->invoice) }}">#{{ $issue->invoice_id }}</a></dd></div>
  <div><dt>Item</dt><dd>{{ $issue->item->product->product_name }} &times; {{ $issue->quantity }}</dd></div>
  <div><dt>Problem</dt><dd>{{ $issue->reason }}</dd></div>
  <div><dt>What you wrote</dt><dd>{!! nl2br(e($issue->description)) !!}</dd></div>
  <div><dt>What you asked for</dt><dd>{{ $issue->resolutionLabel() }}</dd></div>
  <div><dt>Sent on</dt><dd>{{ $issue->created_at->format('M d, Y g:i A') }}</dd></div>
  @if($issue->status === 'Approved' && $issue->refund_amount !== null)<div><dt>Refund amount</dt><dd><strong>{{ money($issue->refund_amount) }}</strong></dd></div>@endif
  @if(! $issue->isPending())<div><dt>Answered on</dt><dd>{{ $issue->handled_at?->format('M d, Y g:i A') }}</dd></div>@endif
  @if($issue->staff_note)<div><dt>Note from the store</dt><dd>{!! nl2br(e($issue->staff_note)) !!}</dd></div>@endif
 </dl>

 @if($issue->photos->isNotEmpty())
  <h3>Your photos</h3>
  <div class="proof-photos">
   @foreach($issue->photos as $photo)
    <a href="{{ route('customer.issues.photo', [$issue, $photo]) }}" target="_blank" rel="noopener">
     <img src="{{ route('customer.issues.photo', [$issue, $photo]) }}" alt="Proof photo {{ $loop->iteration }}">
    </a>
   @endforeach
  </div>
 @endif

 @if($issue->isPending())
  <p><small>The store has not answered yet. We will update this page when they do.</small></p>
 @elseif($issue->status === 'Approved' && $issue->resolution === 'Replacement')
  <p><small>Approved. The store will arrange your free replacement.</small></p>
 @elseif($issue->status === 'Approved')
  <p><small>Approved. The store will contact you about the {{ $issue->resolution === 'Return' ? 'return and refund' : 'refund' }}.</small></p>
 @endif

 <div class="actions"><a class="btn btn-alt" href="{{ route('customer.orders.show', $issue->invoice) }}">Back to receipt</a></div>
</div>
@endsection
