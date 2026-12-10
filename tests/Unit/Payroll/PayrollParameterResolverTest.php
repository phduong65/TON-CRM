<?php

namespace Tests\Unit\Payroll;

use App\Models\Branch;
use App\Models\PayrollComponent;
use App\Models\PayrollParameter;
use App\Models\Setting;
use App\Models\User;
use App\Services\Hr\Payroll\Exceptions\MissingPayrollParameter;
use App\Services\Hr\Payroll\PayrollComponentCatalog;
use App\Services\Hr\Payroll\PayrollParameterResolver;
use App\Services\Hr\Payroll\PayrollParameterService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PayrollParameterResolverTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'payroll.rounding_unit';

    private Branch $branch;

    private User $creator;

    private User $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->branch = Branch::create(['name' => 'Chi nhánh A', 'code' => 'BRA', 'is_active' => true]);
        $this->creator = User::factory()->create();
        $this->other = User::factory()->create();
    }

    private function version(array $o = []): PayrollParameter
    {
        return PayrollParameter::create($o + ['key' => self::KEY, 'branch_id' => null, 'value' => 100, 'effective_from' => '2026-01-01',
            'legal_basis' => 'Căn cứ thử nghiệm', 'created_by' => $this->creator->id]);
    }

    private function resolver(): PayrollParameterResolver
    {
        return new PayrollParameterResolver;
    }

    public function test_branch_version_overrides_system_version(): void
    {
        $this->version(['value' => 100]);
        $this->version(['value' => 500, 'branch_id' => $this->branch->id]);

        $this->assertSame(500, $this->resolver()->resolve(self::KEY, $this->branch->id, '2026-06-01')->value);
        $this->assertSame(100, $this->resolver()->resolve(self::KEY, null, '2026-06-01')->value);
        $this->assertSame(100, $this->resolver()->resolve(self::KEY, 999, '2026-06-01')->value);
    }

    public function test_branch_version_not_yet_effective_falls_back_to_system(): void
    {
        $this->version(['value' => 100]);
        $this->version(['value' => 500, 'branch_id' => $this->branch->id, 'effective_from' => '2026-07-01']);

        $this->assertSame(100, $this->resolver()->resolve(self::KEY, $this->branch->id, '2026-06-30')->value);
        $this->assertSame(500, $this->resolver()->resolve(self::KEY, $this->branch->id, '2026-07-01')->value);
    }

    public function test_picks_version_by_effective_date_before_on_and_after(): void
    {
        $this->version(['value' => 1, 'effective_from' => '2026-01-01']);
        $this->version(['value' => 2, 'effective_from' => '2026-07-01']);

        $this->assertSame(1, $this->resolver()->resolve(self::KEY, null, '2026-06-30')->value);
        $this->assertSame(2, $this->resolver()->resolve(self::KEY, null, '2026-07-01')->value);
        $this->assertSame(2, $this->resolver()->resolve(self::KEY, null, '2026-12-31')->value);
        $this->expectException(MissingPayrollParameter::class);
        $this->resolver()->resolve(self::KEY, null, '2025-12-31');
    }

    public function test_missing_key_throws_and_never_falls_back_to_a_default(): void
    {
        $this->expectException(MissingPayrollParameter::class);
        $this->expectExceptionMessage('pit.personal_deduction');
        $this->resolver()->resolve('pit.personal_deduction', $this->branch->id, '2026-06-01');
    }

    public function test_resolve_many_uses_one_query_and_reports_the_missing_key(): void
    {
        $this->version();
        $this->version(['key' => 'ot.rate_normal', 'value' => '150']);

        \DB::flushQueryLog();
        \DB::enableQueryLog();
        $found = $this->resolver()->resolveMany([self::KEY, 'ot.rate_normal'], $this->branch->id, '2026-06-01');
        $queries = count(\DB::getQueryLog());
        \DB::disableQueryLog();

        $this->assertSame(1, $queries);
        $this->assertSame('150', $found['ot.rate_normal']->value);

        $this->expectException(MissingPayrollParameter::class);
        $this->resolver()->resolveMany([self::KEY, 'ot.rate_rest'], null, '2026-06-01');
    }

    public function test_dto_carries_version_and_verification_state(): void
    {
        $row = $this->version();
        $dto = $this->resolver()->resolve(self::KEY, null, '2026-06-01');
        $this->assertSame($row->id, $dto->versionId);
        $this->assertFalse($dto->verified);

        $row->update(['verified_at' => now(), 'verified_by' => $this->other->id]);
        $this->assertTrue($this->resolver()->resolve(self::KEY, null, '2026-06-01')->verified);
    }

    public function test_unverified_for_lists_only_effective_unverified_parameters(): void
    {
        $this->version(['value' => 1, 'effective_from' => '2026-01-01', 'verified_at' => now()]);
        $this->version(['key' => 'ot.rate_normal', 'value' => '150']);
        $this->version(['key' => 'ot.rate_rest', 'value' => '200', 'effective_from' => '2027-01-01']);

        $unverified = $this->resolver()->unverifiedFor(null, '2026-06-01');
        $this->assertSame(['ot.rate_normal'], array_keys($unverified));
    }

    public function test_branch_key_is_assigned_automatically(): void
    {
        $this->assertSame(0, $this->version()->branch_key);
        $this->assertSame($this->branch->id, $this->version(['branch_id' => $this->branch->id])->branch_key);
    }

    public function test_editing_a_verified_version_clears_verification(): void
    {
        $service = new PayrollParameterService;
        $row = $this->version(['verified_at' => now(), 'verified_by' => $this->other->id]);

        $service->update($row, ['value' => 200, 'effective_from' => '2026-01-01', 'legal_basis' => 'Căn cứ thử nghiệm', 'note' => null], $this->creator);

        $row->refresh();
        $this->assertSame(200, $row->value);
        $this->assertNull($row->verified_at);
        $this->assertNull($row->verified_by);
    }

    public function test_saving_unchanged_content_keeps_verification(): void
    {
        $service = new PayrollParameterService;
        $row = $this->version(['verified_at' => now(), 'verified_by' => $this->other->id]);

        $service->update($row, ['value' => 100, 'effective_from' => '2026-01-01', 'legal_basis' => 'Căn cứ thử nghiệm', 'note' => null], $this->creator);

        $this->assertNotNull($row->refresh()->verified_at);
    }

    public function test_locked_version_cannot_be_updated_or_deleted(): void
    {
        $service = new PayrollParameterService;
        $row = $this->version(['locked_at' => now()]);

        try {
            $service->update($row, ['value' => 999, 'effective_from' => '2026-01-01', 'legal_basis' => 'x', 'note' => null], $this->creator);
            $this->fail('Phải chặn sửa phiên bản đã khoá');
        } catch (ValidationException) {
            $this->addToAssertionCount(1);
        }
        try {
            $service->delete($row);
            $this->fail('Phải chặn xoá phiên bản đã khoá');
        } catch (ValidationException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame(100, $row->refresh()->value);
    }

    public function test_verifier_must_differ_from_creator_by_default(): void
    {
        $service = new PayrollParameterService;
        $row = $this->version();

        $this->assertTrue($service->requireSeparateVerifier());
        $this->expectException(ValidationException::class);
        $service->verify($row, $this->creator);
    }

    public function test_same_person_may_verify_when_policy_is_switched_off(): void
    {
        Setting::setValue('payroll.require_separate_verifier', '0');
        $service = new PayrollParameterService;
        $row = $this->version();

        $this->assertFalse($service->requireSeparateVerifier());
        $this->assertTrue($service->verify($row, $this->creator));
    }

    public function test_verify_twice_is_idempotent(): void
    {
        $service = new PayrollParameterService;
        $row = $this->version();

        $this->assertTrue($service->verify($row, $this->other));
        $stamp = $row->refresh()->verified_at;
        $this->assertFalse($service->verify($row, $this->other));
        $this->assertEquals($stamp, $row->refresh()->verified_at);
        $this->assertSame($this->other->id, $row->verified_by);
    }

    public function test_create_version_rejects_duplicate_effective_date(): void
    {
        $service = new PayrollParameterService;
        $service->createVersion(['key' => self::KEY, 'branch_id' => null, 'value' => 1, 'effective_from' => '2026-03-01', 'legal_basis' => 'x', 'note' => null], $this->creator);

        $this->expectException(ValidationException::class);
        $service->createVersion(['key' => self::KEY, 'branch_id' => null, 'value' => 2, 'effective_from' => '2026-03-01', 'legal_basis' => 'x', 'note' => null], $this->creator);
    }

    public function test_catalog_branch_component_overrides_system_component_and_matches_contract_names(): void
    {
        $catalog = new PayrollComponentCatalog;
        $system = $catalog->forBranch($this->branch->id);
        $this->assertArrayHasKey('meal', $system->all());

        PayrollComponent::create(['branch_id' => $this->branch->id, 'code' => 'meal', 'name' => 'Ăn ca chi nhánh', 'group' => 'allowance', 'calc_type' => 'per_workday']);
        $this->assertSame('Ăn ca chi nhánh', $catalog->forBranch($this->branch->id)->get('meal')->name);
        $this->assertSame('Ăn ca', $catalog->forBranch(null)->get('meal')->name);

        $this->assertSame('transport', $catalog->matchContractAllowance('  XĂNG XE đi lại ')->code);
        $this->assertSame('phone', $catalog->matchContractAllowance('Điện thoại')->code);
        $this->assertNull($catalog->matchContractAllowance('Không có khoản này'));
    }

    public function test_contract_default_allowances_all_map_to_a_component(): void
    {
        $catalog = new PayrollComponentCatalog;
        foreach (\App\Models\EmployeeContract::DEFAULT_ALLOWANCES as $allowance) {
            $this->assertNotNull($catalog->matchContractAllowance($allowance['name']), $allowance['name']);
        }
    }

    public function test_migrations_create_no_legal_parameters(): void
    {
        $this->assertSame(0, PayrollParameter::count());
        $this->assertGreaterThan(0, PayrollComponent::count());
    }
}
