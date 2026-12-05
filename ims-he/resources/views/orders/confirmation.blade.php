@extends('layouts.app')
@section('title', 'Order Placed')
@section('heading', 'Order Confirmation')

@section('content')
<div style="max-width: 680px; margin: 0 auto;">
    
    {{-- Success Alert Banner --}}
    <x-alert type="success" title="Order Successfully Placed!">
        Thank you! Your order <strong>#{{ $invoice->invoice_id }}</strong> has been received and is being processed.
    </x-alert>

    {{-- Order Summary Card --}}
    <div class="checkout-card" style="margin-top: 1.5rem;">
        <div style="display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid #e5e7eb; padding-bottom: 0.85rem; margin-bottom: 1rem;">
            <h3 style="margin: 0; font-size: 1.15rem; color: #111827;">Order Summary</h3>
            <span style="font-size: 0.85rem; color: #6b7280;">Date: {{ $invoice->invoice_date->format('M d, Y') }}</span>
        </div>

        <table class="cart-table-modern" style="margin-bottom: 1.25rem;">
            <tbody>
                <tr>
                    <td style="color: #4b5563; font-weight: 500;">Order Reference</td>
                    <td style="text-align: right; font-weight: 700; color: #111827;">#{{ $invoice->invoice_id }}</td>
                </tr>
                <tr>
                    <td style="color: #4b5563; font-weight: 500;">Status</td>
                    <td style="text-align: right;">
                        @include('orders._status', ['status' => $invoice->status, 'label' => $invoice->trackingStatus()])
                    </td>
                </tr>
                <tr>
                    <td style="color: #4b5563; font-weight: 500;">Total Quantity</td>
                    <td style="text-align: right; font-weight: 600; color: #111827;">{{ $invoice->items->sum('quantity') }} item(s)</td>
                </tr>
                <tr>
                    <td style="color: #4b5563; font-weight: 500;">Payment Method</td>
                    <td style="text-align: right; font-weight: 600; color: #111827;">{{ $invoice->payment?->payment_method ?? 'Cash' }}</td>
                </tr>
                @if($invoice->payment?->reference_no)
                    <tr>
                        <td style="color: #4b5563; font-weight: 500;">{{ $invoice->payment->payment_method === 'GCash' ? 'GCash Ref. No.' : 'Ref. No.' }}</td>
                        <td style="text-align: right; font-weight: 600; color: #111827;">{{ $invoice->payment->reference_no }}</td>
                    </tr>
                @endif
                <tr>
                    <td style="color: #4b5563; font-weight: 500;">Pickup or Delivery</td>
                    <td style="text-align: right; font-weight: 600; color: #111827;">{{ $invoice->fulfillmentLabel() }}</td>
                </tr>
                @if($invoice->pickup_at)
                    <tr>
                        <td style="color: #4b5563; font-weight: 500;">Pickup Schedule</td>
                        <td style="text-align: right; font-weight: 600; color: #111827;">{{ $invoice->pickup_at->format('M d, Y \\a\\t g:i A') }}</td>
                    </tr>
                @endif
                @if((float) $invoice->delivery_fee > 0)
                    <tr>
                        <td style="color: #4b5563; font-weight: 500;">Items Subtotal</td>
                        <td style="text-align: right; font-weight: 600; color: #111827;">{{ money($invoice->itemsSubtotal()) }}</td>
                    </tr>
                    <tr>
                        <td style="color: #4b5563; font-weight: 500;">Delivery Fee</td>
                        <td style="text-align: right; font-weight: 600; color: #111827;">{{ money($invoice->delivery_fee) }}</td>
                    </tr>
                @endif
                <tr style="border-top: 2px dashed #e5e7eb;">
                    <td style="font-size: 1rem; font-weight: 700; color: #111827; padding-top: 0.85rem;">Grand Total</td>
                    <td style="text-align: right; font-size: 1.25rem; font-weight: 800; color: #1f3a5f; padding-top: 0.85rem;">
                        {{ money($invoice->total_amount) }}
                    </td>
                </tr>
                <tr>
                    <td style="font-size: 0.85rem; color: #6b7280; border-bottom: 0;">Includes {{ \App\Support\Vat::percent() }}% VAT</td>
                    <td style="text-align: right; font-size: 0.85rem; color: #6b7280; border-bottom: 0;">{{ money($invoice->vatAmount()) }}</td>
                </tr>
            </tbody>
        </table>
    </div>

    {{-- Next steps: depends on Pickup or Delivery --}}
    <div class="checkout-card">
        <h3 style="margin-top: 0; border-bottom: 1px solid #e5e7eb; padding-bottom: 0.75rem; font-size: 1.1rem; color: #111827;">
            What Happens Next?
        </h3>
        @if($invoice->isDelivery())
            <p style="font-size: 0.95rem; color: #374151; line-height: 1.6; margin-top: 0.75rem;">
                Our store team will contact you at <strong style="color: #111827;">{{ $invoice->customer->contact_number }}</strong> to confirm your order and arrange the delivery to:
            </p>
            <div style="background: #f9fafb; border: 1px solid #e5e7eb; border-radius: 8px; padding: 0.85rem 1rem; font-size: 0.9rem; color: #1f2937; margin: 0.75rem 0 1.25rem 0;">
                <strong>Delivery Address:</strong> {{ $invoice->delivery_address ?: $invoice->customer->address }}
            </div>
        @else
            <p style="font-size: 0.95rem; color: #374151; line-height: 1.6; margin: 0.75rem 0 1.25rem;">
                We will prepare your order for pickup at the store{!! $invoice->pickup_at ? ' on <strong style="color: #111827;">'.e($invoice->pickup_at->format('M d, Y \\a\\t g:i A')).'</strong>' : '' !!}. Our store team will contact you at <strong style="color: #111827;">{{ $invoice->customer->contact_number }}</strong> when it is ready. Please bring your order number <strong style="color: #111827;">#{{ $invoice->invoice_id }}</strong>.
            </p>
        @endif

        {{-- Action Buttons --}}
        <div style="display: flex; gap: 0.75rem; flex-wrap: wrap; margin-top: 1rem;">
            <a class="btn-primary" href="{{ route('customer.orders.show', $invoice) }}" style="flex: 1; text-align: center; min-width: 140px;">
                View Receipt
            </a>
            <a class="btn-primary" href="{{ route('customer.orders.index') }}" style="flex: 1; text-align: center; background: #4b5563; min-width: 140px;">
                My Orders
            </a>
            <a class="btn-primary" href="{{ route('catalog.index') }}" style="flex: 1; text-align: center; background: #ffffff; color: #1f3a5f; border: 1px solid #1f3a5f; min-width: 140px;">
                Continue Shopping
            </a>
        </div>
    </div>

