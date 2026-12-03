@extends('layouts.app')
@section('title', 'Account settings')
@section('heading', 'Account settings')
@section('content')
<div class="card">
 <h2>Change your password</h2>
 <p>Update the password for your own employee account.</p>
 <form method="POST" action="{{ route('account.password.update') }}" class="plain-labels">
  @csrf
  @method('PATCH')
  <div class="form-grid single">
   <x-password label="Current password" name="current_password" autocomplete="current-password" autofocus />
   <x-password label="New password" hint="Must be at least 8 characters." minlength="8" maxlength="72" autocomplete="new-password" />
   <x-password label="Confirm new password" name="password_confirmation" autocomplete="new-password" />
  </div>
  <div class="actions"><button>Change password</button></div>
 </form>
</div>
@endsection
