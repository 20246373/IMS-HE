{{-- Order status badge: Pending (amber), Completed (green), Cancelled (red). Used by customer and staff order pages.
     Pass $label to show the tracking step instead (e.g. "Packed" on a Pending order); the color still follows $status. --}}
<span class="status status-{{ strtolower($status) }}">{{ $label ?? $status }}</span>
