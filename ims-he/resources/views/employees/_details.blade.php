<dl class="details">
 <div><dt>Name</dt><dd>{{ $employee->full_name }}</dd></div>
 <div><dt>Email</dt><dd>{{ $employee->user?->email ?: '—' }}</dd></div>
 <div><dt>Phone number</dt><dd>{{ $employee->phone_number ?: '—' }}</dd></div>
 <div><dt>Emergency contact number</dt><dd>{{ $employee->emergency_contact_number ?: '—' }}</dd></div>
 <div><dt>Address</dt><dd>{{ $employee->address ?: '—' }}</dd></div>
 <div><dt>Position</dt><dd>{{ $employee->position }}</dd></div>
 <div><dt>Daily rate</dt><dd>{{ money($employee->daily_rate) }}</dd></div>
 <div><dt>SSS number</dt><dd>{{ $employee->sss_no ?: '—' }}</dd></div>
 <div><dt>PhilHealth number</dt><dd>{{ $employee->philhealth_no ?: '—' }}</dd></div>
 <div><dt>Pag-IBIG number</dt><dd>{{ $employee->pagibig_no ?: '—' }}</dd></div>
 <div><dt>TIN</dt><dd>{{ $employee->tin_no ?: '—' }}</dd></div>
 <div><dt>Date hired</dt><dd>{{ $employee->date_hired ? \Illuminate\Support\Carbon::parse($employee->date_hired)->format('M d, Y') : '—' }}</dd></div>
 <div><dt>Status</dt><dd>{{ $employee->status }}</dd></div>
</dl>
