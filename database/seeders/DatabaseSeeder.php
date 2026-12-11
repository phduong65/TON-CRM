<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(PcrmSeeder::class);
        $this->call(HrFoundationPermissionsSeeder::class);
        $this->call(ViolationsSeeder::class);
        $this->call(RewardTypesSeeder::class);
        $this->call(RealEmployeeSeeder::class);
        $this->call(UserManagementSeeder::class);
        $this->call(ShiftAttendancePermissionsSeeder::class);
        $this->call(ShiftCoverageAndAttendanceAlertsPermissionsSeeder::class);
        $this->call(ShiftsSeeder::class);
        $this->call(LeaveSwapPermissionsSeeder::class);
        $this->call(StaffRequestsPermissionsSeeder::class);
        $this->call(LogViewerSeeder::class);
        $this->call(ExportPermissionsSeeder::class);
        $this->call(HolidaysPermissionsSeeder::class);
        $this->call(AttendanceLogEditPermissionSeeder::class);
        $this->call(ImpersonateUsersPermissionSeeder::class);
        $this->call(AnnualLeavePermissionSeeder::class);
        $this->call(TimesheetConfirmationPermissionsSeeder::class);
        $this->call(PositionsPermissionsSeeder::class);
        $this->call(DeleteApprovedRequestsPermissionSeeder::class);
        $this->call(ThemePermissionsSeeder::class);
        $this->call(ThemeSeeder::class);
        $this->call(ShiftCoverageRequirementsSeeder::class);
        $this->call(RedzonePermissionSeeder::class);
        $this->call(ReviewIntegrationSeeder::class);
        $this->call(DeleteProcessedPenaltiesPermissionSeeder::class);
        $this->call(OrgChartPermissionsSeeder::class);
        $this->call(DocumentCompliancePermissionsSeeder::class);
        $this->call(HrInboxPermissionsSeeder::class);
        $this->call(HrDashboardPermissionSeeder::class);
        $this->call(AssetPermissionsSeeder::class);
        $this->call(PayrollSettingsPermissionsSeeder::class);
        $this->call(PayrollStaffingPermissionsSeeder::class);
        $this->call(PayrollPermissionsSeeder::class);
        $this->call(PayoutPermissionsSeeder::class);
        $this->call(InsurancePermissionsSeeder::class);
        $this->call(RecruitmentPermissionsSeeder::class);
        $this->call(LearningPermissionsSeeder::class);
        // Số minh hoạ chưa được xác nhận pháp lý: chỉ nạp ở local/testing, tuyệt đối không ở production.
        if (app()->environment(['local', 'testing'])) {
            $this->call(PayrollParameterDefaultsSeeder::class);
        }
        $this->call(OnboardingPermissionsSeeder::class);
        $this->call(OnboardingTemplateSeeder::class);
        $this->call(StaffAccountPermissionsSeeder::class);
        $this->call(EmployeeDocumentTypeSeeder::class);
        // Phải chạy SAU mọi seeder cấp quyền ở trên (cần các permission đã tồn tại).
        $this->call(AccessHrPermissionSeeder::class);
        $this->call(HrRoleOperationalPermissionsSeeder::class);
    }
}
