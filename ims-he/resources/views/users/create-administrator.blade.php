@extends('layouts.app')
@section('title', 'Register administrator')
@section('heading', 'Register Administrator')
@section('content')
<div class="card">
 <p>Administrator access is assigned automatically. Use an email address; employee sign-in does not support usernames.</p>
 <form method="POST" action="{{ route('users.administrators.store') }}" class="plain-labels">
  @csrf
  <div class="form-grid">
   <x-field label="Full name" name="full_name" maxlength="101" autocomplete="name" />
   <x-field label="Email" name="email" type="email" maxlength="100" autocomplete="email" />
   <x-password label="Password" hint="Must be at least 8 characters." minlength="8" maxlength="72" autocomplete="new-password" />
   <x-password label="Confirm password" name="password_confirmation" autocomplete="new-password" />
  </div>
  <div class="actions">
   <button type="submit">Register administrator</button>
   <a class="btn btn-alt" href="{{ route('users.index') }}">Cancel</a>
  </div>
 </form>
</div>
@endsection
