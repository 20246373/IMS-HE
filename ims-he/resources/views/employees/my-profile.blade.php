@extends('layouts.app')
@section('title', 'My Employee Profile')
@section('heading', 'My Profile')
@section('content')
<div class="card">
 @include('employees._details', ['employee' => $employee])
 <div class="actions"><a class="btn" href="{{ route('employee.profile.edit') }}">Edit my details</a></div>
</div>
@endsection