</div>

@if(session('order_placed'))
    {{-- Shown once, right after checkout (flashed by CheckoutController::store) --}}
    <x-modal id="order-placed" title="Order placed!">
        <p style="margin: 0 0 0.75rem; font-size: 0.95rem; color: #374151; line-height: 1.6;">
            Thank you! Your order <strong>#{{ $invoice->invoice_id }}</strong> for <strong>{{ money($invoice->total_amount) }}</strong> has been received.
            @if($invoice->pickup_at)
                Pick it up on <strong>{{ $invoice->pickup_at->format('M d, Y \\a\\t g:i A') }}</strong>.
            @elseif($invoice->isDelivery())
                The store team will contact you to arrange the delivery.
            @endif
        </p>
        <div style="display: flex; gap: 0.75rem; justify-content: flex-end; margin-top: 1rem;">
            <a class="btn-primary" href="{{ route('customer.orders.show', $invoice) }}" style="background: #ffffff; color: #1f3a5f; border: 1px solid #1f3a5f;">View receipt</a>
            <button type="button" class="btn-primary" onclick="document.getElementById('order-placed').close()">OK</button>
        </div>
    </x-modal>
    @push('scripts')
    <script>document.getElementById('order-placed').showModal();</script>
    @endpush
@endif
@endsection
