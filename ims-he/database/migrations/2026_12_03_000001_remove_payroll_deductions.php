<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Payroll no longer withholds SSS, PhilHealth, Pag-IBIG or tax contributions,
 * so the related deduction columns are removed. Net pay equals gross pay.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('payrolls', 'total_deductions')) {
            Schema::table('payrolls', function (Blueprint $table) {
                $table->dropColumn('total_deductions');
            });
        }

        $payslipColumns = [
            'sss_deduction',
            'philhealth_deduction',
            'pagibig_deduction',
            'tax_deduction',
            'other_deductions',
            'total_deductions',
        ];

        foreach ($payslipColumns as $column) {
            if (Schema::hasColumn('payslips', $column)) {
                Schema::table('payslips', function (Blueprint $table) use ($column) {
                    $table->dropColumn($column);
                });
            }
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('payrolls', 'total_deductions')) {
            Schema::table('payrolls', function (Blueprint $table) {
                $table->decimal('total_deductions', 12, 2)->default(0);
            });
        }

        $payslipColumns = [
            'sss_deduction' => ['decimal', 10, 2],
            'philhealth_deduction' => ['decimal', 10, 2],
            'pagibig_deduction' => ['decimal', 10, 2],
            'tax_deduction' => ['decimal', 10, 2],
            'other_deductions' => ['decimal', 10, 2],
            'total_deductions' => ['decimal', 10, 2],
        ];

        foreach ($payslipColumns as $column => [$type, $precision, $scale]) {
            if (! Schema::hasColumn('payslips', $column)) {
                Schema::table('payslips', function (Blueprint $table) use ($column, $type, $precision, $scale) {
                    $table->{$type}($column, $precision, $scale)->default(0);
                });
            }
        }
    }
};
