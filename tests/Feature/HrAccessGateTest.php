<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Employee;
use App\Models\EmployeeContract;
use App\Models\EmployeeFile;
use App\Models\User;
use App\Support\Navigation\SidebarMenu;
use Database\Seeders\AccessHrPermissionSeeder;
use Database\Seeders\HrFoundationPermissionsSeeder;
use Database\Seeders\HrRoleOperationalPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Cổng khu vực Nhân sự `access-hr`: route quản trị HR chặn user chỉ có quyền chi tiết; mục tự phục vụ vẫn mở;
 * hồ sơ/hợp đồng chỉ chính chủ hoặc người có access-hr; kiểm kê route; sidebar; role hr; migration.
 */
class HrAccessGateTest extends TestCase
{
    use RefreshDatabase;

    /** Route MỞ có chủ đích trong các controller HR (tự phục vụ / chính chủ / chờ quyết định). Mọi route khác của controller HR phải có can:access-hr. */
    private const OPEN_ROUTES = [
        'attendance-alerts.dismiss-all', 'attendance-alerts.my-alerts', 'attendance-alerts.dismiss',
        'employees.show', 'employees.penalties',
        'hr-announcements.index', 'hr-announcements.show', 'hr-announcements.acknowledge', 'hr-announcements.image', 'hr-announcements.snooze',
        'hr-contract-files.download', 'hr-contract-files.preview', 'hr-contract-files.thumbnail',
        'hr-contracts.document', 'hr-contracts.document-html', 'hr-contracts.download', 'hr-contracts.preview', 'hr-contracts.thumbnail',
        'hr-documents.show', 'hr-documents.acknowledge', 'hr-documents.download', 'hr-documents.index',
        'hr-files.download',
        'onboarding.show',
        'shift-schedules.index',
    ];

