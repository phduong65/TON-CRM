<?php

namespace Tests\Feature\Payroll;

use App\Models\Branch;
use App\Models\Employee;
use App\Models\PayrollBranchSetting;
use App\Models\PayrollComponent;
use App\Models\PayrollParameter;
use App\Models\Team;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\HrFoundationPermissionsSeeder;
use Database\Seeders\PayrollParameterDefaultsSeeder;
use Database\Seeders\PayrollSettingsPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class PayrollSettingsTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branchA;

    private Branch $branchB;

    private User $admin;

    private User $admin2;

    private User $hr;

    private User $director;

    private User $staff;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Bus::fake();
        Carbon::setTestNow('2026-11-18 09:00:00');
        $this->seed(HrFoundationPermissionsSeeder::class);
        $this->seed(PayrollSettingsPermissionsSeeder::class);
        $this->branchA = Branch::create(['name' => 'Chi nhánh A', 'code' => 'BRA', 'is_active' => true]);
        $this->branchB = Branch::create(['name' => 'Chi nhánh B', 'code' => 'BRB', 'is_active' => true]);
        $this->admin = $this->userWithRole('admin');
        $this->admin2 = $this->userWithRole('admin');
        $this->hr = $this->userWithRole('hr');
        $this->director = $this->userWithRole('director');
        $this->staff = $this->userWithRole('staff');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    private function inBranch(User $user, Branch $branch): void
    {
        $n = ++$this->seq;
        $team = Team::firstOrCreate(['branch_id' => $branch->id, 'code' => 'T'.$branch->id], ['name' => 'Team '.$branch->id, 'is_active' => true, 'is_office' => true]);
        Employee::create(['code' => 'P'.$n, 'name' => 'NV '.$n, 'branch_id' => $branch->id, 'team_id' => $team->id, 'user_id' => $user->id,
            'is_active' => true, 'employment_type' => 'full_time', 'is_office' => true, 'joined_at' => '2025-01-01']);
    }

    private function param(array $o = []): PayrollParameter
    {
        return PayrollParameter::create($o + ['key' => 'payroll.rounding_unit', 'branch_id' => null, 'value' => 10, 'effective_from' => '2026-01-01',
            'legal_basis' => 'Căn cứ thử nghiệm', 'created_by' => $this->admin->id]);
    }

    private function paramForm(array $o = []): array
    {
        return $o + ['key' => 'payroll.rounding_unit', 'effective_from' => '2026-05-01', 'legal_basis' => 'Căn cứ thử nghiệm', 'value' => '10', '_modal' => 'create-payroll-parameter'];
    }

    private function componentForm(array $o = []): array
    {
        return $o + ['code' => 'test_allow', 'name' => 'Phụ cấp thử', 'group' => 'allowance', 'calc_type' => 'fixed_monthly', 'day_basis' => 'worked',
            'default_amount' => '500.000', 'is_taxable' => '1', 'is_active' => '1', '_modal' => 'create-payroll-component'];
    }

    /** @return array<int, array{0: string, 1: string}> */
    private function routes(): array
    {
        $component = PayrollComponent::query()->firstOrFail();
        $parameter = $this->param();

        return [
            ['get', route('payroll-settings.index')],
            ['post', route('payroll-components.store')], ['put', route('payroll-components.update', $component)], ['delete', route('payroll-components.destroy', $component)],
            ['post', route('payroll-parameters.store')], ['put', route('payroll-parameters.update', $parameter)], ['delete', route('payroll-parameters.destroy', $parameter)],
            ['post', route('payroll-parameters.verify', $parameter)], ['post', route('payroll-parameters.unverify', $parameter)],
            ['put', route('payroll-branch-settings.update', $this->branchA)],
        ];
    }

    public function test_guest_is_redirected_to_login_on_every_route(): void
    {
        foreach ($this->routes() as [$method, $url]) {
            $this->{$method}($url)->assertRedirect(route('login'));
        }
    }

    public function test_user_without_permission_gets_403_on_every_route(): void
    {
        foreach ($this->routes() as [$method, $url]) {
            $this->actingAs($this->staff)->{$method}($url)->assertForbidden();
        }
    }

    public function test_director_can_view_but_cannot_change_anything(): void
    {
        $this->actingAs($this->director)->get(route('payroll-settings.index'))->assertOk();
        foreach ($this->routes() as [$method, $url]) {
            if ($method === 'get') {
                continue;
            }
            $this->actingAs($this->director)->{$method}($url)->assertForbidden();
        }
    }

    public function test_hr_can_edit_but_only_admin_can_verify(): void
    {
        $parameter = $this->param();
        $this->actingAs($this->hr)->post(route('payroll-parameters.verify', $parameter), ['confirm' => 1])->assertForbidden();
        $this->actingAs($this->hr)->post(route('payroll-parameters.unverify', $parameter))->assertForbidden();
        $this->assertFalse($parameter->refresh()->isVerified());

        $this->actingAs($this->hr)->post(route('payroll-parameters.store'), $this->paramForm())->assertSessionHasNoErrors()->assertRedirect();
        $this->actingAs($this->admin2)->post(route('payroll-parameters.verify', $parameter), ['confirm' => 1])->assertSessionHas('success');
        $this->assertTrue($parameter->refresh()->isVerified());
    }

    public function test_every_tab_renders_for_admin(): void
    {
        $this->seed(PayrollParameterDefaultsSeeder::class);
        foreach (['components', 'parameters', 'branches'] as $tab) {
            $this->actingAs($this->admin)->get(route('payroll-settings.index', ['tab' => $tab]))->assertOk();
        }
        $this->actingAs($this->admin)->get(route('payroll-settings.index', ['tab' => 'components']))->assertSee('Ăn ca');
        $this->actingAs($this->admin)->get(route('payroll-settings.index', ['tab' => 'branches']))->assertSee('Chi nhánh A')->assertSee('Chưa thiết lập');
    }

    public function test_parameters_tab_shows_status_badges_and_missing_notice(): void
    {
        $this->param(['verified_at' => now(), 'verified_by' => $this->admin2->id]);
        $this->param(['key' => 'ot.rate_normal', 'value' => '150']);

        $response = $this->actingAs($this->admin)->get(route('payroll-settings.index', ['tab' => 'parameters']));
        $response->assertOk()->assertSee('Đã xác nhận')->assertSee('Chưa xác nhận')->assertSee('Chưa có phiên bản nào có hiệu lực');
    }

    public function test_banner_shows_while_unverified_parameters_are_in_use_and_hides_after_verification(): void
    {
        $parameter = $this->param();
        $this->actingAs($this->admin)->get(route('payroll-settings.index'))
            ->assertSee('1 tham số có hiệu lực chưa được kế toán/pháp chế xác nhận', false)->assertSee('Đơn vị làm tròn số tiền');

        $parameter->update(['verified_at' => now(), 'verified_by' => $this->admin2->id]);
        $this->actingAs($this->admin)->get(route('payroll-settings.index'))->assertDontSee('chưa được kế toán/pháp chế xác nhận');
    }

    public function test_banner_ignores_versions_that_are_not_yet_effective(): void
    {
        $this->param(['effective_from' => '2027-01-01']);
        $this->actingAs($this->admin)->get(route('payroll-settings.index'))->assertDontSee('chưa được kế toán/pháp chế xác nhận');
    }

    public function test_branch_user_does_not_see_other_branch_settings(): void
    {
        $this->inBranch($this->director, $this->branchA);
        $this->param(['branch_id' => $this->branchB->id, 'legal_basis' => 'Chỉ chi nhánh B']);

        $this->actingAs($this->director)->get(route('payroll-settings.index', ['tab' => 'branches']))->assertSee('Chi nhánh A')->assertDontSee('Chi nhánh B');
        $this->actingAs($this->director)->get(route('payroll-settings.index', ['tab' => 'parameters', 'branch' => $this->branchB->id]))->assertDontSee('Chỉ chi nhánh B');
    }

    public function test_branch_scoped_editor_cannot_touch_other_branches_or_system_wide_data(): void
    {
        $editor = User::factory()->create();
        $editor->givePermissionTo(['view-payroll-settings', 'edit-payroll-settings', 'view-hr-team']);
        $this->grantHrAccess($editor);
        $this->inBranch($editor, $this->branchA);
        $systemWide = $this->param();
        $otherBranch = $this->param(['branch_id' => $this->branchB->id, 'effective_from' => '2026-02-01']);
        $mine = $this->param(['branch_id' => $this->branchA->id, 'effective_from' => '2026-03-01']);

        $this->actingAs($editor)->post(route('payroll-parameters.store'), $this->paramForm())->assertForbidden(); // toàn hệ thống
        $this->actingAs($editor)->post(route('payroll-parameters.store'), $this->paramForm(['branch_id' => $this->branchB->id]))->assertForbidden();
        $this->actingAs($editor)->put(route('payroll-parameters.update', $otherBranch), ['effective_from' => '2026-02-01', 'legal_basis' => 'x', 'value' => '5'])->assertForbidden();
        $this->actingAs($editor)->put(route('payroll-parameters.update', $systemWide), ['effective_from' => '2026-01-01', 'legal_basis' => 'x', 'value' => '5'])->assertForbidden();
        $this->actingAs($editor)->delete(route('payroll-parameters.destroy', $otherBranch))->assertForbidden();
        $this->actingAs($editor)->put(route('payroll-branch-settings.update', $this->branchB), $this->settingForm())->assertForbidden();
        $this->actingAs($editor)->post(route('payroll-components.store'), $this->componentForm())->assertForbidden();

        $this->actingAs($editor)->post(route('payroll-parameters.store'), $this->paramForm(['branch_id' => $this->branchA->id]))->assertSessionHasNoErrors();
        $this->actingAs($editor)->put(route('payroll-parameters.update', $mine), ['effective_from' => '2026-03-01', 'legal_basis' => 'x', 'value' => '5'])->assertSessionHasNoErrors();
        $this->actingAs($editor)->put(route('payroll-branch-settings.update', $this->branchA), $this->settingForm())->assertSessionHasNoErrors();
        $this->assertSame(5, $mine->refresh()->value);
    }

    // ---- Khoản lương -------------------------------------------------

    public function test_create_update_and_delete_component_are_logged(): void
    {
        $this->actingAs($this->hr)->post(route('payroll-components.store'), $this->componentForm())->assertSessionHasNoErrors()->assertRedirect(route('payroll-settings.index', ['tab' => 'components']));
        $component = PayrollComponent::where('code', 'test_allow')->firstOrFail();
        $this->assertSame(0, $component->branch_key);
        $this->assertEquals(500000, $component->default_amount);

        $this->actingAs($this->hr)->put(route('payroll-components.update', $component), ['name' => 'Phụ cấp thử 2', 'group' => 'allowance', 'calc_type' => 'per_workday', 'day_basis' => 'paid', 'default_amount' => '1000'])->assertSessionHasNoErrors();
        $this->assertSame('Phụ cấp thử 2', $component->refresh()->name);
        $this->assertSame('per_workday', $component->calc_type);

        $this->actingAs($this->hr)->delete(route('payroll-components.destroy', $component))->assertSessionHas('success');
        $this->assertSoftDeleted('payroll_components', ['id' => $component->id]);
        $this->assertSame(3, Activity::where('log_name', 'payroll')->whereIn('description', ['created_payroll_component', 'updated_payroll_component', 'deleted_payroll_component'])->count());
    }

    public function test_component_validation_rules_tie_calc_type_to_rate_and_threshold(): void
    {
        $this->actingAs($this->admin)->post(route('payroll-components.store'), $this->componentForm(['calc_type' => 'pct_insured_salary']))->assertSessionHasErrors('rate');
        $this->actingAs($this->admin)->post(route('payroll-components.store'), $this->componentForm(['calc_type' => 'fixed_monthly', 'rate' => '2']))->assertSessionHasErrors('rate');
        $this->actingAs($this->admin)->post(route('payroll-components.store'), $this->componentForm(['calc_type' => 'full_if_threshold']))->assertSessionHasErrors('attendance_threshold_pct');
        $this->actingAs($this->admin)->post(route('payroll-components.store'), $this->componentForm(['attendance_threshold_pct' => '90']))->assertSessionHasErrors('attendance_threshold_pct');
        $this->actingAs($this->admin)->post(route('payroll-components.store'), $this->componentForm(['is_taxable' => '1', 'tax_exempt_cap' => '1000']))->assertSessionHasErrors('tax_exempt_cap');
        $this->assertDatabaseMissing('payroll_components', ['code' => 'test_allow']);

        $this->actingAs($this->admin)->post(route('payroll-components.store'), $this->componentForm(['calc_type' => 'pct_insured_salary', 'rate' => '2', 'is_taxable' => '0', 'tax_exempt_cap' => '1000']))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('payroll_components', ['code' => 'test_allow', 'tax_exempt_cap' => 1000]);
    }

    public function test_component_code_is_unique_per_scope_and_can_repeat_in_another_branch(): void
    {
        $this->actingAs($this->admin)->post(route('payroll-components.store'), $this->componentForm(['code' => 'meal']))->assertSessionHasErrors('code');
        $this->actingAs($this->admin)->post(route('payroll-components.store'), $this->componentForm(['code' => 'meal', 'branch_id' => $this->branchA->id]))->assertSessionHasNoErrors();
        $this->assertSame(2, PayrollComponent::where('code', 'meal')->count());
    }

    public function test_deduction_component_is_forced_to_non_taxable(): void
    {
        $this->actingAs($this->admin)->post(route('payroll-components.store'), $this->componentForm(['group' => 'deduction', 'is_taxable' => '1', 'counts_for_insurance' => '1']))->assertSessionHasNoErrors();
        $component = PayrollComponent::where('code', 'test_allow')->firstOrFail();
        $this->assertFalse($component->is_taxable);
        $this->assertFalse($component->counts_for_insurance);
    }

    // ---- Tham số ------------------------------------------------------

    public function test_create_parameter_version_is_unverified_and_logged(): void
    {
        $this->actingAs($this->hr)->post(route('payroll-parameters.store'), $this->paramForm())->assertSessionHasNoErrors()->assertRedirect();

        $parameter = PayrollParameter::firstOrFail();
        $this->assertSame(10, $parameter->value);
        $this->assertNull($parameter->verified_at);
        $this->assertSame($this->hr->id, $parameter->created_by);
        $this->assertSame(1, Activity::where('log_name', 'payroll')->where('description', 'created_payroll_parameter')->count());
    }

    public function test_missing_legal_basis_is_rejected_with_422_for_json_requests(): void
    {
        $this->actingAs($this->admin)->postJson(route('payroll-parameters.store'), $this->paramForm(['legal_basis' => '']))->assertStatus(422)->assertJsonValidationErrors('legal_basis');
        $this->actingAs($this->admin)->post(route('payroll-parameters.store'), $this->paramForm(['legal_basis' => '  ']))->assertSessionHasErrors('legal_basis');
        $this->assertSame(0, PayrollParameter::count());
    }

    public function test_unknown_key_and_duplicate_effective_date_are_rejected(): void
    {
        $this->actingAs($this->admin)->post(route('payroll-parameters.store'), $this->paramForm(['key' => 'khong.ton.tai']))->assertSessionHasErrors('key');
        $this->actingAs($this->admin)->post(route('payroll-parameters.store'), $this->paramForm())->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('payroll-parameters.store'), $this->paramForm(['value' => '20']))->assertSessionHasErrors('effective_from');
        $this->assertSame(1, PayrollParameter::count());
    }

    public function test_value_is_validated_by_key_kind(): void
    {
        $post = fn (array $o) => $this->actingAs($this->admin)->post(route('payroll-parameters.store'), $this->paramForm($o));

        $post(['key' => 'insurance.reference_salary', 'value' => 'abc'])->assertSessionHasErrors('value');
        $post(['key' => 'insurance.reference_salary', 'value' => '-5'])->assertSessionHasErrors('value');
        $post(['key' => 'ot.rate_normal', 'value' => '5000'])->assertSessionHasErrors('value');
        $post(['key' => 'insurance.union_fund_rate', 'value' => '101'])->assertSessionHasErrors('value');
        $post(['key' => 'pit.exempt_ot_premium', 'value' => '2'])->assertSessionHasErrors('value');
        $post(['key' => 'insurance.unpaid_leave_skip_days', 'value' => '99'])->assertSessionHasErrors('value');
        $this->assertSame(0, PayrollParameter::count());

        $post(['key' => 'insurance.reference_salary', 'value' => '1.234.567'])->assertSessionHasNoErrors();
        $post(['key' => 'ot.rate_normal', 'value' => '150,5'])->assertSessionHasNoErrors();
        $post(['key' => 'pit.exempt_ot_premium', 'value' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(1234567, PayrollParameter::where('key', 'insurance.reference_salary')->value('value'));
        $this->assertSame('150.5', PayrollParameter::where('key', 'ot.rate_normal')->value('value'));
        $this->assertTrue(PayrollParameter::where('key', 'pit.exempt_ot_premium')->value('value'));
    }

    public function test_rates_and_lists_are_stored_in_canonical_form(): void
    {
        $post = fn (array $o) => $this->actingAs($this->admin)->post(route('payroll-parameters.store'), $this->paramForm($o));

        $post(['key' => 'region.minimum_wage', 'value_map' => ['I' => '100', 'II' => '90', 'III' => '80']])->assertSessionHasErrors('value_map.IV');
        $post(['key' => 'region.minimum_wage', 'value_map' => ['I' => '100', 'II' => '90', 'III' => '80', 'IV' => '70', 'V' => '1']])->assertSessionHasErrors('value_map');
        $post(['key' => 'night.window', 'value_map' => ['from' => '25:00', 'to' => '06:00']])->assertSessionHasErrors('value_map.from');
        $post(['key' => 'insurance.exempt_contract_types', 'value_text' => 'Part Time'])->assertSessionHasErrors('value_text');

        $post(['key' => 'region.minimum_wage', 'value_map' => ['I' => '100', 'II' => '90', 'III' => '80', 'IV' => '70']])->assertSessionHasNoErrors();
        $post(['key' => 'night.window', 'value_map' => ['from' => '22:00', 'to' => '06:00']])->assertSessionHasNoErrors();
        $post(['key' => 'insurance.exempt_contract_types', 'value_text' => "collaborator, probation\ncollaborator"])->assertSessionHasNoErrors();
        $this->assertSame(['I' => 100, 'II' => 90, 'III' => 80, 'IV' => 70], PayrollParameter::where('key', 'region.minimum_wage')->value('value'));
        $this->assertSame(['collaborator', 'probation'], PayrollParameter::where('key', 'insurance.exempt_contract_types')->value('value'));
    }

    public function test_brackets_must_ascend_and_only_last_may_be_open_ended(): void
    {
        $post = fn (string $text) => $this->actingAs($this->admin)->post(route('payroll-parameters.store'), $this->paramForm(['key' => 'pit.brackets', 'value' => null, 'value_text' => $text]));

        $post("10000000|5\n5000000|10\n|35")->assertSessionHasErrors('value_text');       // sai thứ tự
        $post("5000000|5\n5000000|10\n|35")->assertSessionHasErrors('value_text');       // trùng mức trần
        $post("5000000|5\n|10\n|35")->assertSessionHasErrors('value_text');              // bậc giữa để trống
        $post("5000000|5\n10000000|10")->assertSessionHasErrors('value_text');           // bậc cuối có trần
        $post("5000000|5\n10000000|abc\n|35")->assertSessionHasErrors('value_text');     // thuế suất sai
        $post("5000000|5\n10000000 10\n|35")->assertSessionHasErrors('value_text');      // sai định dạng
        $post('')->assertSessionHasErrors('value_text');
        $this->assertSame(0, PayrollParameter::count());

        $post("5000000|5\n10000000|10\n|35")->assertSessionHasNoErrors();
        $this->assertSame([['to' => 5000000, 'rate' => '5'], ['to' => 10000000, 'rate' => '10'], ['to' => null, 'rate' => '35']], PayrollParameter::firstOrFail()->value);
    }

    public function test_update_clears_verification_and_logs_old_and_new_values(): void
    {
        $parameter = $this->param(['verified_at' => now(), 'verified_by' => $this->admin2->id]);

        $this->actingAs($this->hr)->put(route('payroll-parameters.update', $parameter), ['effective_from' => '2026-01-01', 'legal_basis' => 'Căn cứ mới', 'value' => '25'])
            ->assertSessionHasNoErrors()->assertSessionHas('success');

        $parameter->refresh();
        $this->assertSame(25, $parameter->value);
        $this->assertNull($parameter->verified_at);
        $log = Activity::where('log_name', 'payroll')->where('description', 'updated_payroll_parameter')->firstOrFail();
        $this->assertSame(10, $log->properties['old']);
        $this->assertSame(25, $log->properties['new']);
        $this->assertTrue($log->properties['verification_cleared']);
    }

    public function test_update_cannot_change_key_or_scope(): void
    {
        $parameter = $this->param();
        $this->actingAs($this->admin)->put(route('payroll-parameters.update', $parameter), ['key' => 'ot.rate_normal', 'effective_from' => '2026-01-01', 'legal_basis' => 'x', 'value' => '5'])->assertSessionHasErrors('key');
        $this->actingAs($this->admin)->put(route('payroll-parameters.update', $parameter), ['branch_id' => $this->branchA->id, 'effective_from' => '2026-01-01', 'legal_basis' => 'x', 'value' => '5'])->assertSessionHasErrors('branch_id');
        $this->assertSame('payroll.rounding_unit', $parameter->refresh()->key);
    }

    public function test_locked_version_cannot_be_edited_or_deleted_through_the_ui(): void
    {
        $parameter = $this->param(['locked_at' => now()]);

        $this->actingAs($this->admin)->put(route('payroll-parameters.update', $parameter), ['effective_from' => '2026-01-01', 'legal_basis' => 'x', 'value' => '99'])->assertSessionHasErrors('parameter');
        $this->actingAs($this->admin)->delete(route('payroll-parameters.destroy', $parameter))->assertSessionHas('error');
        $this->assertSame(10, $parameter->refresh()->value);
        $this->assertNotNull(PayrollParameter::find($parameter->id));
    }

    public function test_delete_removes_unlocked_version_and_logs(): void
    {
        $parameter = $this->param();
        $this->actingAs($this->admin)->delete(route('payroll-parameters.destroy', $parameter))->assertSessionHas('success');
        $this->assertNull(PayrollParameter::find($parameter->id));
        $this->assertSame(1, Activity::where('log_name', 'payroll')->where('description', 'deleted_payroll_parameter')->count());
    }

    public function test_verify_requires_confirmation_tick_and_a_different_person(): void
    {
        $parameter = $this->param(['created_by' => $this->admin->id]);

        $this->actingAs($this->admin2)->post(route('payroll-parameters.verify', $parameter))->assertSessionHas('error');
        $this->assertFalse($parameter->refresh()->isVerified());

        $this->actingAs($this->admin)->post(route('payroll-parameters.verify', $parameter), ['confirm' => 1])->assertSessionHas('error'); // chính người tạo
        $this->assertFalse($parameter->refresh()->isVerified());

        $this->actingAs($this->admin2)->post(route('payroll-parameters.verify', $parameter), ['confirm' => 1])->assertSessionHas('success');
        $parameter->refresh();
        $this->assertTrue($parameter->isVerified());
        $this->assertSame($this->admin2->id, $parameter->verified_by);
    }

    public function test_verify_twice_is_idempotent_and_logs_once(): void
    {
        $parameter = $this->param();
        $this->actingAs($this->admin2)->post(route('payroll-parameters.verify', $parameter), ['confirm' => 1])->assertSessionHas('success');
        $stamp = $parameter->refresh()->verified_at;
        Carbon::setTestNow('2026-11-19 09:00:00');
        $this->actingAs($this->admin2)->post(route('payroll-parameters.verify', $parameter), ['confirm' => 1])->assertSessionHas('success');

        $this->assertEquals($stamp, $parameter->refresh()->verified_at);
        $this->assertSame(1, Activity::where('log_name', 'payroll')->where('description', 'verified_payroll_parameter')->count());
    }

    public function test_unverify_clears_the_confirmation_and_logs(): void
    {
        $parameter = $this->param(['verified_at' => now(), 'verified_by' => $this->admin2->id]);
        $this->actingAs($this->admin)->post(route('payroll-parameters.unverify', $parameter))->assertSessionHas('success');

        $this->assertFalse($parameter->refresh()->isVerified());
        $this->assertSame(1, Activity::where('log_name', 'payroll')->where('description', 'unverified_payroll_parameter')->count());
    }

    // ---- Cài đặt chi nhánh -------------------------------------------

    private function settingForm(array $o = []): array
    {
        return $o + ['wage_region' => 'II', 'standard_days_mode' => 'builder', 'standard_hours_per_day' => '8', 'payslip_question_days' => '5',
            'attendance_mismatch_threshold_days' => '0,5', 'require_timesheet_confirmation' => '1', '_modal' => 'edit-branch-payroll-setting', '_branch_id' => $this->branchA->id];
    }

    public function test_branch_setting_is_created_then_updated_and_logged(): void
    {
        $this->actingAs($this->hr)->put(route('payroll-branch-settings.update', $this->branchA), $this->settingForm())->assertSessionHasNoErrors()->assertSessionHas('success');
        $setting = PayrollBranchSetting::where('branch_id', $this->branchA->id)->firstOrFail();
        $this->assertSame('II', $setting->wage_region);
        $this->assertTrue($setting->require_timesheet_confirmation);
        $this->assertFalse($setting->require_separate_approver);
        $this->assertEquals(0.5, $setting->attendance_mismatch_threshold_days);

        $this->actingAs($this->hr)->put(route('payroll-branch-settings.update', $this->branchA), $this->settingForm(['wage_region' => 'III', 'pay_day' => '10']))->assertSessionHasNoErrors();
        $this->assertSame(1, PayrollBranchSetting::count());
        $this->assertSame('III', $setting->refresh()->wage_region);
        $this->assertSame(10, $setting->pay_day);
        $this->assertSame(2, Activity::where('log_name', 'payroll')->whereIn('description', ['created_payroll_branch_setting', 'updated_payroll_branch_setting'])->count());
    }

    public function test_branch_setting_validation(): void
    {
        $put = fn (array $o) => $this->actingAs($this->admin)->put(route('payroll-branch-settings.update', $this->branchA), $this->settingForm($o));

        $put(['wage_region' => 'V'])->assertSessionHasErrors('wage_region');
        $put(['wage_region' => ''])->assertSessionHasErrors('wage_region');
        $put(['standard_days_mode' => 'fixed'])->assertSessionHasErrors('standard_days_fixed');
        $put(['pay_day' => '40'])->assertSessionHasErrors('pay_day');
        $put(['standard_hours_per_day' => '30'])->assertSessionHasErrors('standard_hours_per_day');
        $this->assertSame(0, PayrollBranchSetting::count());

        $put(['standard_days_mode' => 'fixed', 'standard_days_fixed' => '26'])->assertSessionHasNoErrors();
        $this->assertEquals(26, PayrollBranchSetting::firstOrFail()->standard_days_fixed);
    }

    // ---- Nhật ký, seeder, quy tắc không hard-code ---------------------

    public function test_activity_log_page_hides_payroll_entries_without_payroll_permission(): void
    {
        $this->actingAs($this->admin)->post(route('payroll-parameters.store'), $this->paramForm())->assertSessionHasNoErrors();
        activity()->useLog('default')->log('ghi_chu_thuong');

        $viewer = User::factory()->create();
        Permission::firstOrCreate(['name' => 'view-activity-log', 'guard_name' => 'web']);
        $viewer->givePermissionTo('view-activity-log');
        $this->admin->givePermissionTo('view-activity-log');
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        $this->actingAs($viewer)->get(route('activity.log'))->assertOk()->assertSee('ghi_chu_thuong')->assertDontSee('created_payroll_parameter');
        $this->actingAs($this->admin)->get(route('activity.log'))->assertOk()->assertSee('created_payroll_parameter');
    }

    public function test_permissions_are_seeded_for_the_expected_roles(): void
    {
        $this->assertTrue($this->admin->can('verify-payroll-parameters'));
        $this->assertFalse($this->hr->can('verify-payroll-parameters'));
        $this->assertFalse($this->director->can('verify-payroll-parameters'));
        $this->assertTrue($this->director->can('view-payroll-settings'));
        $this->assertFalse($this->director->can('edit-payroll-settings'));
        $this->assertTrue($this->hr->can('edit-payroll-settings'));
        $this->assertFalse($this->staff->can('view-payroll-settings'));
        $this->assertSame(3, Permission::whereIn('name', PayrollSettingsPermissionsSeeder::PERMISSIONS)->count());
    }

    public function test_dev_seeder_creates_unverified_illustrative_parameters_for_every_config_key(): void
    {
        $this->assertSame(0, PayrollParameter::count());
        $this->seed(PayrollParameterDefaultsSeeder::class);
        $this->seed(PayrollParameterDefaultsSeeder::class); // idempotent

        $this->assertSame(count(config('payroll.parameters')), PayrollParameter::count());
        $this->assertSame(0, PayrollParameter::whereNotNull('verified_at')->count());
        $this->assertSame(0, PayrollParameter::where('legal_basis', '!=', PayrollParameterDefaultsSeeder::BASIS)->count());
        $this->assertEqualsCanonicalizing(array_keys(config('payroll.parameters')), PayrollParameter::pluck('key')->all());
    }

    public function test_dev_seeder_values_pass_the_same_schema_validation_as_user_input(): void
    {
        $schema = app(\App\Services\Hr\Payroll\ParameterSchema::class);
        foreach (PayrollParameterDefaultsSeeder::samples() as $key => $value) {
            $this->assertEquals($value, $schema->normalize($key, $schema->toForm($key, $value)), $key);
        }
    }

    public function test_application_code_contains_no_hardcoded_legal_numbers(): void
    {
        $pattern = '/(?<![\d.])(0\.08|0\.105|0\.015|0\.175|0\.215|11[.,_]?000[.,_]?000|4[.,_]?400[.,_]?000|2[.,_]?340[.,_]?000|4[.,_]?960[.,_]?000|1[.,_]?800[.,_]?000)(?![\d])/';
        $hits = [];
        foreach ([app_path(), config_path('payroll.php')] as $root) {
            $files = is_dir($root) ? new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) : [new \SplFileInfo($root)];
            foreach ($files as $file) {
                if ($file->getExtension() === 'php' && preg_match($pattern, (string) file_get_contents($file->getPathname()), $m)) {
                    $hits[] = $file->getPathname().' => '.$m[0];
                }
            }
        }
        $this->assertSame([], $hits, 'Số pháp lý phải nằm trong DB (payroll_parameters), không hard-code.');
    }
}
