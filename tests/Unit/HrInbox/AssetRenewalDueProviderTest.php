<?php

namespace Tests\Unit\HrInbox;

use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\Branch;
use App\Models\Team;
use App\Models\User;
use App\Services\Hr\Inbox\HrInboxService;
use App\Services\Hr\Inbox\Providers\AssetRenewalDueProvider;

class AssetRenewalDueProviderTest extends InboxTestCase
{
    private AssetCategory $software;

    protected function setUp(): void
    {
        parent::setUp();
        $this->software = AssetCategory::create(['name' => 'Phần mềm', 'type' => 'digital', 'is_active' => true]);
    }

    private function software(string $code, ?string $renewalOn, array $o = []): Asset
    {
        return Asset::create($o + ['code' => $code, 'name' => 'Phần mềm '.$code, 'asset_category_id' => $this->software->id, 'type' => 'digital', 'branch_id' => $this->branch->id,
            'status' => 'stock', 'seats' => 3, 'renewal_date' => $renewalOn, 'renewal_cycle_months' => 12]);
    }

    public function test_severity_depends_on_distance_to_renewal_date(): void
    {
        // Hôm nay 2026-11-18
        $overdue = $this->software('S-1', '2026-11-10');
        $soon = $this->software('S-2', '2026-11-22');
        $edge = $this->software('S-3', '2026-11-25');
        $later = $this->software('S-4', '2026-12-10');

        $tasks = $this->run_(AssetRenewalDueProvider::class)->keyBy(fn ($t) => (int) explode(':', $t->key)[1]);

        $this->assertCount(4, $tasks);
        $this->assertSame('urgent', $tasks[$overdue->id]->severity);
        $this->assertSame('action', $tasks[$soon->id]->severity);
        $this->assertSame('action', $tasks[$edge->id]->severity);
        $this->assertSame('watch', $tasks[$later->id]->severity);
        $this->assertSame("asset_renewal:{$overdue->id}:2026-11-10", $tasks[$overdue->id]->key);
        $this->assertNull($tasks[$soon->id]->employeeId);
        $this->assertSame($this->branch->id, $tasks[$soon->id]->branchId);
        $this->assertSame('Branch A', $tasks[$soon->id]->branchName);
    }

    public function test_far_physical_disposed_lost_and_undated_assets_are_ignored(): void
    {
        $this->software('S-10', '2027-03-01');
        $this->software('S-11', '2026-11-20', ['status' => 'disposed']);
        $this->software('S-12', '2026-11-20', ['status' => 'lost']);
        $this->software('S-13', null);
        Asset::create(['code' => 'P-1', 'name' => 'Máy', 'asset_category_id' => AssetCategory::create(['name' => 'Máy', 'type' => 'physical', 'is_active' => true])->id,
            'type' => 'physical', 'branch_id' => $this->branch->id, 'status' => 'stock', 'renewal_date' => '2026-11-20']);

        $this->assertCount(0, $this->run_(AssetRenewalDueProvider::class));
    }

    public function test_days_param_override_changes_window(): void
    {
        $this->software('S-20', '2027-01-20'); // 63 ngày

        $this->assertCount(0, $this->run_(AssetRenewalDueProvider::class));
        $this->assertCount(1, $this->run_(AssetRenewalDueProvider::class, ['days' => 90]));
    }

    public function test_renewing_changes_the_task_key(): void
    {
        $asset = $this->software('S-30', '2026-11-22');
        $first = $this->run_(AssetRenewalDueProvider::class)->first()->key;

        $asset->update(['renewal_date' => '2026-11-24']);
        $second = $this->run_(AssetRenewalDueProvider::class)->first()->key;

        $this->assertNotSame($first, $second);
        $this->assertSame("asset_renewal:{$asset->id}:2026-11-24", $second);
        $asset->update(['renewal_date' => '2027-12-24']);
        $this->assertCount(0, $this->run_(AssetRenewalDueProvider::class));
    }

    public function test_branch_scope_is_applied_to_non_all_branch_users(): void
    {
        $this->software('S-40', '2026-11-20');
        $other = Branch::create(['name' => 'Branch Z', 'code' => 'BZ', 'is_active' => true]);
        $team = Team::create(['branch_id' => $other->id, 'name' => 'Team Z', 'code' => 'TZ', 'is_active' => true, 'is_office' => true]);
        $manager = User::factory()->create();
        $manager->assignRole('manager');
        $this->emp(['user_id' => $manager->id, 'branch_id' => $other->id, 'team_id' => $team->id]);

        $this->assertCount(0, $this->run_(AssetRenewalDueProvider::class, [], $manager));
        $this->assertCount(1, $this->run_(AssetRenewalDueProvider::class));
    }

    public function test_param_rule_and_registration(): void
    {
        $service = new HrInboxService;
        $provider = $service->providers()['asset_renewal_due'];

        $this->assertSame(['days' => 30], $provider->defaults()['params']);
        $this->assertSame('integer|min:1|max:180', $provider->paramRules()['days']['rules']);
        $this->assertTrue($service->effective($provider)['enabled']);
    }
}
