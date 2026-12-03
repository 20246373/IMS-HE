@extends('layouts.app')
@section('title', 'Payslips - '.$payroll->period_start->format('M d, Y'))
@section('heading', 'Payslips')
@section('page-actions')
 <button type="button" onclick="window.print()">Print all payslips</button>
 <a class="btn btn-alt" href="{{ route('payrolls.show', $payroll) }}">Back to payroll</a>
@endsection
@section('content')
<div class="card no-print">
 <p style="margin:0"><strong>{{ $payroll->payslips->count() }}</strong> payslip(s) for {{ $payroll->period_start->format('M d, Y') }} – {{ $payroll->period_end->format('M d, Y') }} · {{ $payroll->cutoff_label }}. Use “Print all payslips” to print one payslip per employee.</p>
</div>
@forelse($payroll->payslips as $payslip)
 @include('payroll._payslip', ['payroll' => $payroll, 'payslip' => $payslip])
@empty
 <div class="card">This payroll has no payslips yet.</div>
@endforelse
@endsection
