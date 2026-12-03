@extends('layouts.app')
@section('title', 'Saved Addresses')
@section('heading', 'Saved Addresses')

@section('content')
<div style="max-width: 760px; margin: 0 auto; display: flex; flex-direction: column; gap: 1rem;">
    @if(session('status'))
        <x-alert type="success" title="Saved">{{ session('status') }}</x-alert>
    @endif
    @if($errors->any())
        <div class="alert alert-error" role="alert">
            <ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <div class="checkout-card">
        <h2 style="margin-top:0;">Add an address</h2>
        <form method="POST" action="{{ route('customer.addresses.store') }}">
            @csrf
            <div class="form-grid">
                <x-field label="Label" name="label" maxlength="50" :required="false" placeholder="Home, work" />
                <x-field label="Delivery address" name="address" maxlength="100" :required="false" autocomplete="street-address" />
            </div>
            <label style="display:flex;align-items:center;gap:.5rem;margin:.75rem 0 1rem;">
                <input type="checkbox" name="is_default" value="1" @checked(old('is_default'))>
                Make this my default address
            </label>
            <button type="submit" class="btn-primary">Add address</button>
        </form>
    </div>

    @forelse($addresses as $address)
        <div class="checkout-card">
            <div style="display:flex;justify-content:space-between;align-items:center;gap:1rem;margin-bottom:.75rem;">
                <h2 style="margin:0;font-size:1.05rem;">{{ $address->label ?: 'Delivery address' }}</h2>
                @if($address->is_default)<span class="status status-completed">Default</span>@endif
            </div>
            <form method="POST" action="{{ route('customer.addresses.update', $address) }}">
                @csrf @method('PUT')
                <div class="form-grid">
                    <x-field label="Label" name="label" maxlength="50" :value="$address->label" :required="false" />
                    <x-field label="Delivery address" name="address" maxlength="100" :value="$address->address" autocomplete="street-address" />
                </div>
                <label style="display:flex;align-items:center;gap:.5rem;margin:.75rem 0 1rem;">
                    <input type="checkbox" name="is_default" value="1" @checked(old('is_default', $address->is_default))>
                    Make this my default address
                </label>
                <button type="submit" class="btn-primary">Save address</button>
            </form>
            <form method="POST" action="{{ route('customer.addresses.destroy', $address) }}" style="margin-top:.5rem;" onsubmit="return confirm('Delete this saved address?')">
                @csrf @method('DELETE')
                <button type="submit" class="danger">Delete address</button>
            </form>
        </div>
    @empty
        <p>No saved addresses yet.</p>
    @endforelse

    <p><a href="{{ route('customer.account') }}">Back to My Account</a></p>
</div>
@endsection