    /** Controller thuộc khu vực quản trị Nhân sự (tên ngắn). */
    private const HR_CONTROLLERS = [
        'AssetCategoriesController', 'AssetDocumentsController', 'AssetHandoversController', 'AssetsController',
        'AttendanceAlertsController', 'AttendanceLocationsController', 'AttendanceLogsController', 'BranchesController',
        'ContractTemplatesController', 'EmployeesController', 'HolidaysController', 'HrHomeController',
        'HrAnnouncementsController', 'HrReceiptExportsController', 'HrContractsController', 'HrDashboardController',
        'HrDocumentsController', 'HrDocumentMatrixController', 'HrDocumentTypesController', 'HrDocumentWaiversController',
        'HrEmployeeFilesController', 'HrInboxController', 'HrAlertRulesController', 'HrProfilesController', 'HrRecurringTasksController',
        'InsuranceController', 'InsuranceC12Controller', 'InsuranceChangesController', 'InsuranceSettingsController',
        'OnboardingController', 'OnboardingTemplateTasksController', 'OnboardingTemplatesController', 'OperationalScheduleController',
        'OrgChartController', 'PayoutLinesController', 'PayoutsController', 'PayrollPeriodsController', 'PayrollBranchSettingsController',
        'PayrollComponentsController', 'PayrollLinesController', 'PayrollParametersController', 'PayrollSettingsController',
        'PayrollStaffingController', 'PayrollStaffingLinesController', 'PayslipsController', 'PositionsController',
        'ShiftCoverageRequirementsController', 'ShiftSchedulesController', 'ShiftsController', 'StaffAccountsController',
        'TeamApproversController', 'TeamsController', 'TimesheetConfirmationsController',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(HrFoundationPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** @param array<int,string> $permissions */
    private function userWith(array $permissions): User
    {
        $user = User::factory()->create();
        foreach ($permissions as $name) {
            $user->givePermissionTo(Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']));
        }

        return $user;
    }

    private function roleUser(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    /** @return array<string, array{0:string,1:string}> tên route GET không tham số => quyền chi tiết */
    public static function gatedRoutes(): array
    {
        $map = [
            'payroll.index' => 'view-payroll', 'payroll-settings.index' => 'view-payroll-settings', 'payroll-staffing.index' => 'view-payroll-staffing',
            'payouts.index' => 'view-payouts', 'payslips.index' => 'send-payslips', 'insurance.index' => 'view-insurance',
            'hr-dashboard.index' => 'view-hr-dashboard', 'hr-inbox.index' => 'view-hr-inbox', 'hr-contracts.index' => 'view-employee-contracts',
            'hr-document-matrix.index' => 'view-document-compliance', 'shifts.index' => 'view-shifts', 'holidays.index' => 'view-holidays',
            'attendance-logs.index' => 'view-attendance', 'attendance-locations.index' => 'view-attendance-locations',
            'attendance-alerts.index' => 'view-attendance-alerts', 'employees.index' => 'view-employees', 'teams.index' => 'view-teams',
            'branches.index' => 'view-branches', 'positions.index' => 'view-positions', 'assets.index' => 'view-assets',
            'onboarding-templates.index' => 'manage-onboarding-templates', 'onboarding.index' => 'view-onboarding',
            'staff-accounts.index' => 'provision-staff-accounts', 'team-approvers.index' => 'manage-team-approvers',
            'timesheet-confirmations.index' => 'view-timesheet-confirmations', 'org-chart.index' => 'view-org-chart',
            'shift-coverage-requirements.index' => 'view-shift-coverage',
            'hr.home' => 'view-hr-dashboard',
        ];

        $data = [];
        foreach ($map as $route => $permission) {
            $data[$route] = [$route, $permission];
        }

        return $data;
    }

    #[DataProvider('gatedRoutes')]
    public function test_detailed_permission_without_access_hr_is_forbidden(string $route, string $permission): void
    {
        $user = $this->userWith([$permission]);

        $this->actingAs($user)->get(route($route))->assertForbidden();
    }

    #[DataProvider('gatedRoutes')]
    public function test_access_hr_with_detailed_permission_passes_the_gate(string $route, string $permission): void
    {
        $user = $this->grantHrAccess($this->userWith([$permission]));

        $status = $this->actingAs($user)->get(route($route))->getStatusCode();

        $this->assertNotSame(403, $status, "$route phải qua cổng access-hr khi có đủ quyền chi tiết");
    }

    #[DataProvider('gatedRoutes')]
    public function test_access_hr_alone_does_not_replace_detailed_permission(string $route, string $permission): void
    {
        // hr.home cũng 403: có access-hr nhưng không có mục HR nào được thấy thì không có trang đích.
        $user = $this->grantHrAccess(User::factory()->create());

        $this->actingAs($user)->get(route($route))->assertForbidden();
    }

    #[DataProvider('gatedRoutes')]
    public function test_guest_is_redirected_to_login(string $route): void
    {
        $this->get(route($route))->assertRedirect(route('login'));
    }

    public function test_bulk_delete_of_hr_modules_requires_access_hr(): void
    {
        $perms = ['delete-employees', 'delete-teams', 'delete-branches', 'delete-positions', 'delete-shifts', 'delete-holidays', 'delete-attendance-locations', 'delete-attendance-logs'];
        $modules = \App\Http\Controllers\BulkDeleteController::HR_AREA_MODULES;
        $user = $this->userWith($perms);

        foreach ($modules as $module) {
            $this->actingAs($user)->post(route('bulk-delete', $module), ['ids' => [999999]])->assertForbidden();
        }

        $this->grantHrAccess($user);
        foreach ($modules as $module) {
            $status = $this->actingAs($user)->post(route('bulk-delete', $module), ['ids' => [999999]])->getStatusCode();
            $this->assertNotSame(403, $status, "bulk-delete/$module phải qua cổng khi có access-hr");
        }
    }

    public function test_staff_self_service_pages_stay_open(): void
    {
        $staff = $this->roleUser('staff');
        foreach (['checkin-attendance', 'view-own-schedule', 'view-own-attendance', 'view-own-payslip', 'view-staff-requests', 'view-leave-requests'] as $name) {
            $staff->givePermissionTo(Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']));
        }
        $branch = Branch::create(['code' => 'GA', 'name' => 'Gate A', 'is_active' => true]);
        $employee = Employee::create(['user_id' => $staff->id, 'branch_id' => $branch->id, 'name' => 'Staff Gate', 'code' => 'GATE-1', 'is_active' => true]);

        foreach (['attendance.index', 'my-schedule.index', 'my-attendance-logs.index', 'my-payslips.index', 'staff-requests.index', 'leave-requests.index', 'profile.show'] as $route) {
            $status = $this->actingAs($staff)->get(route($route))->getStatusCode();
            $this->assertNotContains($status, [403, 404], "$route phải mở cho nhân viên (nhận $status)");
        }
        $this->actingAs($staff)->get(route('employees.show', $employee))->assertOk();
    }

    public function test_staff_cannot_download_other_employee_contract_or_file_but_can_download_own(): void
    {
        Storage::fake('local');
        $branch = Branch::create(['code' => 'GB', 'name' => 'Gate B', 'is_active' => true]);
        $staff = $this->roleUser('staff');
        $other = $this->roleUser('staff');
        $own = Employee::create(['user_id' => $staff->id, 'branch_id' => $branch->id, 'name' => 'Own', 'code' => 'GATE-OWN', 'is_active' => true]);
        $stranger = Employee::create(['user_id' => $other->id, 'branch_id' => $branch->id, 'name' => 'Stranger', 'code' => 'GATE-STR', 'is_active' => true]);

        $contracts = [];
        foreach ([$own, $stranger] as $i => $employee) {
            Storage::disk('local')->put("hr/contracts/c$i.pdf", 'pdf');
            $contracts[$i] = EmployeeContract::create(['employee_id' => $employee->id, 'number' => "GATE-C$i", 'type' => 'indefinite',
                'starts_on' => '2026-01-01', 'file_path' => "hr/contracts/c$i.pdf", 'file_name' => "c$i.pdf"]);
        }
        $files = [];
        foreach ([$own, $stranger] as $i => $employee) {
            Storage::disk('local')->put("hr/files/f$i.pdf", 'pdf');
            $files[$i] = EmployeeFile::create(['employee_id' => $employee->id, 'label' => "F$i", 'file_name' => "f$i.pdf", 'file_path' => "hr/files/f$i.pdf"]);
        }

        $this->actingAs($staff)->get(route('hr-contracts.download', $contracts[1]))->assertForbidden();
        $this->get(route('hr-contracts.preview', $contracts[1]))->assertForbidden();
        $this->get(route('hr-contracts.document-html', $contracts[1]))->assertForbidden();
        $this->get(route('hr-files.download', $files[1]))->assertForbidden();
        $this->get(route('hr-contracts.download', $contracts[0]))->assertOk();
    }

    public function test_manager_without_access_hr_cannot_download_other_employee_contract(): void
    {
        Storage::fake('local');
        $branch = Branch::create(['code' => 'GM', 'name' => 'Gate M', 'is_active' => true]);
        $manager = $this->roleUser('manager');
        $manager->givePermissionTo(Permission::firstOrCreate(['name' => 'view-employee-contracts', 'guard_name' => 'web']));
        $manager->givePermissionTo(Permission::firstOrCreate(['name' => 'view-hr-team', 'guard_name' => 'web']));
        Employee::create(['user_id' => $manager->id, 'branch_id' => $branch->id, 'name' => 'Mgr', 'code' => 'GATE-M', 'is_active' => true]);
        $worker = Employee::create(['branch_id' => $branch->id, 'name' => 'Worker', 'code' => 'GATE-W', 'is_active' => true]);
        Storage::disk('local')->put('hr/contracts/m.pdf', 'pdf');
        $contract = EmployeeContract::create(['employee_id' => $worker->id, 'number' => 'GATE-CM', 'type' => 'indefinite',
            'starts_on' => '2026-01-01', 'file_path' => 'hr/contracts/m.pdf', 'file_name' => 'm.pdf']);

        $this->assertFalse($manager->can('access-hr'));
        $this->actingAs($manager)->get(route('hr-contracts.download', $contract))->assertForbidden();

        $this->grantHrAccess($manager);
        $this->actingAs($manager)->get(route('hr-contracts.download', $contract))->assertOk();
    }

    public function test_route_inventory_every_hr_admin_route_has_access_hr_middleware(): void
    {
        $missing = [];
        $checked = 0;
        foreach (Route::getRoutes() as $route) {
            $action = $route->getActionName();
            if (! str_contains($action, '@')) {
                continue;
            }
            $controller = class_basename(explode('@', $action)[0]);
            if (! in_array($controller, self::HR_CONTROLLERS, true)) {
                continue;
            }
            $name = $route->getName() ?? $route->uri();
            if (in_array($name, self::OPEN_ROUTES, true)) {
                continue;
            }
            $checked++;
            if (! in_array('can:access-hr', $route->gatherMiddleware(), true)) {
                $missing[] = $route->methods()[0].' /'.$route->uri().' ('.$name.')';
            }
        }

        $this->assertGreaterThan(150, $checked, 'Kiểm kê quá ít route — danh sách controller HR có thể đã lỗi thời.');
        $this->assertSame([], $missing, "Route quản trị HR thiếu can:access-hr:\n".implode("\n", $missing));
    }

    public function test_open_routes_list_only_contains_existing_routes(): void
    {
        foreach (self::OPEN_ROUTES as $name) {
            $this->assertTrue(Route::has($name), "$name không còn tồn tại, cập nhật OPEN_ROUTES");
        }
    }

    public function test_hr_role_gets_operational_permissions_and_access_hr_but_manager_does_not(): void
    {
        $this->seed(AccessHrPermissionSeeder::class);
        $this->seed(HrRoleOperationalPermissionsSeeder::class);
        $hr = Role::findByName('hr');

        $this->assertTrue($hr->hasPermissionTo('access-hr'));
        foreach (HrRoleOperationalPermissionsSeeder::PERMISSIONS as $permission) {
            $this->assertTrue($hr->hasPermissionTo($permission), "hr thiếu $permission");
        }
        foreach (['admin', 'hr', 'director'] as $name) {
            $this->assertTrue(Role::findByName($name)->hasPermissionTo('access-hr'), "$name phải có access-hr");
        }
        foreach (['manager', 'team_leader', 'staff'] as $name) {
            $role = Role::where('name', $name)->first();
            $this->assertTrue($role === null || ! $role->hasPermissionTo('access-hr'), "$name KHÔNG được có access-hr");
        }
        $this->assertFalse($this->roleUser('manager')->can('access-hr'));
    }

    public function test_access_hr_migration_is_idempotent(): void
    {
        $migration = require database_path('migrations/2026_12_16_000001_add_access_hr_permission.php');
        $count = fn () => [DB::table('permissions')->where('name', 'access-hr')->count(), DB::table('role_has_permissions')->count()];

        $migration->up();
        $first = $count();
        $migration->up();

        $this->assertSame($first, $count());
        $this->assertSame(1, $first[0]);
    }

    public function test_roles_screen_lists_access_hr_and_saving_hr_role_keeps_it(): void
    {
        $admin = $this->roleUser('admin');
        $admin->givePermissionTo(Permission::firstOrCreate(['name' => 'manage-roles', 'guard_name' => 'web']));
        $groups = $this->actingAs($admin)->get(route('roles.index'))->assertOk()->viewData('permissionGroups');

        $this->assertArrayHasKey('access-hr', $groups['Khu vực Nhân sự']);

        $hr = Role::findByName('hr');
        $permissions = $hr->permissions->pluck('name')->all();
        $this->assertContains('access-hr', $permissions);
        $this->actingAs($admin)->put(route('roles.update', $hr), ['name' => 'hr', 'permissions' => $permissions])->assertRedirect(route('roles.index'));

        $this->assertTrue(Role::findByName('hr')->fresh()->hasPermissionTo('access-hr'));
    }

    public function test_sidebar_for_staff_has_no_hr_area(): void
    {
        $staff = $this->roleUser('staff');
        foreach (['checkin-attendance', 'view-own-schedule', 'view-own-attendance', 'view-own-payslip', 'view-shift-schedules', 'view-documents', 'view-announcements', 'view-annual-leave'] as $name) {
            $staff->givePermissionTo(Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']));
        }
        // Có quyền chi tiết quản trị nhưng không có access-hr: mục quản trị vẫn phải ẩn.
        $staff->givePermissionTo(Permission::firstOrCreate(['name' => 'view-payroll', 'guard_name' => 'web']));

        $groups = SidebarMenu::forUser($staff, '', '');
        $this->assertSame(['main'], SidebarMenu::areasOf($groups));
        $this->assertNull(SidebarMenu::firstHrUrl($staff));
        $routes = collect($groups)->flatMap(fn ($g) => collect($g['items'])->pluck('key'))->all();
        $this->assertNotContains('payroll.index', $routes);
        $this->assertContains('my-schedule.index', $routes);
        $this->assertContains('shift-schedules.index', $routes);

        $mine = collect(SidebarMenu::filterByArea($groups, 'main'))->firstWhere('key', 'mine');
        $this->assertNotNull($mine);
        $mineRoutes = collect($mine['items'])->pluck('key')->all();
        foreach (['my-schedule.index', 'shift-schedules.index'] as $expected) {
            $this->assertContains($expected, $mineRoutes);
        }

        $this->actingAs($staff)->get(route('hr.home'))->assertForbidden();
        $this->actingAs($staff)->get(route('dashboard'))->assertOk()
            ->assertSee('data-group="mine"', false)
            ->assertDontSee('data-area="hr"', false);
    }

    public function test_sidebar_for_hr_roles_has_hr_tab_and_hr_home_redirects(): void
    {
        $this->seed(AccessHrPermissionSeeder::class);
        $this->seed(HrRoleOperationalPermissionsSeeder::class);

        foreach (['hr', 'admin', 'director'] as $roleName) {
            $user = $this->roleUser($roleName);
            $groups = SidebarMenu::forUser($user, '', '');

            $this->assertContains('hr', SidebarMenu::areasOf($groups), "$roleName phải có khu vực Nhân sự");
            $this->assertNotNull(SidebarMenu::firstHrUrl($user), $roleName);
            $this->actingAs($user)->get(route('hr.home'))->assertRedirect();
        }
    }

    public function test_users_and_roles_items_live_in_system_group(): void
    {
        $user = $this->userWith(['manage-users', 'manage-roles']);
        $groups = collect(SidebarMenu::forUser($user, '', ''));

        $system = $groups->firstWhere('key', 'system');
        $this->assertNotNull($system);
        $this->assertSame('system', $system['section']);
        $this->assertEqualsCanonicalizing(['users.index', 'roles.index'], collect($system['items'])->pluck('key')->all());
        $this->assertNull($groups->firstWhere('key', 'accounts'));
    }
}
