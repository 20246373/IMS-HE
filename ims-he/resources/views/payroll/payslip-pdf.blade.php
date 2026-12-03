<!doctype html><html lang="en"><head><meta charset="utf-8"><style>
body{font-family:DejaVu Sans,sans-serif;font-size:10px;color:#222}h1{font-size:18px;margin-bottom:2px}h2{font-size:12px;margin:0 0 8px;font-weight:normal;color:#555}
table{width:100%;border-collapse:collapse;margin-top:10px}th,td{border-bottom:1px solid #ddd;padding:5px;text-align:left}.amount{text-align:right}
.total td{font-weight:bold;border-top:2px solid #333}
</style></head><body>
<h1>Payslip</h1>
<h2>{{ $payslip->employee->full_name }} · Payroll {{ $payroll->period_start->format('M d, Y') }} – {{ $payroll->period_end->format('M d, Y') }} · {{ $payroll->status }}</h2>
<table>
<tr><td>Days worked</td><td class="amount">{{ number_format((float) $payslip->days_worked, 2) }}</td></tr>
<tr><td>Overtime hours</td><td class="amount">{{ number_format((float) $payslip->overtime_hours, 2) }}</td></tr>
<tr><td>Gross pay</td><td class="amount">{{ money($payslip->gross_pay) }}</td></tr>
<tr><td>SSS</td><td class="amount">-{{ money($payslip->sss_deduction) }}</td></tr>
<tr><td>PhilHealth</td><td class="amount">-{{ money($payslip->philhealth_deduction) }}</td></tr>
<tr><td>Pag-IBIG</td><td class="amount">-{{ money($payslip->pagibig_deduction) }}</td></tr>
<tr><td>Withholding tax</td><td class="amount">-{{ money($payslip->tax_deduction) }}</td></tr>
<tr><td>Total deductions</td><td class="amount">-{{ money($payslip->total_deductions) }}</td></tr>
<tr class="total"><td>Net pay</td><td class="amount">{{ money($payslip->net_pay) }}</td></tr>
</table>
</body></html>
