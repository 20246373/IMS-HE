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

    {{-- One list: every saved address is a compact card; Edit opens its form, Delete removes it. --}}
    @forelse($addresses as $address)
        <div class="checkout-card">
            <div style="display:flex;justify-content:space-between;align-items:center;gap:1rem;margin-bottom:.5rem;">
                <h2 style="margin:0;font-size:1.05rem;">{{ $address->label ?: 'Address '.$loop->iteration }}</h2>
                @if($address->is_default)<span class="status status-completed">Default</span>@endif
            </div>
            <p style="margin:0 0 .75rem;">{{ $address->address }}</p>

            <details @if(old('_form') === 'edit-'.$address->address_id) open @endif>
                <summary class="btn" style="display:inline-block;cursor:pointer;">Edit</summary>
                <form method="POST" action="{{ route('customer.addresses.update', $address) }}" style="margin-top:.75rem;">
                    @csrf @method('PUT')
                    <input type="hidden" name="_form" value="edit-{{ $address->address_id }}">
                    <div class="form-grid">
                        <x-field label="Label" name="label" maxlength="50" :value="$address->label" :required="false" placeholder="Home, work" />
                    </div>
                    {{-- Older saved addresses have no barangay yet: the old text is shown as the street so it can be re-saved properly. --}}
                    <x-address-picker :uid="'edit-'.$address->address_id" :values="[
                        'street' => $address->street ?? $address->address,
                        'region' => $address->region, 'province' => $address->province,
                        'city' => $address->city, 'barangay' => $address->barangay,
                    ]" />
                    <label style="display:flex;align-items:center;gap:.5rem;margin:.75rem 0 1rem;">
                        <input type="checkbox" name="is_default" value="1" @checked($address->is_default)>
                        Make this my default address
                    </label>
                    <button type="submit" class="btn-primary">Save changes</button>
                </form>
            </details>

            <form method="POST" action="{{ route('customer.addresses.destroy', $address) }}" style="margin-top:.5rem;" onsubmit="return confirm('Delete this saved address?')">
                @csrf @method('DELETE')
                <button type="submit" class="danger">Delete</button>
            </form>
        </div>
    @empty
        <p>No saved addresses yet. Add your first one below.</p>
    @endforelse

    {{-- Add as many addresses as you like: each save adds another card to the list above. --}}
    <div class="checkout-card">
        <details @if(old('_form') === 'add' || $addresses->isEmpty()) open @endif>
            <summary style="cursor:pointer;font-weight:600;font-size:1.05rem;">+ Add new address</summary>
            <form method="POST" action="{{ route('customer.addresses.store') }}" style="margin-top:.75rem;">
                @csrf
                <input type="hidden" name="_form" value="add">
                <div class="form-grid">
                    <x-field label="Label" name="label" maxlength="50" :required="false" placeholder="Home, work" />
                </div>
                <x-address-picker uid="add" :use-old="true" />
                <label style="display:flex;align-items:center;gap:.5rem;margin:.75rem 0 1rem;">
                    <input type="checkbox" name="is_default" value="1" @checked(old('is_default'))>
                    Make this my default address
                </label>
                <button type="submit" class="btn-primary">Save address</button>
            </form>
        </details>
    </div>

    <p><a href="{{ route('customer.account') }}">Back to My Account</a></p>
</div>
@endsection