@extends('layouts.app')
@section('title', 'Add Review')
@section('heading')Add Review &mdash; Order #{{ $invoice->invoice_id }}@endsection

@section('content')
@php
 $reviewed = $invoice->reviews->keyBy('product_id');
 $pending = $invoice->items->reject(fn ($line) => $reviewed->has($line->product_id))->count();
@endphp
<div class="checkout-card" style="max-width: 680px; margin: 0 auto; background: #fff;">

    @if($errors->has('review'))
        <div role="alert" style="background: #fee2e2; border: 1px solid #fca5a5; padding: .75rem 1rem; border-radius: 8px; color: #991b1b; margin-bottom: 1rem;">
            {{ $errors->first('review') }}
        </div>
    @endif

    <p style="margin: 0 0 1rem 0; color: #4b5563; font-size: .9rem;">
        @if($pending > 0)
            Rate each item you received and, if you like, add a comment and photos. Each item can be reviewed once.
        @else
            You have reviewed every item of this order. Thank you!
        @endif
    </p>

    @foreach($invoice->items as $line)
        @php
            $review = $reviewed->get($line->product_id);
            $isThis = (int) old('product_id') === (int) $line->product_id;
        @endphp
        <div style="padding: 1rem 0; border-top: 1px solid #f1f5f9;">
            <strong style="color: #111827;">{{ $line->product->product_name }}</strong>
            @if($line->product->brand)<span style="font-size: .8rem; color: #6b7280;"> &middot; {{ $line->product->brand }}</span>@endif

            @if($review)
                <div style="margin-top: .35rem;">@include('partials.stars', ['rating' => $review->rating])</div>
                @if($review->comment)<p style="margin: .25rem 0 0 0; color: #374151;">{!! nl2br(e($review->comment)) !!}</p>@endif
                @if($review->photos->isNotEmpty())
                    <div style="display: flex; flex-wrap: wrap; gap: .5rem; margin-top: .5rem;">
                        @foreach($review->photos as $photo)
                            <a href="{{ $photo->url() }}" target="_blank" rel="noopener">
                                <img src="{{ $photo->url() }}" alt="Review photo {{ $loop->iteration }}" style="width: 84px; height: 84px; object-fit: cover; border: 1px solid #dde2e8; border-radius: 8px;">
                            </a>
                        @endforeach
                    </div>
                @endif
                <div style="margin-top: .35rem; font-size: .8rem; color: #6b7280;">Reviewed on {{ $review->created_at->format('M d, Y') }}</div>
            @else
                <form method="POST" action="{{ route('customer.reviews.store', $invoice) }}" enctype="multipart/form-data" style="margin-top: .35rem;">
                    @csrf
                    <input type="hidden" name="product_id" value="{{ $line->product_id }}">

                    <div class="star-input" role="radiogroup" aria-label="Rating for {{ $line->product->product_name }}">
                        @for($star = 5; $star >= 1; $star--)
                            <input type="radio" id="rating-{{ $line->product_id }}-{{ $star }}" name="rating" value="{{ $star }}" required @checked($isThis && (int) old('rating') === $star)>
                            <label for="rating-{{ $line->product_id }}-{{ $star }}" title="{{ $star }} star{{ $star > 1 ? 's' : '' }}">★</label>
                        @endfor
                    </div>
                    @if($isThis)
                        @error('rating')<div class="field-error">{{ $message }}</div>@enderror
                    @endif

                    <textarea name="comment" rows="3" maxlength="1000" placeholder="Add a comment (optional)" style="width: 100%; box-sizing: border-box;">{{ $isThis ? old('comment') : '' }}</textarea>
                    @if($isThis)
                        @error('comment')<div class="field-error">{{ $message }}</div>@enderror
                    @endif

                    <div style="margin: .35rem 0 .5rem 0;">
                        @include('partials.image-picker', ['id' => 'review-photos-'.$line->product_id, 'max' => \App\Models\ProductReview::MAX_PHOTOS, 'showErrors' => $isThis])
                    </div>

                    <button type="submit" class="btn-primary" style="padding: .45rem 1rem; font-size: .9rem;">Submit review</button>
                </form>
            @endif
        </div>
    @endforeach

    <div style="display: flex; gap: .75rem; margin-top: .5rem; padding-top: 1rem; border-top: 1px solid #e5e7eb;">
        <a class="btn-primary" href="{{ route('customer.orders.index') }}" style="flex: 1; text-align: center; background: #4b5563;">Back to My Orders</a>
    </div>
</div>
@endsection
