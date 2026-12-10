<?php

namespace Tests\Unit\HrInbox;

use App\Models\Branch;
use App\Models\HrAlertRule;
use App\Models\PayrollParameter;
use App\Models\Team;
use App\Models\User;
use App\Services\Hr\Inbox\HrInboxService;
use App\Services\Hr\Inbox\Providers\PayrollParametersUnverifiedProvider;
use Database\Seeders\PayrollSettingsPermissionsSeeder;

class PayrollParametersUnverifiedProviderTest extends InboxTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PayrollSettingsPermissionsSeeder::class);
    }

    private function param(array $o = []): PayrollParameter
    {
        return PayrollParameter::create($o + ['key' => 'payroll.rounding_unit', 'branch_id' => null, 'value' => 10, 'effective_from' => '2026-01-01',
            'legal_basis' => 'Căn cứ thử nghiệm', 'created_by' => $this->admin->id]);
    }

    public function test_unverified_effective_parameter_raises_urgent_task_without_amounts(): void
    {
        $p = $this->param(['value' => 123456789]);
        $tasks = $this->run_(PayrollParametersUnverifiedProvider::class);

        $this->assertCount(1, $tasks);
        $task = $tasks->first();
        $this->assertSame("payroll_params:{$p->id}", $task->key);
        $this->assertSame('urgent', $task->severity);
        $this->assertSame('payroll_params_unverified', $task->type);
        $this->assertStringNotContainsString('123456789', $task->title.$task->description.$task->basis);
        $this->assertStringContainsString('Đơn vị làm tròn', $task->title);
    }

    public function test_not_raised_when_verified_or_outside_window(): void
    {
        $this->param(['verified_at' => now(), 'verified_by' => $this->admin->id]);
        $this->param(['key' => 'ot.rate_normal', 'value' => '150', 'effective_from' => '2026-12-19']); // sau cửa sổ 30 ngày
        $this->assertCount(0, $this->run_(PayrollParametersUnverifiedProvider::class));
    }

    public function test_upcoming_version_within_window_is_raised(): void
    {
        $this->param(['verified_at' => now(), 'verified_by' => $this->admin->id]);
        $future = $this->param(['effective_from' => '2026-12-01']);
        $tasks = $this->run_(PayrollParametersUnverifiedProvider::class);

        $this->assertSame(["payroll_params:{$future->id}"], $tasks->pluck('key')->all());
    }

    public function test_superseded_unverified_version_is_not_raised(): void
    {
        $this->param(['effective_from' => '2026-01-01']); // cũ, chưa xác nhận nhưng đã bị bản mới thay
        $this->param(['effective_from' => '2026-06-01', 'verified_at' => now(), 'verified_by' => $this->admin->id]);
        $this->assertCount(0, $this->run_(PayrollParametersUnverifiedProvider::class));
    }

    public function test_hidden_from_users_without_view_permission(): void
    {
        $this->param();
        $staff = User::factory()->create();
        $staff->assignRole('staff');
        $this->assertCount(0, $this->run_(PayrollParametersUnverifiedProvider::class, [], $staff));
        $this->assertCount(1, $this->run_(PayrollParametersUnverifiedProvider::class));
    }

    public function test_branch_scoped_user_sees_only_own_branch_parameters(): void
    {
        $other = Branch::create(['name' => 'Branch Z', 'code' => 'BZ', 'is_active' => true]);
        $team = Team::create(['branch_id' => $other->id, 'name' => 'Team Z', 'code' => 'TZ', 'is_active' => true, 'is_office' => true]);
        $director = User::factory()->create();
        $director->assignRole('director');
        $this->emp(['user_id' => $director->id, 'branch_id' => $other->id, 'team_id' => $team->id]);

        $this->param(); // toàn hệ thống
        $this->param(['branch_id' => $this->branch->id, 'key' => 'ot.rate_rest', 'value' => '200']);
        $mine = $this->param(['branch_id' => $other->id, 'key' => 'ot.rate_holiday', 'value' => '300']);

        $this->assertSame(["payroll_params:{$mine->id}"], $this->run_(PayrollParametersUnverifiedProvider::class, [], $director)->pluck('key')->all());
        $this->assertCount(3, $this->run_(PayrollParametersUnverifiedProvider::class));
    }

    public function test_registration_enabled_by_default_and_rule_can_disable_it(): void
    {
        $this->param();
        $service = new HrInboxService;
        $provider = $service->providers()['payroll_params_unverified'];

        $this->assertTrue($service->effective($provider)['enabled']);
        $this->assertSame('payroll', $provider->category());
        $this->assertArrayHasKey('payroll', config('hr-inbox.categories'));
        $this->assertSame('payroll_params_unverified', HrInboxService::KEY_PREFIXES['payroll_params']);
        $this->assertCount(1, $service->allTasks($this->admin)->where('type', 'payroll_params_unverified'));

        HrAlertRule::create(['type' => 'payroll_params_unverified', 'is_enabled' => false, 'params' => []]);
        $this->assertCount(0, (new HrInboxService)->allTasks($this->admin)->where('type', 'payroll_params_unverified'));
    }

    public function test_query_count_is_constant(): void
    {
        $count = function () {
            \DB::flushQueryLog();
            \DB::enableQueryLog();
            $this->run_(PayrollParametersUnverifiedProvider::class);
            $n = count(\DB::getQueryLog());
            \DB::disableQueryLog();

            return $n;
        };
        $this->param();
        $this->param(['key' => 'ot.rate_normal', 'value' => '5', 'branch_id' => $this->branch->id]);
        $count(); // khởi động: nạp cache quyền một lần
        $small = $count();
        foreach (['ot.rate_rest', 'ot.rate_holiday', 'night.premium_rate', 'pit.flat_rate'] as $key) {
            $this->param(['key' => $key, 'value' => '5', 'branch_id' => $this->branch->id]);
        }
        $this->assertSame($small, $count());
        $this->assertLessThanOrEqual(4, $small);
    }
}
