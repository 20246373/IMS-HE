@extends('layouts.app')
@section('title', 'Edit my details')
@section('heading', 'Edit my details')
@section('content')
<div class="card">
 <form method="POST" action="{{ route('employee.profile.update') }}">
  @csrf
  @method('PATCH')
  <x-field label="Phone number" name="phone_number" type="tel" value="{{ $employee->phone_number }}" maxlength="13" placeholder="09XXXXXXXXX or +639XXXXXXXXX" autocomplete="tel" />
  <x-field label="Emergency contact number" name="emergency_contact_number" type="tel" value="{{ $employee->emergency_contact_number }}" maxlength="13" placeholder="09XXXXXXXXX or +639XXXXXXXXX" autocomplete="off" />
  <label class="required" for="address">Address</label>
  <textarea id="address" name="address" rows="2" maxlength="255" required>{{ old('address', $employee->address) }}</textarea>
  @error('address')<div class="field-error">{{ $message }}</div>@enderror
  <div class="actions">
   <button type="submit">Save changes</button>
   <a class="btn btn-alt" href="{{ route('employee.profile') }}">Cancel</a>
  </div>
 </form>
</div>
@endsection