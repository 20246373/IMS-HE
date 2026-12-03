@once
@push('head')
<style>
 .payslip{background:#fff;border:1px solid #dfe5ec;border-radius:12px;padding:1.5rem 1.7rem;max-width:720px;margin:0 auto 1.25rem;color:#1f2937;box-shadow:0 1px 2px #0f1f330a}
 .payslip-head{display:flex;justify-content:space-between;align-items:flex-start;gap:1rem;border-bottom:2px solid #1f3a5f;padding-bottom:.85rem;margin-bottom:1rem}
 .payslip-head strong{display:block;font-size:1.1rem;color:#1f3a5f;letter-spacing:.01em}
 .payslip-head small{display:block;margin-top:.15rem;color:#6b7280;font-size:.78rem}
 .payslip-head .payslip-title{text-align:right}
 .payslip-head .payslip-title strong{font-size:1.15rem;text-transform:uppercase;letter-spacing:.12em}
 .payslip-head .payslip-title span{display:inline-block;margin-top:.25rem;padding:.1rem .5rem;border-radius:999px;background:#eef3fa;color:#1f3a5f;font-size:.72rem;font-weight:700;text-transform:uppercase;letter-spacing:.06em}
 .payslip-meta{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:.6rem 1.5rem;margin-bottom:1rem;font-size:.88rem}
 .payslip-meta span{display:block;color:#6b7280;font-size:.72rem;text-transform:uppercase;letter-spacing:.06em}
 .payslip-meta strong{display:block;margin-top:.1rem;font-weight:600;color:#111827;overflow-wrap:anywhere}
 .payslip-table{width:100%;border-collapse:collapse;font-size:.9rem}
 .payslip-table th,.payslip-table td{padding:.5rem .35rem;border-bottom:1px solid #e8edf3;text-align:left}
 .payslip-table th{width:60%;color:#4b5563;font-weight:500}
 .payslip-table td{text-align:right;font-variant-numeric:tabular-nums}
 .payslip-table .payslip-net th,.payslip-table .payslip-net td{border-bottom:0;border-top:2px solid #1f3a5f;color:#1f3a5f;font-weight:800;font-size:1rem;padding-top:.65rem}
 .payslip-sign{display:flex;justify-content:space-between;gap:2rem;margin-top:2rem;font-size:.8rem;color:#4b5563}
 .payslip-sign div{flex:1;border-top:1px solid #9ca3af;padding-top:.35rem;text-align:center}
 @media (max-width:520px){.payslip{padding:1.1rem}.payslip-meta{grid-template-columns:1fr}.payslip-sign{flex-direction:column;gap:.9rem}}
 @media print{
  nav,.no-print,.page-head,[role=alert]{display:none!important}
  body{background:#fff!important}
  body.staff-layout main{width:auto!important;max-width:none!important;margin:0!important;padding:0!important}
  .payslip{border:0!important;border-radius:0!important;box-shadow:none!important;max-width:none!important;margin:0!important;padding:0!important}
  .payslip + .payslip{page-break-before:always}
 }
</style>
@endpush
@endonce

<article class="payslip">
 <div class="payslip-head">
  <div>
   <strong>Ibay Enterprises Corporation</strong>
   <small>Hardware &amp; Building Supplies</small>
  </div>
  <div class="payslip-title">
   <strong>Payslip</strong>
   <span>{{ $payroll->status }}</span>
  </div>
 </div>
 <div class="payslip-meta">
  <div><span>Employee</span><strong>{{ $payslip->employee->full_name }}</strong></div>
  <div><span>Position</span><strong>{{ $payslip->employee->position }}</strong></div>
  <div><span>Payroll period</span><strong>{{ $payroll->period_start->format('M d, Y') }} – {{ $payroll->period_end->format('M d, Y') }}</strong></div>
  <div><span>Cutoff</span><strong>{{ $payroll->cutoff_label }}</strong></div>
 </div>
 <table class="payslip-table">
  <tbody>
   <tr><th>Days worked</th><td>{{ number_format((float) $payslip->days_worked, 2) }}</td></tr>
   <tr><th>Daily rate</th><td>{{ money($payslip->employee->daily_rate) }}</td></tr>
   <tr><th>Overtime hours</th><td>{{ number_format((float) $payslip->overtime_hours, 2) }}</td></tr>
   <tr><th>Gross pay</th><td>{{ money($payslip->gross_pay) }}</td></tr>
   <tr class="payslip-net"><th>Net pay</th><td>{{ money($payslip->net_pay) }}</td></tr>
  </tbody>
 </table>
 <div class="payslip-sign">
  <div>Received by</div>
  <div>Date</div>
 </div>
</article>
