@extends('layouts.app')
@section('title', 'Report a problem')
@section('heading')Report a problem &mdash; Order #{{ $invoice->invoice_id }}@endsection

@section('content')
@php $reportable = $invoice->items->filter(fn ($line) => $line->reportableQuantity() > 0); @endphp
<div class="card" style="max-width: 680px; margin: 0 auto;">
 @if($reportable->isEmpty())
  <p>Every item of this order already has a problem report. You can follow them on the receipt page.</p>
  <div class="actions"><a class="btn btn-alt" href="{{ route('customer.orders.show', $invoice) }}">Back to receipt</a></div>
 @else
  <p>Tell us what is wrong with the item and what you would like us to do. Staff will check your report and approve or reject it.</p>
  <form method="POST" action="{{ route('customer.issues.store', $invoice) }}" enctype="multipart/form-data" class="plain-labels">
   @csrf
   <div class="form-grid single">
    <div class="field">
     <label for="invoice_item_id" class="required">Item</label>
     <select id="invoice_item_id" name="invoice_item_id" required>
      @foreach($reportable as $line)
       <option value="{{ $line->invoice_item_id }}" data-max="{{ $line->reportableQuantity() }}" @selected((int) old('invoice_item_id') === $line->invoice_item_id)>
        {{ $line->product->product_name }} (up to {{ $line->reportableQuantity() }})
       </option>
      @endforeach
     </select>
     @error('invoice_item_id')<div class="field-error">{{ $message }}</div>@enderror
    </div>

    <x-field label="How many are affected?" name="quantity" type="number" :value="1" min="1" step="1" inputmode="numeric" />

    <div class="field">
     <label for="reason" class="required">What is wrong?</label>
     <select id="reason" name="reason" required>
      @foreach($reasons as $reason)
       <option value="{{ $reason }}" @selected(old('reason') === $reason)>{{ $reason }}</option>
      @endforeach
     </select>
     @error('reason')<div class="field-error">{{ $message }}</div>@enderror
    </div>

    <div class="field">
     <label for="description" class="required">Describe the problem</label>
     <textarea id="description" name="description" rows="3" maxlength="1000" required>{{ old('description') }}</textarea>
     @error('description')<div class="field-error">{{ $message }}</div>@enderror
    </div>

    <div class="field">
     <label for="photos" class="required">Photos as proof (up to {{ \App\Models\OrderIssue::MAX_PHOTOS }}, JPG, PNG or WebP, 5 MB each)</label>
     <input id="photos" type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple>
     <small>Required for a damaged item. Optional for the other reasons.</small>
     @error('photos')<div class="field-error">{{ $message }}</div>@enderror
     @error('photos.*')<div class="field-error">{{ $message }}</div>@enderror
    </div>

    <div class="field">
     <label for="resolution" class="required">What would you like?</label>
     <select id="resolution" name="resolution" required>
      @foreach($resolutions as $resolution)
       <option value="{{ $resolution }}" @selected(old('resolution') === $resolution)>
        {{ (new \App\Models\OrderIssue(['resolution' => $resolution]))->resolutionLabel() }}
       </option>
      @endforeach
     </select>
     @error('resolution')<div class="field-error">{{ $message }}</div>@enderror
    </div>
   </div>
   <div class="actions">
    <button type="submit">Send report</button>
    <a class="btn btn-alt" href="{{ route('customer.orders.show', $invoice) }}">Cancel</a>
   </div>
  </form>
 @endif
</div>
@endsection
