@extends('layouts.app')
@section('title','Returns & refunds')
@section('heading','Returns & Refunds')
@section('content')
<div class="card">
 <form method="GET" action="{{ route('order-issues.index') }}" class="filter-bar">
  <label for="status-select">Status</label>
  <select name="status" id="status-select" aria-label="Filter by status">
   <option value="All">All statuses</option>
   @foreach($statuses as $s)
    <option value="{{ $s }}" @selected($status === $s)>{{ $s }}</option>
   @endforeach
  </select>
  <button type="submit">Filter</button>
 </form>

 @if($issues->isEmpty())
  <p>No problem reports{{ $status !== 'All' ? ' with status '.$status : '' }}.</p>
 @else
  <table class="cart-table">
   <tr><th>Report</th><th>Date</th><th>Order</th><th>Customer</th><th>Item</th><th>Problem</th><th>Asked for</th><th>Status</th><th></th></tr>
   @foreach($issues as $issue)
    <tr>
     <td>#{{ $issue->issue_id }}</td>
     <td>{{ $issue->created_at->format('M d, Y') }}</td>
     <td><a href="{{ route('online-orders.show', $issue->invoice_id) }}">#{{ $issue->invoice_id }}</a></td>
     <td>{{ $issue->customer ? (trim($issue->customer->first_name.' '.$issue->customer->last_name) ?: $issue->customer->email) : 'Deleted account' }}</td>
     <td>{{ $issue->item->product->product_name }} &times; {{ $issue->quantity }}</td>
     <td>{{ $issue->reason }}</td>
     <td>{{ $issue->resolution }}</td>
     <td>@include('orders._issue-status', ['status' => $issue->status])</td>
     <td><a class="btn btn-alt" href="{{ route('order-issues.show', $issue) }}">Open</a></td>
    </tr>
   @endforeach
  </table>
  {{ $issues->links() }}
 @endif
</div>
@endsection
