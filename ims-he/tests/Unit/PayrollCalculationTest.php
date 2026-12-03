<?php

namespace Tests\Unit;

use App\Models\Attendance;
use App\Models\Employee;
use App\Services\PayrollService;
use Tests\TestCase;

class PayrollCalculationTest extends TestCase
{
    /**
     * Expected values use the statutory tables in config/payroll.php:
     * SSS 5% (PHP 250-1,750), PhilHealth 2.5% (PHP 250-2,500), Pag-IBIG 2% capped
     * at PHP 200, and the monthly BIR withholding table applied to gross pay net
     * of the three contributions.
     */
    public function test_calculate_matches_expected_deductions_for_six_salary_examples(): void
    {
        $service = app(PayrollService::class);

        $examples = [
            // No attendance: everything is zero.
            ['rate' => 600, 'days' => 0, 'overtime' => 0,
                'gross' => 0.0, 'sss' => 0.0, 'philhealth' => 0.0, 'pagibig' => 0.0, 'tax' => 0.0, 'net' => 0.0],
            // 20 days at PHP 600: gross PHP 12,000.
            ['rate' => 600, 'days' => 20, 'overtime' => 0,
                'gross' => 12000.0, 'sss' => 600.00, 'philhealth' => 300.00, 'pagibig' => 200.00, 'tax' => 0.0, 'net' => 10900.00],
            // 5 days + 10 OT hours at PHP 600: gross PHP 3,937.50; SSS/PhilHealth hit their floors.
            ['rate' => 600, 'days' => 5, 'overtime' => 10,
                'gross' => 3937.50, 'sss' => 250.00, 'philhealth' => 250.00, 'pagibig' => 78.75, 'tax' => 0.0, 'net' => 3358.75],
            // 22 days at PHP 1,000: gross PHP 22,000; taxable PHP 20,150 stays under the first bracket.
            ['rate' => 1000, 'days' => 22, 'overtime' => 0,
                'gross' => 22000.0, 'sss' => 1100.00, 'philhealth' => 550.00, 'pagibig' => 200.00, 'tax' => 0.0, 'net' => 20150.00],
            // 23 days at PHP 1,000: gross PHP 23,000; taxable PHP 21,075 -> 15% over PHP 20,833.
            ['rate' => 1000, 'days' => 23, 'overtime' => 0,
                'gross' => 23000.0, 'sss' => 1150.00, 'philhealth' => 575.00, 'pagibig' => 200.00, 'tax' => 36.30, 'net' => 21038.70],
            // 22 days at PHP 2,000: gross PHP 44,000; SSS hits its ceiling, taxable PHP 40,950 -> 20% bracket.
            ['rate' => 2000, 'days' => 22, 'overtime' => 0,
                'gross' => 44000.0, 'sss' => 1750.00, 'philhealth' => 1100.00, 'pagibig' => 200.00, 'tax' => 3398.40, 'net' => 37551.60],
        ];

        foreach ($examples as $example) {
            $employee = new Employee(['daily_rate' => $example['rate']]);
            $attendance = collect($example['days'] > 0 ? range(1, $example['days']) : [])
                ->map(fn (int $day): Attendance => new Attendance([
                    'overtime_hours' => $example['overtime'] / $example['days'],
                ]));

            $values = $service->calculate($employee, $attendance);

            $this->assertSame((float) $example['days'], $values['days_worked'], "days for gross {$example['gross']}");
            $this->assertSame((float) $example['overtime'], $values['overtime_hours'], "overtime for gross {$example['gross']}");
            $this->assertSame($example['gross'], $values['gross_pay'], "gross for rate {$example['rate']}");
            $this->assertSame($example['sss'], $values['sss_deduction'], "SSS for gross {$example['gross']}");
            $this->assertSame($example['philhealth'], $values['philhealth_deduction'], "PhilHealth for gross {$example['gross']}");
            $this->assertSame($example['pagibig'], $values['pagibig_deduction'], "Pag-IBIG for gross {$example['gross']}");
            $this->assertSame($example['tax'], $values['tax_deduction'], "tax for gross {$example['gross']}");
            $this->assertSame($example['net'], $values['net_pay'], "net for gross {$example['gross']}");
            $this->assertSame(
                round($example['gross'] - $example['sss'] - $example['philhealth'] - $example['pagibig'] - $example['tax'], 2),
                $values['net_pay'],
            );
        }
    }
}
