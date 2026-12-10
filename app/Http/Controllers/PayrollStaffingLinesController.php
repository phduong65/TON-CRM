<?php

namespace App\Http\Controllers;

use App\Http\Requests\Payroll\AddStaffingLineRequest;
use App\Http\Requests\Payroll\UpdateStaffingLineRequest;
use App\Models\Employee;
use App\Models\PayrollStaffingLine;
use App\Models\PayrollStaffingSheet;
use App\Services\Hr\HrAccess;
use App\Services\Hr\Payroll\StaffingSheetService;
use Illuminate\Http\Request;

class PayrollStaffingLinesController extends Controller
{
    public function store(AddStaffingLineRequest $request, PayrollStaffingSheet $sheet, StaffingSheetService $service, HrAccess $access)
    {
        abort_unless($access->manages($request->user(), (int) $sheet->branch_id, 'edit-payroll-staffing'), 403);
        $service->addEmployee($sheet, Employee::query()->findOrFail((int) $request->input('employee_id')), $request->user());

        return redirect()->route('payroll-staffing.show', $sheet)->with('success', 'Đã thêm nhân viên vào cơ cấu.');
    }

    public function update(UpdateStaffingLineRequest $request, PayrollStaffingLine $line, StaffingSheetService $service, HrAccess $access)
    {
        abort_unless($access->manages($request->user(), (int) $line->sheet->branch_id, 'edit-payroll-staffing'), 403);
        $service->updateLine($line, $request->payload(), $request->user());

        return redirect()->route('payroll-staffing.show', $line->sheet_id)->with('success', 'Đã lưu dòng cơ cấu.');
    }

    public function destroy(Request $request, PayrollStaffingLine $line, StaffingSheetService $service, HrAccess $access)
    {
        abort_unless($access->manages($request->user(), (int) $line->sheet->branch_id, 'edit-payroll-staffing'), 403);
        $service->removeLine($line, $request->user());

        return redirect()->route('payroll-staffing.show', $line->sheet_id)->with('success', 'Đã bỏ nhân viên khỏi cơ cấu.');
    }
}
