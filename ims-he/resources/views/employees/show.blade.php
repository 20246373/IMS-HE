@extends('layouts.app')
@section('title', 'Employee profile')
@section('heading', 'Employee Profile')
@section('page-actions')
 @unless(auth('web')->user()->hasRole(\App\Models\User::PRESIDENT))
  <a class="btn" href="{{ route('employees.edit', $employee) }}">Edit profile</a>
 @endunless
@endsection
@section('content')
<div class="card">
 @include('employees._details', ['employee' => $employee])
</div>
@endsection
