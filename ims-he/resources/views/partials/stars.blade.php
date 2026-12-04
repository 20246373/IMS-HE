{{-- Read-only star rating: pass $rating (0 to 5). --}}
<span class="stars" role="img" aria-label="{{ number_format((float) $rating, 1) }} out of 5 stars">@for($i = 1; $i <= 5; $i++)<span class="{{ $i <= round((float) $rating) ? 'on' : '' }}">★</span>@endfor</span>
