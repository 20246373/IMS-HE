@extends('layouts.app')
@section('title', 'Payslip - '.$payslip->employee->full_name)
@section('heading', 'Payslip')
@section('page-actions')
 <button type="button" onclick="window.print()">Print payslip</button>
 <a class="btn btn-alt" href="{{ route('payrolls.show', $payroll) }}">Back to payroll</a>
@endsection
@section('content')
@include('payroll._payslip', compact('payroll', 'payslip'))
@endsection
