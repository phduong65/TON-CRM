<?php

namespace App\Http\Controllers;

use App\Http\Requests\Payroll\PayrollItemRequest;
use App\Http\Requests\Payroll\PayrollOverrideRequest;
use App\Models\PayrollLine;
use App\Services\Hr\HrAccess;
use App\Services\Hr\Payroll\Exceptions\MissingPayrollParameter;
use App\Services\Hr\Payroll\PayrollPeriodService;
use Illuminate\Http\Request;

class PayrollLinesController extends Controller
{
    /** JSON cho modal chi tiết dòng lương. */
    public function show(Request $request, PayrollLine $line, HrAccess $access)
    {
        $line->load(['period', 'items', 'overrides']);
        abort_unless($access->manages($request->user(), (int) $line->period->branch_id, 'view-payroll'), 403);
        $money = fn (string $c) => $line->money($c);

        return response()->json([
            'id' => $line->id, 'employee' => ['code' => $line->employee_code, 'name' => $line->employee_name, 'team' => $line->team_name, 'position' => $line->position_title],
            'editable' => $line->period->isOpen() && $access->manages($request->user(), (int) $line->period->branch_id, 'calculate-payroll'),
            'days' => collect(['standard_days', 'worked_days', 'holiday_worked_days', 'paid_leave_days', 'holiday_days', 'unpaid_leave_days', 'insurance_leave_days', 'paid_days'])->mapWithKeys(fn ($c) => [$c => (string) $line->{$c}])->all(),
            'hours' => collect(['worked_hours', 'ot_hours_normal', 'ot_hours_rest', 'ot_hours_holiday', 'night_hours'])->mapWithKeys(fn ($c) => [$c => (string) $line->{$c}])->all(),
            'money' => collect(PayrollLine::MONEY_COLUMNS)->mapWithKeys(fn ($c) => [$c => $money($c)])->all(),
            'items' => $line->items->map(fn ($i) => ['code' => $i->code, 'name' => $i->name, 'group' => $i->group, 'amount' => $i->money(), 'auto_amount' => $i->auto_amount !== null ? $i->money('auto_amount') : null,
                'taxable' => $i->money('taxable_amount'), 'exempt' => $i->money('exempt_amount'), 'is_manual' => $i->is_manual, 'note' => $i->note])->values(),
            'overrides' => $line->overrides->map(fn ($o) => ['field' => $o->field, 'label' => PayrollLine::OVERRIDABLE[$o->field] ?? $o->field, 'auto' => $o->auto_value, 'manual' => $o->manual_value, 'reason' => $o->reason])->values(),
            'warnings' => collect($line->warnings ?? [])->map(fn ($w) => PayrollLine::warningLabel($w))->values(),
            'insurance_skip_reason' => $line->insurance_skip_reason, 'insurance_breakdown' => $line->insurance_breakdown,
        ])->header('Cache-Control', 'no-store, private');
    }

    public function updateItem(PayrollItemRequest $request, PayrollLine $line, string $code, PayrollPeriodService $service, HrAccess $access)
    {
        $line->load('period');
        abort_unless($access->manages($request->user(), (int) $line->period->branch_id, 'calculate-payroll'), 403);
        try {
            $service->overrideItem($line, $code, (int) $request->input('amount'), $request->input('note'), $request->user());
        } catch (MissingPayrollParameter|\DomainException $e) {
            return back()->withErrors(['amount' => $e->getMessage()]);
        }

        return redirect()->route('payroll.show', $line->period)->with('success', 'Đã cập nhật khoản lương.');
    }

    public function overrideField(PayrollOverrideRequest $request, PayrollLine $line, PayrollPeriodService $service, HrAccess $access)
    {
        $line->load('period');
        abort_unless($access->manages($request->user(), (int) $line->period->branch_id, 'calculate-payroll'), 403);
        try {
            $service->overrideField($line, (string) $request->input('field'), $request->input('value'), (string) $request->input('reason'), $request->user());
        } catch (MissingPayrollParameter|\DomainException $e) {
            return back()->withErrors(['value' => $e->getMessage()]);
        }

        return redirect()->route('payroll.show', $line->period)->with('success', 'Đã ghi đè giá trị và tính lại dòng lương.');
    }

    public function clearOverride(Request $request, PayrollLine $line, string $field, PayrollPeriodService $service, HrAccess $access)
    {
        $line->load('period');
        abort_unless($access->manages($request->user(), (int) $line->period->branch_id, 'calculate-payroll'), 403);
        try {
            $service->clearOverride($line, $field, $request->user());
        } catch (MissingPayrollParameter|\DomainException $e) {
            return back()->withErrors(['field' => $e->getMessage()]);
        }

        return redirect()->route('payroll.show', $line->period)->with('success', 'Đã bỏ ghi đè.');
    }
}
