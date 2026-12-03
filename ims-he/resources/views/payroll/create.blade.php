@extends('layouts.app')
@section('title', 'Run payroll')
@section('heading', 'Run Payroll')
@section('content')
<div class="card">
 <form method="POST" action="{{ route('payrolls.store') }}">
  @csrf
  <div class="form-grid">
   <x-field label="Cutoff month" name="month" type="month" value="{{ $month }}" />
   <x-select label="Cutoff period" name="cutoff">
    <option value="first" @selected(old('cutoff', $cutoff) === 'first')>1st–15th (first cutoff)</option>
    <option value="second" @selected(old('cutoff', $cutoff) === 'second')>16th–end of month (second cutoff)</option>
   </x-select>
  </div>
  <p class="text-muted">The first cutoff pays the 1st through the 15th. The second cutoff pays the 16th through the last day of the month. Only attendance with a time-out on those days is included.</p>
  <button type="submit">Create draft</button>
  <a class="btn btn-alt" href="{{ route('payrolls.index') }}">Cancel</a>
 </form>
</div>
@endsection
