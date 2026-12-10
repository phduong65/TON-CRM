<?php

namespace Tests\Unit\HrInbox;

use App\Models\Asset;
use App\Models\AssetAssignment;
use App\Models\AssetCategory;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\Team;
use App\Models\User;
use App\Services\Hr\Assets\AssetHandoverService;
use App\Services\Hr\Inbox\Providers\ResignedHoldingAssetsProvider;
use Database\Seeders\AssetPermissionsSeeder;

class ResignedHoldingAssetsProviderTest extends InboxTestCase
{
    private AssetCategory $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AssetPermissionsSeeder::class);
        $this->category = AssetCategory::create(['name' => 'Máy tính', 'type' => 'physical', 'is_active' => true]);
    }

    private function asset(string $code): Asset
    {
        return Asset::create(['code' => $code, 'name' => 'Tài sản '.$code, 'asset_category_id' => $this->category->id, 'type' => 'physical', 'branch_id' => $this->branch->id, 'status' => 'stock']);
    }

    /** Giao tài sản rồi cho nhân viên nghỉ việc. */
    private function resignedHolding(array $codes, string $resignedOn = '2026-11-10'): Employee
    {
        $e = $this->emp();
        $assets = array_map(fn ($c) => $this->asset($c)->id, $codes);
        app(AssetHandoverService::class)->handover($this->admin, $e, $assets, ['issued_on' => '2026-10-01', 'condition_out' => 'Tốt']);
        $e->update(['is_active' => false, 'resigned_on' => $resignedOn]);

        return $e;
    }

    public function test_resigned_employee_holding_asset_is_reported_as_urgent(): void
    {
        $e = $this->resignedHolding(['A-1']);
        $assignmentId = AssetAssignment::firstOrFail()->id;

        $tasks = $this->run_(ResignedHoldingAssetsProvider::class);

        $this->assertCount(1, $tasks);
        $this->assertSame("asset_return:{$e->id}:{$assignmentId}", $tasks[0]->key);
        $this->assertSame('urgent', $tasks[0]->severity);
        $this->assertSame('resigned_holding_assets', $tasks[0]->type);
        $this->assertSame('2026-11-10', $tasks[0]->dueDate->toDateString());
        $this->assertSame('assign-assets', $tasks[0]->actionPermission);
        $this->assertStringContainsString('tab=holders', $tasks[0]->actionUrl);
        $this->assertStringContainsString("employee_id={$e->id}", $tasks[0]->actionUrl);
    }

    public function test_one_task_per_employee_and_key_changes_when_holdings_change(): void
    {
        $e = $this->resignedHolding(['B-1', 'B-2']);
        $ids = AssetAssignment::orderBy('id')->pluck('id');

        $before = $this->run_(ResignedHoldingAssetsProvider::class);
        $this->assertCount(1, $before);
        $this->assertSame("asset_return:{$e->id}:{$ids[0]}-{$ids[1]}", $before[0]->key);

        app(AssetHandoverService::class)->return($this->admin, $e, [$ids[0]], ['returned_on' => '2026-11-12', 'condition_in' => 'Tốt', 'status_after' => 'stock']);
        $after = $this->run_(ResignedHoldingAssetsProvider::class);

        $this->assertCount(1, $after);
        $this->assertSame("asset_return:{$e->id}:{$ids[1]}", $after[0]->key);
    }

    public function test_fully_returned_or_active_holders_are_ignored(): void
    {
        $returned = $this->resignedHolding(['C-1']);
        app(AssetHandoverService::class)->return($this->admin, $returned, [AssetAssignment::firstOrFail()->id], ['returned_on' => '2026-11-12', 'condition_in' => 'Tốt', 'status_after' => 'stock']);
        $active = $this->emp();
        app(AssetHandoverService::class)->handover($this->admin, $active, [$this->asset('C-2')->id], ['issued_on' => '2026-10-01', 'condition_out' => 'Tốt']);

        $this->assertCount(0, $this->run_(ResignedHoldingAssetsProvider::class));
    }

    public function test_manager_of_another_branch_does_not_see_it(): void
    {
        $this->resignedHolding(['D-1']);
        $other = Branch::create(['name' => 'Branch Z', 'code' => 'BZ', 'is_active' => true]);
        $team = Team::create(['branch_id' => $other->id, 'name' => 'Team Z', 'code' => 'TZ', 'is_active' => true, 'is_office' => true]);
        $manager = User::factory()->create();
        $manager->assignRole('manager');
        $this->emp(['user_id' => $manager->id, 'branch_id' => $other->id, 'team_id' => $team->id]);

        $this->assertCount(0, $this->run_(ResignedHoldingAssetsProvider::class, [], $manager));
        $this->assertCount(1, $this->run_(ResignedHoldingAssetsProvider::class));
    }

    public function test_provider_is_registered_and_enabled_by_default(): void
    {
        $service = new \App\Services\Hr\Inbox\HrInboxService;

        $this->assertArrayHasKey('resigned_holding_assets', $service->providers());
        $this->assertTrue($service->effective($service->providers()['resigned_holding_assets'])['enabled']);
        $this->assertSame('asset', $service->providers()['resigned_holding_assets']->category());
        $this->assertArrayHasKey('asset', config('hr-inbox.categories'));
    }
}
