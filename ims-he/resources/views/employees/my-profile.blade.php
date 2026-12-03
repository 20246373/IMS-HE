@extends('layouts.app')
@section('title', 'My Employee Profile')
@section('heading', 'My Profile')
@section('content')
<div class="card">
 @include('employees._details', ['employee' => $employee])
</div>
@endsection
