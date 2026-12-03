@extends('layouts.app')
@section('title','Sign in')
@section('content')
<div class="card auth">
 <h2>Welcome back</h2>
 <p class="auth-sub">Sign in to IMS-HE with your email and password.</p>
 <form method="POST" action="{{ route('login.submit') }}">@csrf
  <div class="form-grid">
   <x-field label="Email" name="login" type="email" value="{{ old('login') }}" maxlength="100" autocomplete="email" autofocus :inline-error="false" />
   <x-password id="login-password" autocomplete="current-password" :inline-error="false" />
  </div>
  <p><button>Sign in</button></p>
 </form>

 {{-- Only shown after an unverified customer tries to log in. --}}
 @if(session('unverified_email'))
  <form method="POST" action="{{ route('customer.verification.resend') }}">@csrf
   <input type="hidden" name="email" value="{{ session('unverified_email') }}">
   <p><button class="btn-alt">Resend verification email</button></p>
  </form>
 @endif

 @if(session('dev_verification_url'))
  <p><small>Local dev only: <a href="{{ session('dev_verification_url') }}">open the verification link</a></small></p>
 @endif

 <div class="auth-links">
  <a href="{{ route('password.forgot') }}">Forgot your password?</a>
  <span>Don't have an account? <a href="{{ route('register') }}">Sign up</a></span>
 </div>
</div>
@endsection