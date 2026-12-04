{{-- Status badge of a problem report: Pending (amber), Approved (green), Rejected (red). --}}
<span class="status status-{{ strtolower($status) }}">{{ $status }}</span>
