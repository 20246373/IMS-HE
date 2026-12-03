<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Payroll extends Model
{
    protected $table = 'payrolls';
    protected $primaryKey = 'payroll_id';
    public $timestamps = false;
    protected $guarded = [];

    protected $casts = ['period_start' => 'date', 'period_end' => 'date', 'processed_date' => 'datetime'];

    public function processor() { return $this->belongsTo(User::class, 'processed_by', 'user_id'); }
    public function payslips() { return $this->hasMany(Payslip::class, 'payroll_id', 'payroll_id'); }

    /** Human label for the payroll cutoff, derived from the paid period. */
    public function getCutoffLabelAttribute(): string
    {
        $start = $this->period_start;
        $end = $this->period_end;

        if (! $start || ! $end || ! $start->isSameMonth($end)) {
            return 'Custom period';
        }

        if ($start->day === 1 && $end->day === 15) {
            return '1st–15th cutoff';
        }

        if ($start->day === 16 && $end->day === $end->daysInMonth) {
            return '16th–End cutoff';
        }

        if ($start->day === 1 && $end->day === $end->daysInMonth) {
            return 'Whole month';
        }

        return 'Custom period';
    }
}
