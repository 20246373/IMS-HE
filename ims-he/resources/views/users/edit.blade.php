@extends('layouts.app')
@section('title','Edit account')
@section('heading'){{ $user->displayName() }}@endsection
@section('content')
<div class="card">
 <h3>Account details</h3>
 <form method="POST" action="{{ route('users.update', $user) }}" class="plain-labels">@csrf @method('PUT')
  @include('users._fields')
  <div class="actions"><button>Save</button> <a class="btn danger" href="{{ route('users.index') }}">Cancel</a></div>
 </form>
</div>
@endsection
