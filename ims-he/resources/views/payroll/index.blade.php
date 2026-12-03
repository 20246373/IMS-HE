@extends('layouts.app')
@section('title', 'Payroll')
@section('heading', 'Payroll')
@section('page-actions')
 @unless(auth('web')->user()->hasRole(\App\Models\User::PRESIDENT))
  <a class="btn" href="{{ route('payrolls.create') }}">Run payroll</a>
 @endunless
@endsection
@section('content')
<div class="card">
 <table>
  <thead><tr><th>Period</th><th>Cutoff</th><th>Status</th><th>Gross</th><th>Net</th><th>Actions</th></tr></thead>
  <tbody>
   @forelse($payrolls as $payroll)
    <tr>
     <td>{{ $payroll->period_start->format('M d, Y') }} – {{ $payroll->period_end->format('M d, Y') }}</td>
     <td>{{ $payroll->cutoff_label }}</td>
     <td>{{ $payroll->status }}</td>
     <td>{{ money($payroll->total_gross) }}</td>
     <td>{{ money($payroll->total_net) }}</td>
     <td class="actions">
      <a class="btn" href="{{ route('payrolls.show', $payroll) }}">Open</a>
      <a class="btn btn-alt" href="{{ route('payrolls.payslips', $payroll) }}">Payslips</a>
     </td>
    </tr>
   @empty
    <tr><td colspan="6">No payrolls found.</td></tr>
   @endforelse
  </tbody>
 </table>
 {{ $payrolls->links() }}
</div>
@endsection
