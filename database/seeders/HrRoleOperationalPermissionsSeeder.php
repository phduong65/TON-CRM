<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Sau khi khu vực Nhân sự bị chặn bằng `access-hr` (manager/team_leader không còn vào được), role `hr` phải làm thay
 * các việc vận hành mà trước đây manager làm: ca, xếp ca, chấm công, ngày lễ, đội nhóm/chi nhánh/chức danh (xem),
 * xác nhận công, độ phủ ca, cảnh báo chấm công, phép năm và duyệt đơn.
 *
 * KHÔNG cấp: create/edit/delete-attendance-logs (chỉ admin, xem AttendanceLogEditPermissionSeeder) và mọi quyền kỷ luật
 * (phạt/thưởng/khiếu nại...). Không thu hồi quyền của role nào. Idempotent (DatabaseSeeder và migration 2026_12_16_000001).
 */
class HrRoleOperationalPermissionsSeeder extends Seeder
{
    public const PERMISSIONS = [
        // Ca làm việc, xếp ca, điểm chấm công (ShiftAttendancePermissionsSeeder)
        'view-shifts', 'create-shifts', 'edit-shifts', 'delete-shifts',
        'view-shift-schedules', 'create-shift-schedules', 'edit-shift-schedules', 'delete-shift-schedules',
        'view-attendance-locations', 'create-attendance-locations', 'edit-attendance-locations', 'delete-attendance-locations',
        'view-attendance', 'checkin-attendance', 'view-own-attendance', 'view-own-schedule',
        // Xuất Excel (ExportPermissionsSeeder)
        'export-shift-schedules', 'export-attendance',
        // Ngày lễ (HolidaysPermissionsSeeder)
        'view-holidays', 'create-holidays', 'edit-holidays', 'delete-holidays',
        // Xem đội nhóm, chi nhánh, chức danh (PcrmSeeder, PositionsPermissionsSeeder)
        'view-teams', 'view-branches', 'view-positions',
        // Độ phủ ca + cảnh báo chấm công (ShiftCoverageAndAttendanceAlertsPermissionsSeeder)
        'view-shift-coverage', 'manage-shift-coverage', 'view-attendance-alerts', 'manage-attendance-alerts',
        // Xác nhận công (TimesheetConfirmationPermissionsSeeder)
        'view-timesheet-confirmations', 'confirm-timesheet-on-behalf', 'view-own-timesheet-confirmation',
        // Phép năm (AnnualLeavePermissionSeeder)
        'view-annual-leave',
        // Đơn nghỉ, đổi ca, yêu cầu nhân sự (LeaveSwapPermissionsSeeder, StaffRequestsPermissionsSeeder)
        'view-leave-requests', 'create-leave-requests', 'approve-leave-requests', 'delete-leave-requests',
        'view-shift-swaps', 'create-shift-swaps', 'approve-shift-swaps', 'delete-shift-swaps',
        'view-staff-requests', 'create-staff-requests', 'approve-staff-requests', 'edit-staff-requests', 'delete-staff-requests',
    ];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $hr = Role::firstOrCreate(['name' => 'hr', 'guard_name' => 'web']);
        foreach (self::PERMISSIONS as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }
        $hr->givePermissionTo(self::PERMISSIONS);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
