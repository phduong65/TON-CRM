<?php

namespace App\Http\Controllers;

use App\Http\Requests\HrEmployeeFileRequest;
use App\Models\Employee;
use App\Models\EmployeeFile;
use App\Services\Hr\HrAccess;
use App\Services\Hr\PrivateUpload;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class HrEmployeeFilesController extends Controller
{
    public function store(HrEmployeeFileRequest $request, Employee $employee, HrAccess $access, PrivateUpload $upload)
    {
        $access->employee($request->user(), $employee);
        $path = $upload->store($request->file('file'), 'hr/employee-files');
        try {
            DB::transaction(function () use ($request, $employee, $path) {
                $file = EmployeeFile::create(['employee_id' => $employee->id, 'label' => $request->validated('label'),
                    'document_type_id' => $request->validated('document_type_id'), 'expires_on' => $request->validated('expires_on'),
                    'file_path' => $path, 'file_name' => $request->file('file')->getClientOriginalName(), 'uploaded_by' => $request->user()->id]);
                activity()->performedOn($file)->causedBy($request->user())->log('uploaded_employee_file');
            });
        } catch (\Throwable $e) {
            $upload->discard($path);
            throw $e;
        }

        return redirect()->route('employees.show', ['employee' => $employee, 'tab' => 'files'])->with('success', 'Đã lưu tài liệu hồ sơ riêng tư.');
    }

    public function download(Request $request, EmployeeFile $file, HrAccess $access)
    {
        $access->employee($request->user(), $file->employee);
        abort_unless($access->sensitive($request->user(), $file->employee), 403);
        abort_unless(Storage::disk('local')->exists($file->file_path), 404);
        activity()->performedOn($file)->causedBy($request->user())->log('downloaded_employee_file');

        return Storage::disk('local')->download($file->file_path, $file->file_name, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function destroy(Request $request, EmployeeFile $file, HrAccess $access)
    {
        $access->employee($request->user(), $file->employee);
        abort_unless($request->user()->can('view-sensitive-employee-data'), 403);
        DB::transaction(function () use ($file, $request) {
            $file = EmployeeFile::lockForUpdate()->findOrFail($file->id);
            $file->delete();
            activity()->performedOn($file)->causedBy($request->user())->log('archived_employee_file');
        });

        return redirect()->route('employees.show', ['employee' => $file->employee_id, 'tab' => 'files'])->with('success', 'Đã lưu trữ tài liệu hồ sơ.');
    }
}
