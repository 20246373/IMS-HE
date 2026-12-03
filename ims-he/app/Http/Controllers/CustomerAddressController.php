<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\Invoice;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CustomerAddressController extends Controller
{
    public function index(Request $request): View
    {
        return view('customer.addresses', [
            'addresses' => $request->user('customer')->addresses()->orderByDesc('is_default')->orderBy('address_id')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'label' => ['nullable', 'string', 'max:50'],
            'address' => ['required', 'string', 'max:100'],
            'is_default' => ['sometimes', 'boolean'],
        ]);
        $customerId = (int) $request->user('customer')->customer_id;

        DB::transaction(function () use ($data, $customerId): void {
            $customer = Customer::whereKey($customerId)->lockForUpdate()->firstOrFail();
            $address = $customer->addresses()->create([
                'label' => $data['label'] ?? null,
                'address' => trim($data['address']),
                'is_default' => false,
            ]);

            if (($data['is_default'] ?? false) || ! $customer->addresses()->where('is_default', true)->exists()) {
                $this->makeDefault($customer, $address);
            }

            AuditLog::recordByCustomer('Created', 'customer_addresses', $address->address_id, $customerId);
        });

        return redirect()->route('customer.addresses.index')->with('status', 'Address saved.');
    }

    public function update(Request $request, CustomerAddress $address): RedirectResponse
    {
        $data = $request->validate([
            'label' => ['nullable', 'string', 'max:50'],
            'address' => ['required', 'string', 'max:100'],
            'is_default' => ['sometimes', 'boolean'],
        ]);
        $customerId = (int) $request->user('customer')->customer_id;

        DB::transaction(function () use ($data, $customerId, $address): void {
            $customer = Customer::whereKey($customerId)->lockForUpdate()->firstOrFail();
            $address = $customer->addresses()->whereKey($address->address_id)->lockForUpdate()->firstOrFail();
            $wasDefault = $address->is_default;
            $address->update([
                'label' => $data['label'] ?? null,
                'address' => trim($data['address']),
                'is_default' => false,
            ]);

            if (($data['is_default'] ?? false) || $wasDefault) {
                $replacement = ($data['is_default'] ?? false)
                    ? $address
                    : ($customer->addresses()->where('address_id', '!=', $address->address_id)->orderBy('address_id')->first() ?? $address);
                $this->makeDefault($customer, $replacement);
            } else {
                $this->syncLegacyAddress($customer);
            }

            AuditLog::recordByCustomer('Updated', 'customer_addresses', $address->address_id, $customerId);
        });

        return redirect()->route('customer.addresses.index')->with('status', 'Address updated.');
    }

    public function destroy(Request $request, CustomerAddress $address): RedirectResponse
    {
        $customerId = (int) $request->user('customer')->customer_id;

        DB::transaction(function () use ($customerId, $address): void {
            $customer = Customer::whereKey($customerId)->lockForUpdate()->firstOrFail();
            $address = $customer->addresses()->whereKey($address->address_id)->lockForUpdate()->firstOrFail();

            if (Invoice::where('delivery_address_id', $address->address_id)->exists()) {
                throw ValidationException::withMessages([
                    'address' => 'This address is used by an existing order and cannot be deleted.',
                ]);
            }

            $wasDefault = $address->is_default;
            $address->delete();

            if ($wasDefault) {
                $replacement = $customer->addresses()->orderBy('address_id')->first();
                if ($replacement) {
                    $this->makeDefault($customer, $replacement);
                } else {
                    $customer->update(['address' => null]);
                }
            } else {
                $this->syncLegacyAddress($customer);
            }

            AuditLog::recordByCustomer('Deleted', 'customer_addresses', $address->address_id, $customerId);
        });

        return redirect()->route('customer.addresses.index')->with('status', 'Address deleted.');
    }

    private function makeDefault(Customer $customer, CustomerAddress $address): void
    {
        $customer->addresses()->where('address_id', '!=', $address->address_id)->update(['is_default' => false]);
        $address->update(['is_default' => true]);
        $customer->update(['address' => $address->address]);
    }

    private function syncLegacyAddress(Customer $customer): void
    {
        $customer->update(['address' => $customer->defaultAddress()->value('address')]);
    }
}