<?php

namespace App\Http\Controllers;

use App\Http\Requests\HrDocumentWaiverRequest;
use App\Models\Employee;
use App\Models\EmployeeDocumentWaiver;
use App\Services\Hr\HrAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class HrDocumentWaiversController extends Controller
{
    public function store(HrDocumentWaiverRequest $request, HrAccess $access)
    {
        $employee = Employee::findOrFail($request->integer('employee_id'));
        $access->employee($request->user(), $employee);

        DB::transaction(function () use ($request, $employee) {
            $waiver = EmployeeDocumentWaiver::firstOrCreate(
                ['employee_id' => $employee->id, 'document_type_id' => $request->integer('document_type_id')],
                ['reason' => $request->validated('reason'), 'created_by' => $request->user()->id]
            );
            if ($waiver->wasRecentlyCreated) {
                activity()->performedOn($waiver)->causedBy($request->user())
                    ->withProperties(['employee_id' => $employee->id, 'document_type_id' => $waiver->document_type_id])->log('created_document_waiver');
            }
        });

        return redirect()->route('hr-document-matrix.index', ['tab' => 'person', 'employee_id' => $employee->id])->with('success', 'Đã miễn giấy tờ cho nhân viên.');
    }

    public function destroy(Request $request, EmployeeDocumentWaiver $waiver, HrAccess $access)
    {
        $employee = Employee::findOrFail($waiver->employee_id);
        $access->employee($request->user(), $employee);

        DB::transaction(function () use ($waiver, $request, $employee) {
            $record = EmployeeDocumentWaiver::lockForUpdate()->find($waiver->id);
            if ($record) {
                $record->delete();
                activity()->performedOn($record)->causedBy($request->user())
                    ->withProperties(['employee_id' => $employee->id, 'document_type_id' => $record->document_type_id])->log('deleted_document_waiver');
            }
        });

        return redirect()->route('hr-document-matrix.index', ['tab' => 'person', 'employee_id' => $employee->id])->with('success', 'Đã bỏ miễn giấy tờ.');
    }
}
