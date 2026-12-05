{{-- Order tracking timeline (online orders), like e-commerce apps: each step with the time it happened.
     Delivery: Placed > Confirmed > Packed > Out for delivery > Delivered
     Pickup:   Placed > Confirmed > Packed > Ready for pickup > Picked up
     Expects $invoice with statusUpdates loaded. Used on the customer's receipt page and the staff order page. --}}
@php
    $times = $invoice->statusUpdates->groupBy('status')->map(fn ($updates) => $updates->first()->created_at);
    $current = $invoice->trackingStatus();
    $cancelled = $current === 'Cancelled';
    $steps = $invoice->trackingSteps();
    $reached = $cancelled
        ? collect($steps)->filter(fn ($step) => $times->has($step))->values()->all()
        : array_slice($steps, 0, array_search($current, $steps, true) + 1);
    $shown = $cancelled ? [...$reached, 'Cancelled'] : $steps;
@endphp

@once
@push('head')
<style>
 .tracking{list-style:none;margin:0;padding:0;display:flex;gap:0}
 .tracking li{position:relative;flex:1;min-width:0;padding-top:1.9rem;text-align:center;font-size:.85rem;color:#6b7280}
 .tracking li::before{content:"";position:absolute;top:.45rem;left:50%;transform:translateX(-50%);width:.95rem;height:.95rem;border-radius:50%;background:#fff;border:2px solid #cbd5e1;z-index:1}
 .tracking li::after{content:"";position:absolute;top:.85rem;left:-50%;width:100%;height:2px;background:#cbd5e1}
 .tracking li:first-child::after{display:none}
 .tracking li.done{color:#1f2937}
 .tracking li.done::before{background:#1f3a5f;border-color:#1f3a5f}
 .tracking li.done::after{background:#1f3a5f}
 .tracking li.current strong{color:#1f3a5f}
 .tracking li.current::before{box-shadow:0 0 0 4px #1f3a5f26}
 .tracking li.cancelled{color:#b91c1c}
 .tracking li.cancelled::before{background:#b91c1c;border-color:#b91c1c}
 .tracking li.cancelled::after{background:#b91c1c}
 .tracking strong{display:block;font-weight:600;overflow-wrap:anywhere}
 .tracking small{display:block;margin-top:.15rem;font-size:.75rem;color:#6b7280}
 @media (max-width:600px){
  .tracking{flex-direction:column;gap:.9rem}
  .tracking li{padding:0 0 0 1.9rem;text-align:left}
  .tracking li::before{top:.15rem;left:.5rem;transform:none}
  .tracking li::after{top:-.9rem;left:.93rem;width:2px;height:calc(100% + .1rem)}
 }
</style>
@endpush
@endonce

<ol class="tracking" aria-label="Order tracking">
 @foreach($shown as $step)
  @php
      $isDone = in_array($step, $reached, true) || $step === 'Cancelled';
      $class = $step === 'Cancelled' ? 'cancelled' : ($isDone ? 'done'.($step === $current ? ' current' : '') : '');
  @endphp
  <li class="{{ $class }}" @if($step === $current) aria-current="step" @endif>
   <strong>{{ $step }}</strong>
   @if($times->has($step))<small>{{ $times[$step]->format('M d, g:i A') }}</small>@endif
  </li>
 @endforeach
</ol>
