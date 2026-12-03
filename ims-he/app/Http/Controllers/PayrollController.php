<?php

namespace App\Http\Controllers;

use App\Models\Payroll;
use App\Models\Payslip;
use App\Services\PayrollService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class PayrollController extends Controller
{
    public function index(): View
    {
        return view('payroll.index', [
            'payrolls' => Payroll::with('processor')->orderByDesc('period_end')->orderByDesc('payroll_id')->paginate(20),
        ]);
    }

    public function create(): View
    {
        return view('payroll.create', [
            'month' => now()->format('Y-m'),
            'cutoff' => now()->day > 15 ? 'second' : 'first',
        ]);
    }

    public function store(Request $request, PayrollService $payrolls): RedirectResponse
    {
        $data = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
            'cutoff' => ['required', 'in:first,second'],
        ]);

        $month = Carbon::createFromFormat('Y-m', $data['month'])->startOfMonth();

        if ($data['cutoff'] === 'first') {
            $start = $month->copy();
            $end = $month->copy()->day(15);
        } else {
            $start = $month->copy()->day(16);
            $end = $month->copy()->endOfMonth();
        }

        $payroll = $payrolls->run($start, $end, $request->user());

        return redirect()->route('payrolls.show', $payroll)
            ->with('status', "Draft payroll created for the {$payroll->cutoff_label}.");
    }

    public function show(Payroll $payroll): View
    {
        $payroll->load('payslips.employee', 'processor');

        return view('payroll.show', compact('payroll'));
    }

    public function payslips(Payroll $payroll): View
    {
        $payroll->load('payslips.employee');

        return view('payroll.payslips', compact('payroll'));
    }

    public function payslip(Payroll $payroll, Payslip $payslip): View
    {
        if ($payslip->payroll_id !== $payroll->payroll_id) {
            abort(404);
        }

        $payslip->load('employee');

        return view('payroll.payslip', compact('payroll', 'payslip'));
    }

    public function download(Payroll $payroll): Response
    {
        $payroll->load('payslips.employee', 'processor');

        return Pdf::loadView('payroll.pdf', compact('payroll'))
            ->download("payroll-{$payroll->period_start->toDateString()}-to-{$payroll->period_end->toDateString()}.pdf");
    }

    public function finalize(Payroll $payroll, PayrollService $payrolls): RedirectResponse
    {
        $payrolls->finalize($payroll);

        return back()->with('status', 'Payroll finalized.');
    }

    public function destroy(Payroll $payroll, PayrollService $payrolls): RedirectResponse
    {
        $payrolls->deleteDraft($payroll);

        return redirect()->route('payrolls.index')->with('status', 'Draft payroll deleted.');
    }
}
