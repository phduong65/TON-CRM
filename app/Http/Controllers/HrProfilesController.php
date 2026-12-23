<?php

namespace App\Http\Controllers;

use App\Http\Requests\HrProfileRequest;
use App\Http\Requests\HrRehireRequest;
use App\Http\Requests\HrResignationRequest;
use App\Models\Employee;
use App\Models\User;
use App\Services\Hr\Accounts\StaffAccountService;
use App\Services\Hr\HrAccess;
use App\Services\Hr\PersonnelProfileService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class HrProfilesController extends Controller
{
    public function index(Request $request, HrAccess $access)
    {
        return redirect()->route('employees.index', $request->query());
    }

    public function show(Request $request, Employee $employee, HrAccess $access)
    {
        $access->employee($request->user(), $employee);

        return redirect()->route('employees.show', ['employee' => $employee, ...$request->query()]);
    }

    public function resign(HrResignationRequest $request, Employee $employee, HrAccess $access)
    {
        $access->employee($request->user(), $employee);
        abort_if($employee->user_id === $request->user()->id, 422, 'Không thể tự ngừng tài khoản của bạn tại đây.');
        DB::transaction(function () use ($request, $employee) {
            $record = Employee::lockForUpdate()->findOrFail($employee->id);
            if (! $record->is_active) {
                return;
            }
            $record->update(['is_active' => false]);
            if ($record->user_id) {
                $user = User::lockForUpdate()->findOrFail($record->user_id);
                $user->update(['status' => 'inactive']);
                app(StaffAccountService::class)->revokeSessions($user);
            }
            activity()->performedOn($record)->causedBy($request->user())
                ->withProperties(['reason' => $request->validated('reason')])->log('resigned_employee');
        });

        $response = redirect()->route('employees.index')->with('success', 'Đã ghi nhận nghỉ việc và giữ nguyên hồ sơ.');
        // Không chặn nghỉ việc; chỉ nhắc thu hồi tài sản còn giữ.
        $held = \App\Models\AssetAssignment::where('employee_id', $employee->id)->whereNull('returned_on')->count();
        if ($held > 0) {
            $response->with('warning', "Đang giữ {$held} tài sản — cần lập phiếu thu hồi.");
            if ($request->user()->can('view-assets')) {
                $response->with('asset_recall_url', route('assets.index', ['tab' => 'holders', 'employee_id' => $employee->id]));
            }
        }

        return $response;
    }

    /**
     * Cho nhân viên đã nghỉ việc đi làm lại: bật is_active (observer của Employee tự xoá resigned_on).
     * KHÔNG tự mở khoá tài khoản đăng nhập — mở khoá là quyền riêng (provision-staff-accounts),
     * HR vào Quản lý tài khoản để mở sau khi kích hoạt lại.
     */
    public function rehire(HrRehireRequest $request, Employee $employee, HrAccess $access)
    {
        $access->employee($request->user(), $employee);

        $rehired = DB::transaction(function () use ($request, $employee) {
            $record = Employee::lockForUpdate()->findOrFail($employee->id);
            if ($record->is_active) {
                return false;
            }
            $previousResignedOn = $record->resigned_on?->toDateString();
            $record->update(['is_active' => true]);
            activity()->performedOn($record)->causedBy($request->user())
                ->withProperties(['reason' => $request->validated('reason'), 'previous_resigned_on' => $previousResignedOn])
                ->log('rehired_employee');

            return true;
        });

        if (! $rehired) {
            return redirect()->route('employees.index')->with('warning', 'Nhân viên này đang làm việc, không cần kích hoạt lại.');
        }

        $response = redirect()->route('employees.index')
            ->with('success', 'Đã cho nhân viên đi làm lại. Hồ sơ và lịch sử được giữ nguyên.');

        $account = $employee->user_id ? User::find($employee->user_id) : null;
        if ($account && $account->status === 'inactive') {
            $response->with('warning', 'Tài khoản đăng nhập vẫn đang khóa — mở khóa tại Quản lý tài khoản nhân viên. Các ca đã hủy khi nghỉ việc không tự khôi phục, cần xếp ca lại.');
        } else {
            $response->with('warning', 'Các ca đã hủy khi nghỉ việc không tự khôi phục — cần xếp ca lại.');
        }

        return $response;
    }

    public function update(HrProfileRequest $request, Employee $employee, HrAccess $access)
    {
        app(PersonnelProfileService::class)->update($employee, $request->validated(), $request->user());

        return redirect()->route('employees.index')->with('success', 'Đã cập nhật Hồ sơ Nhân Sự.');
    }
}
