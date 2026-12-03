@extends('layouts.app')
@section('title', 'Ledger')
@section('heading', 'Ledger')
@section('content')
<div class="card">
 <p class="text-muted">Ledger entries are created automatically when a sale is completed and when payroll is finalized.</p>
 <form method="GET" action="{{ route('ledger.index') }}" class="report-filter">
  <label>From <input type="date" name="start_date" value="{{ $startDate }}" required></label>
  <label>To <input type="date" name="end_date" value="{{ $endDate }}" required></label>
  <label>Type <select name="entry_type"><option value="">All types</option><option value="Income" @selected($type === 'Income')>Sales</option><option value="Expense" @selected($type === 'Expense')>Expense</option></select></label>
  <button type="submit">Apply filter</button>
 </form>
 <div class="report-summary">
  <div><strong>Sales</strong><span>{{ money($totals['Income']) }}</span></div>
  <div><strong>Expense</strong><span>{{ money($totals['Expense']) }}</span></div>
  <div><strong>Net</strong><span>{{ money($totals['Net']) }}</span></div>
 </div>
 <table>
  <thead><tr><th>Date</th><th>Type</th><th>Amount</th><th>Description</th><th>Reference</th><th>Recorded by</th>@unless(auth('web')->user()->hasRole(\App\Models\User::PRESIDENT))<th>Actions</th>@endunless</tr></thead>
  <tbody>
   @forelse($entries as $entry)
   <tr>
    <td>{{ $entry->entry_date->format('M d, Y') }}</td><td>{{ $entry->entry_type === 'Income' ? 'Sales' : $entry->entry_type }}</td><td>{{ money($entry->amount) }}</td>
    <td>{{ $entry->description }}</td><td>{{ $entry->reference_type ? $entry->reference_type.' #'.$entry->reference_id : '—' }}</td>
    <td>{{ $entry->recorder?->displayName() ?? 'System' }}</td>
    @unless(auth('web')->user()->hasRole(\App\Models\User::PRESIDENT))
     <td><form method="POST" action="{{ route('ledger.reverse', $entry) }}" class="inline">@csrf @method('POST')<button class="danger" onclick="return confirm('Reverse this entry?')">Reverse</button></form></td>
    @endunless
   </tr>
   @empty
   <tr><td colspan="{{ auth('web')->user()->hasRole(\App\Models\User::PRESIDENT) ? 6 : 7 }}">No ledger entries for this date range.</td></tr>
   @endforelse
  </tbody>
 </table>
 {{ $entries->links() }}
</div>
@endsection
