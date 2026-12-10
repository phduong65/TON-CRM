<?php

namespace Tests\Feature\TableSort;

use App\Models\Announcement;
use App\Models\AnnouncementRecipient;
use App\Models\Branch;
use App\Models\Document;
use App\Models\DocumentRecipient;
use App\Models\DocumentVersion;
use App\Models\Employee;
use App\Models\EmployeeContract;
use App\Models\Onboarding;
use App\Models\Position;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Database\Eloquent\Model;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class HoSoSortTest extends TestCase
{
    use RefreshDatabase;

    private const PERMISSIONS = [
        'view-employees', 'view-hr-profiles', 'view-teams', 'view-positions', 'manage-users', 'provision-staff-accounts',
        'view-onboarding', 'view-employee-contracts', 'view-documents', 'manage-documents', 'view-document-compliance',
        'view-announcements', 'manage-announcements', 'view-hr-dashboard', 'manage-hr-all-branches', 'view-sensitive-employee-data',
    ];

    private User $user;

    private Employee $e1;

    private Employee $e2;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->user = User::factory()->create();
        foreach (self::PERMISSIONS as $name) {
            $this->user->givePermissionTo(Permission::firstOrCreate(['name' => $name]));
        }
        $this->user->assignRole(Role::firstOrCreate(['name' => 'admin']));

        $branch = Branch::create(['code' => 'B1', 'name' => 'Chi nhánh 1', 'is_active' => true]);
        $team = Team::create(['branch_id' => $branch->id, 'name' => 'Team 1', 'code' => 'T1', 'is_active' => true]);
        $position = Position::create(['name' => 'Pha chế', 'is_active' => true]);
        $this->e1 = Employee::create(['branch_id' => $branch->id, 'team_id' => $team->id, 'position_id' => $position->id, 'name' => 'Bình', 'code' => 'E2', 'email' => 'b@x.test', 'is_active' => true]);
        $this->e2 = Employee::create(['branch_id' => $branch->id, 'team_id' => $team->id, 'position_id' => $position->id, 'name' => 'An', 'code' => 'E1', 'email' => 'a@x.test', 'is_active' => true]);
    }

    /** @param array<string> $keys */
    private function assertSortsOk(string $url, array $keys, array $params = []): void
    {
        foreach ($keys as $key) {
            foreach (['asc', 'desc'] as $dir) {
                $this->actingAs($this->user)->get($url.'?'.http_build_query($params + ['sort' => $key, 'dir' => $dir]))->assertOk();
            }
        }
        $this->actingAs($this->user)->get($url.'?'.http_build_query($params + ['sort' => 'zzz']))->assertOk();
        $this->actingAs($this->user)->get($url.'?'.http_build_query($params + ['sort' => 'id;drop', 'dir' => 'x']))->assertOk();
    }

    public function test_employees_index_sorts_and_orders_data(): void
    {
        $this->assertSortsOk(route('employees.index'), ['code', 'name', 'email', 'branch', 'team', 'position', 'status', 'score']);
        $names = fn (string $q) => $this->actingAs($this->user)->get(route('employees.index').$q)->assertOk()->viewData('employees')->pluck('name')->all();
        $this->assertSame(['An', 'Bình'], $names('?sort=code&dir=asc'));
        $this->assertSame(['Bình', 'An'], $names('?sort=name&dir=desc'));
    }

    public function test_employee_penalties_and_attendance_tab_sort(): void
    {
        $this->assertSortsOk(route('employees.penalties', $this->e1), ['code', 'violation', 'description', 'points', 'status', 'created_at']);
        $this->assertSortsOk(route('employees.show', $this->e1), ['work_date', 'shift', 'check_in_at', 'check_out_at', 'late_minutes', 'early_minutes'], ['tab' => 'attendance']);
    }

    public function test_teams_positions_users_sort(): void
    {
        $this->assertSortsOk(route('teams.index'), ['code', 'name', 'branch', 'employees_count', 'headcount', 'status']);
        $this->assertSortsOk(route('positions.index'), ['name', 'employees_count', 'status']);
        $this->assertSortsOk(route('users.index'), ['name', 'role', 'status', 'employee_status', 'direct_permissions', 'created_at'], ['employee_status' => 'all']);
    }

    public function test_staff_accounts_and_onboarding_sort(): void
    {
        $this->assertSortsOk(route('staff-accounts.index'), ['name', 'email', 'state', 'last_login_at']);
        Model::unguarded(fn () => Onboarding::create(['employee_id' => $this->e1->id, 'template_name' => 'Mẫu', 'start_date' => '2026-11-01', 'status' => 'active', 'total_tasks' => 4, 'done_tasks' => 1]));
        Model::unguarded(fn () => Onboarding::create(['employee_id' => $this->e2->id, 'template_name' => 'Mẫu', 'start_date' => '2026-11-02', 'status' => 'active', 'total_tasks' => 2, 'done_tasks' => 2]));
        $this->assertSortsOk(route('onboarding.index'), ['employee', 'start_date', 'hr_owner', 'status', 'progress']);
        $names = fn (string $q) => $this->actingAs($this->user)->get(route('onboarding.index').$q)->assertOk()->viewData('onboardings')->map(fn ($o) => $o->employee->name)->all();
        $this->assertSame(['An', 'Bình'], $names('?sort=employee&dir=asc'));
        $this->assertSame(['An', 'Bình'], $names('?sort=progress&dir=desc'));
    }

    public function test_contracts_sort(): void
    {
        Model::unguarded(function () {
            EmployeeContract::create(['employee_id' => $this->e1->id, 'number' => 'HD-2', 'type' => 'fixed_12', 'starts_on' => '2026-12-01', 'base_salary' => 8000000, 'performance_salary' => 0, 'allowances' => []]);
            EmployeeContract::create(['employee_id' => $this->e2->id, 'number' => 'HD-1', 'type' => 'fixed_12', 'starts_on' => '2026-12-01', 'base_salary' => 7000000, 'performance_salary' => 0, 'allowances' => []]);
        });
        $this->assertSortsOk(route('hr-contracts.index'), ['number', 'employee', 'type', 'drafted_on', 'signed_on', 'starts_on', 'ends_on', 'base_salary']);
        $this->assertSortsOk(route('hr-contracts.index'), ['number', 'employee', 'signed_on'], ['section' => 'signed']);
        $numbers = fn (string $q) => $this->actingAs($this->user)->get(route('hr-contracts.index').$q)->assertOk()->viewData('contracts')->pluck('number')->all();
        $this->assertSame(['HD-1', 'HD-2'], $numbers('?sort=number&dir=asc'));
        $this->assertSame(['HD-2', 'HD-1'], $numbers('?sort=base_salary&dir=desc'));
    }

    public function test_document_matrix_and_hr_dashboard_sort(): void
    {
        $this->assertSortsOk(route('hr-document-matrix.index'), ['name']);
        foreach (['active', 'joined', 'resigned', 'probation'] as $metric) {
            $this->assertSortsOk(route('hr-dashboard.metric', $metric), ['name', 'branch', 'team', 'date', 'status']);
        }
        $names = fn (string $q) => $this->actingAs($this->user)->get(route('hr-dashboard.metric', 'active').$q)->assertOk()->viewData('employees')->pluck('name')->all();
        $this->assertSame(['An', 'Bình'], $names('?sort=name&dir=asc'));
    }

    public function test_document_and_announcement_recipient_tables_sort(): void
    {
        $doc = Document::create(['code' => 'D1']);
        $version = Model::unguarded(fn () => DocumentVersion::create(['document_id' => $doc->id, 'number' => 1, 'title' => 'Nội quy', 'audience' => ['target' => 'all'], 'effective_from' => '2026-11-01', 'published_at' => now()]));
        Model::unguarded(function () use ($version) {
            DocumentRecipient::create(['document_version_id' => $version->id, 'employee_id' => $this->e1->id]);
            DocumentRecipient::create(['document_version_id' => $version->id, 'employee_id' => $this->e2->id]);
        });
        $this->assertSortsOk(route('hr-documents.show', $version), ['employee', 'opened_at', 'acknowledged_at']);
        $names = fn (string $q) => $this->actingAs($this->user)->get(route('hr-documents.show', $version).$q)->assertOk()->viewData('recipients')->map(fn ($r) => $r->employee->name)->all();
        $this->assertSame(['An', 'Bình'], $names('?sort=employee&dir=asc'));

        $ann = Model::unguarded(fn () => Announcement::create(['title' => 'TB', 'body' => 'x', 'audience' => ['target' => 'all'], 'status' => 'sent']));
        Model::unguarded(function () use ($ann) {
            AnnouncementRecipient::create(['announcement_id' => $ann->id, 'employee_id' => $this->e1->id]);
            AnnouncementRecipient::create(['announcement_id' => $ann->id, 'employee_id' => $this->e2->id]);
        });
        $this->assertSortsOk(route('hr-announcements.show', $ann), ['employee', 'notified_at', 'opened_at', 'acknowledged_at']);
    }
}
