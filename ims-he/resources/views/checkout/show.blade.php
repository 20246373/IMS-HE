@extends('layouts.app')
@section('title','Checkout')
@section('heading', 'Checkout')

@section('content')
<div class="grid-checkout">
    {{-- Left: Customer Details & Form --}}
    <div>
        @if($warnings)
            <x-alert type="warning" title="Your cart was updated">
                <ul>@foreach($warnings as $w)<li>{{ $w }}</li>@endforeach</ul>
            </x-alert>
        @endif

        @if ($errors->any())
            <div style="background: #fee2e2; border: 1px solid #fca5a5; padding: 1rem; border-radius: 8px; margin-bottom: 1.5rem; color: #991b1b;">
                <strong>Please resolve the following errors:</strong>
                <ul style="margin: 0.5rem 0 0 1.25rem; padding: 0;">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="POST" action="{{ route('customer.checkout.store') }}">
            @csrf

            {{-- How the order reaches the customer: Pickup (default) or Delivery --}}
            <div class="checkout-card">
                <h3 style="margin-top:0; border-bottom: 1px solid #e5e7eb; padding-bottom: 0.75rem;">1. How will you get your order?</h3>
                <div class="fulfillment-options" style="display: flex; gap: 1rem; flex-wrap: wrap; margin-top: 1rem;">
                    @foreach($fulfillmentOptions as $option)
                        <label style="display: flex; align-items: center; gap: 0.6rem; padding: 0.85rem 1.15rem; border: 1.5px solid #d1d5db; border-radius: 8px; cursor: pointer; background: #fff;">
                            <input type="radio" name="fulfillment" value="{{ $option }}" @checked(old('fulfillment', 'Pickup') === $option)>
                            <span style="font-size: 0.95rem; font-weight: 600; color: #111827;">{{ $option === 'Pickup' ? 'Pick up at store' : 'Delivery' }}</span>
                        </label>
                    @endforeach
                </div>
                <p style="font-size: 0.85rem; color: #6b7280; margin: 0.75rem 0 0;" data-show-for="Pickup">Our store team will contact you when your order is ready to pick up.</p>
                <p style="font-size: 0.85rem; color: #6b7280; margin: 0.75rem 0 0;" data-show-for="Delivery">Our store team will contact you to arrange the delivery. A delivery fee applies (see your order summary).</p>

                {{-- Pickup day and time: only shown (and only sent) for Pickup --}}
                <div data-show-for="Pickup" style="margin-top: 1rem;">
                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem;">
                        <div class="field">
                            <label for="pickup_date" class="required">Pickup day</label>
                            <select id="pickup_date" name="pickup_date" required>
                                @foreach($pickupDates as $value => $label)
                                    <option value="{{ $value }}" @selected(old('pickup_date', array_key_first($pickupDates)) === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                            @error('pickup_date')<div class="field-error">{{ $message }}</div>@enderror
                        </div>
                        <div class="field">
                            <label for="pickup_time" class="required">Pickup time</label>
                            <select id="pickup_time" name="pickup_time" required>
                                @foreach($pickupSlots as $value => $label)
                                    <option value="{{ $value }}" @selected(old('pickup_time', '10:00') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                            @error('pickup_time')<div class="field-error">{{ $message }}</div>@enderror
                        </div>
                    </div>
                    <p style="font-size: 0.8rem; color: #6b7280; margin: 0.25rem 0 0;">Same-day pickup needs at least {{ config('checkout.pickup.lead_hours') }} hours' notice.</p>
                </div>
                @error('fulfillment')
                    <p style="color: #dc2626; font-size: 0.85rem; margin-top: 0.5rem;">{{ $message }}</p>
                @enderror
            </div>

            {{-- Contact details (only the ones missing from the profile are asked for) --}}
            <div class="checkout-card">
                <h3 style="margin-top:0; border-bottom: 1px solid #e5e7eb; padding-bottom: 0.75rem;">2. Your Details</h3>
                @php($askDetails = $missing)

                @if($askDetails)
                    <p><small style="color: #6b7280;">Please complete your details so our store team can contact you.</small></p>
                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 1rem; margin-top: 1rem;">
                        @if(in_array('first_name', $missing))
                            <x-field label="First name" name="first_name" :value="old('first_name')" maxlength="50" autocomplete="given-name" />
                        @endif
                        @if(in_array('last_name', $missing))
                            <x-field label="Last name" name="last_name" :value="old('last_name')" maxlength="50" autocomplete="family-name" />
                        @endif
                        @if(in_array('contact_number', $missing))
                            <x-field label="Contact Number" name="contact_number" :value="old('contact_number')" maxlength="14" autocomplete="tel" />
                        @endif
                    </div>
                @endif

                @if(count($askDetails) < 3)
                    <p style="font-size: 0.95rem; color: #374151; line-height: 1.6; margin-top: 0.5rem;">
                        @unless(in_array('first_name', $missing) || in_array('last_name', $missing))<strong>Name:</strong> {{ $customer->first_name }} {{ $customer->last_name }}<br>@endunless
                        @unless(in_array('contact_number', $missing))<strong>Contact:</strong> {{ $customer->contact_number }}@endunless
                    </p>
                @endif

                {{-- Delivery address: choose a saved address or enter a new one. --}}
                <div data-show-for="Delivery" style="margin-top: 1rem;">
                    <label for="address_id" style="font-weight:600;display:block;margin-bottom:.35rem;">Delivery address</label>
                    <select id="address_id" name="address_id">
                        <option value="" @selected(old('address_id', $defaultAddressId) === null)>Enter a new address or choose a saved address</option>
                        @foreach($addresses as $address)
                            <option value="{{ $address->address_id }}" @selected((string) old('address_id', $defaultAddressId) === (string) $address->address_id)>
                                {{ $address->label ? $address->label.' - ' : '' }}{{ $address->address }}{{ $address->is_default ? ' (Default)' : '' }}
                            </option>
                        @endforeach
                    </select>
                    @error('address_id')<p class="field-error">{{ $message }}</p>@enderror
                    <div id="new-delivery-address" style="margin-top:.75rem;">
                        <x-address-picker uid="checkout" :use-old="true" />
                    </div>
                </div>
            </div>

            {{-- Payment Options (Populated from CheckoutService::PAYMENT_METHODS) --}}
            <div class="checkout-card">
                <h3 style="margin-top:0; border-bottom: 1px solid #e5e7eb; padding-bottom: 0.75rem;">3. Payment Method</h3>
                
                <div style="display: flex; gap: 1rem; flex-wrap: wrap; margin-top: 1rem;">
                    @foreach($methods as $key => $label)
                        <label style="display: flex; align-items: center; gap: 0.6rem; padding: 0.85rem 1.15rem; border: 1.5px solid #d1d5db; border-radius: 8px; cursor: pointer; background: #fff;">
                            <input type="radio" name="payment_method" value="{{ is_int($key) ? $label : $key }}" {{ (old('payment_method') == (is_int($key) ? $label : $key) || $loop->first) ? 'checked' : '' }}>
                            <span style="font-size: 0.95rem; font-weight: 600; color: #111827;">{{ $label }}</span>
                        </label>
                    @endforeach
                </div>
                <p data-method-hint="Cash" style="font-size: 0.85rem; color: #6b7280; margin: 0.75rem 0 0;">Pay in cash when you pick up or receive your order.</p>
                @foreach(['GCash', 'Credit/Debit Card', 'Online Banking'] as $online)
                    <p data-method-hint="{{ $online }}" hidden style="font-size: 0.85rem; color: #6b7280; margin: 0.75rem 0 0;">
                        No online payment is taken on this page. Pay by {{ $online }} as the store team instructs; they will record your transaction reference number when they confirm your order.
                    </p>
                @endforeach
                @error('payment_method')
                    <p style="color: #dc2626; font-size: 0.85rem; margin-top: 0.5rem;">{{ $message }}</p>
                @enderror
            </div>

            <button type="submit" class="btn-primary" id="place-order" style="width: 100%; padding: 0.85rem; font-size: 1.05rem; font-weight: 700; margin-top: 0.5rem;">
                Place Order Now
            </button>
        </form>
    </div>

    {{-- Right: Order Summary --}}
    <div>
        <div class="checkout-summary-box">
            <div style="display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid #e5e7eb; padding-bottom: 0.75rem;">
                <h3 style="margin:0; font-size: 1.1rem;">Order Items</h3>
                <a href="{{ route('customer.cart.index') }}" style="font-size: 0.8rem; color: #1f3a5f; font-weight: 600;">Edit Cart</a>
            </div>

            <table class="cart-table-modern" style="margin-bottom: 1rem;">
                <tbody>
                    @foreach($items as $item)
                        @php($p = $item->product)
                        <tr>
                            <td style="padding: 0.6rem 0;">
                                <strong style="font-size: 0.9rem; color: #111827;">{{ $p->product_name }}</strong>
                                <div style="font-size: 0.75rem; color: #6b7280;">Qty: {{ $item->quantity }} × {{ money($p->unit_price) }}</div>
                            </td>
                            <td style="text-align: right; font-weight: 600; font-size: 0.9rem; padding: 0.6rem 0; white-space: nowrap;">
                                {{ money($item->quantity * $p->unit_price) }}
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            <div style="display: flex; justify-content: space-between; margin: 0.5rem 0; font-size: 0.9rem;">
                <span style="color: #4b5563;">Items subtotal</span>
                <strong style="color: #111827;">{{ money($total) }}</strong>
            </div>
            <div data-show-for="Delivery" style="display: flex; justify-content: space-between; margin: 0.5rem 0; font-size: 0.9rem;">
                <span style="color: #4b5563;">Delivery fee</span>
                <strong style="color: #111827;">{{ money($deliveryFee) }}</strong>
            </div>
            <div data-show-for="Pickup" style="display: flex; justify-content: space-between; margin: 0.5rem 0; font-size: 0.9rem;">
                <span style="color: #4b5563;">Pickup</span>
                <strong style="color: #059669;">No delivery fee</strong>
            </div>

            <div style="border-top: 2px dashed #e5e7eb; padding-top: 0.75rem; margin-top: 0.5rem; display: flex; justify-content: space-between; align-items: center;">
                <span style="font-weight: 700; font-size: 1rem;">Total Amount</span>
                <span id="checkout-total" style="font-size: 1.3rem; font-weight: 800; color: #1f3a5f;">{{ money($total) }}</span>
            </div>
            <p style="font-size: 0.8rem; color: #6b7280; margin: 0.5rem 0 0; text-align: right;">
                Includes {{ \App\Support\Vat::percent() }}% VAT of <span id="checkout-vat">{{ money(\App\Support\Vat::includedIn((float) $total)) }}</span>
            </p>
        </div>
    </div>
</div>

{{-- "Are you sure?" step: opened by the Place Order button, filled in from the form the customer just completed --}}
<dialog id="confirm-order" class="modal-dialog" onclick="if (event.target === this) this.close()">
    <h3 tabindex="-1" autofocus>Confirm your order</h3>
    <p style="font-size: 0.9rem; color: #4b5563; margin: 0 0 0.75rem;">Please check the details below before placing your order.</p>
    <dl style="margin: 0; font-size: 0.9rem; display: grid; grid-template-columns: auto 1fr; gap: 0.4rem 1rem;">
        <dt style="color: #6b7280;">Items</dt><dd style="margin: 0; text-align: right;">{{ $items->sum('quantity') }} item(s)</dd>
        <dt style="color: #6b7280;">Order type</dt><dd id="confirm-fulfillment" style="margin: 0; text-align: right;"></dd>
        <dt style="color: #6b7280;" id="confirm-where-label"></dt><dd id="confirm-where" style="margin: 0; text-align: right;"></dd>
        <dt style="color: #6b7280;">Payment</dt><dd id="confirm-payment" style="margin: 0; text-align: right;"></dd>
        <dt style="color: #111827; font-weight: 700;">Total</dt><dd id="confirm-total" style="margin: 0; text-align: right; font-weight: 800; color: #1f3a5f;"></dd>
    </dl>
    <div style="display: flex; gap: 0.75rem; justify-content: flex-end; margin-top: 1.25rem;">
        <button type="button" class="btn-primary" id="confirm-back" style="background: #ffffff; color: #1f3a5f; border: 1px solid #1f3a5f;">Go back</button>
        <button type="button" class="btn-primary" id="confirm-place">Yes, place order</button>
    </div>
</dialog>
@endsection
@push('scripts')
<script>
 // Pickup / Delivery: show only the parts for the chosen option. Hidden inputs are disabled so they are not sent,
 // which means the address is only required (and only saved) for Delivery and the pickup time only for Pickup.
 // The order total follows the choice: the delivery fee is added only for Delivery.
 (function () {
  var itemsTotal = {{ json_encode((float) $total) }}, deliveryFee = {{ json_encode((float) $deliveryFee) }}, vatRate = {{ json_encode(\App\Support\Vat::rate()) }};
  var peso = function (n) { return '₱' + Number(n).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };
  var form = document.querySelector('form[action="{{ route('customer.checkout.store') }}"]');
  var radios = document.querySelectorAll('input[name=fulfillment]');
  var addressSelect = document.getElementById('address_id');
  var newAddress = document.getElementById('new-delivery-address');
  var placeButton = document.getElementById('place-order');
  var dialog = document.getElementById('confirm-order');

  function chosen() { return (document.querySelector('input[name=fulfillment]:checked') || {}).value; }
  function currentTotal() { return itemsTotal + (chosen() === 'Delivery' ? deliveryFee : 0); }
  function apply() {
   var choice = chosen();
   document.querySelectorAll('[data-show-for]').forEach(function (el) {
    var show = el.dataset.showFor === choice;
    el.hidden = !show;
    el.querySelectorAll('input, select, textarea').forEach(function (input) { input.disabled = !show; });
   });
   if (addressSelect && newAddress) {
    var useNewAddress = addressSelect.value === '';
    newAddress.hidden = !useNewAddress;
    newAddress.querySelectorAll('input, select').forEach(function (input) { input.disabled = choice !== 'Delivery' || !useNewAddress; });
   }
   var total = currentTotal();
   document.getElementById('checkout-total').textContent = peso(total);
   document.getElementById('checkout-vat').textContent = peso(Math.round(total * vatRate / (1 + vatRate) * 100) / 100);
  }
  radios.forEach(function (r) { r.addEventListener('change', apply); });
  if (addressSelect) addressSelect.addEventListener('change', apply);
  apply();

  // Only the hint for the chosen payment method is shown.
  function applyMethod() {
   var method = (document.querySelector('input[name=payment_method]:checked') || {}).value;
   document.querySelectorAll('[data-method-hint]').forEach(function (el) { el.hidden = el.dataset.methodHint !== method; });
  }
  document.querySelectorAll('input[name=payment_method]').forEach(function (r) { r.addEventListener('change', applyMethod); });
  applyMethod();

  // Place Order opens the confirmation first; the order is only sent when the customer confirms.
  function selectedText(id) { var select = document.getElementById(id); return select.options[select.selectedIndex].text; }
  form.addEventListener('submit', function (e) {
   if (form.dataset.confirmed) return;
   e.preventDefault();
   if (!form.reportValidity()) return;
   var delivery = chosen() === 'Delivery';
   document.getElementById('confirm-fulfillment').textContent = delivery ? 'Delivery' : 'Pick up at store';
   document.getElementById('confirm-where-label').textContent = delivery ? 'Deliver to' : 'Pickup';
   var address = addressSelect && addressSelect.value
    ? addressSelect.options[addressSelect.selectedIndex].text
    : [
       (form.querySelector('input[name=street]') || {}).value,
       'Brgy. ' + (form.querySelector('select[name=barangay]') || {}).value,
       (form.querySelector('select[name=city]') || {}).value,
       (form.querySelector('select[name=province]') || {}).value
      ].join(', ');
   document.getElementById('confirm-where').textContent = delivery
    ? address
    : selectedText('pickup_date') + ', ' + selectedText('pickup_time');
   document.getElementById('confirm-payment').textContent = (document.querySelector('input[name=payment_method]:checked') || {}).value;
   document.getElementById('confirm-total').textContent = peso(currentTotal()) + (delivery ? ' (incl. delivery fee)' : '');
   dialog.showModal();
  });
  document.getElementById('confirm-back').addEventListener('click', function () { dialog.close(); });
  document.getElementById('confirm-place').addEventListener('click', function () {
   this.disabled = true;                       // one click only: no double orders
   form.dataset.confirmed = '1';
   form.submit();
  });
 })();
</script>
@endpush