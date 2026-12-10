<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\AssetAssignment;
use App\Models\AssetCategory;
use App\Models\AssetHandoverDocument;
use App\Models\Employee;
use App\Models\User;
use App\Services\Hr\Inbox\HrInboxService;
use Database\Seeders\AssetPermissionsSeeder;
use Database\Seeders\HrDotASampleSeeder;
use Database\Seeders\HrDotBSampleSeeder;
use Database\Seeders\HrFoundationPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Tests\TestCase;

/** Seeder mẫu Đợt B (M5) phải chạy được trên SQLite và idempotent. */
class AssetSampleSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Bus::fake();
        $this->seed(HrFoundationPermissionsSeeder::class);
        $this->seed(AssetPermissionsSeeder::class);
        $this->seed(HrDotASampleSeeder::class);
    }

    public function test_seeder_creates_consistent_data_and_is_idempotent(): void
    {
        $this->seed(HrDotBSampleSeeder::class);
        $snapshot = fn () => [AssetCategory::count(), Asset::count(), AssetAssignment::count(), AssetHandoverDocument::count()];
        $first = $snapshot();

        $this->assertSame(3, $first[0]);
        $this->assertSame(12, $first[1]);
        $this->assertSame(10, AssetAssignment::whereNull('returned_on')->count());
        $this->assertSame(2, AssetAssignment::whereNotNull('returned_on')->count());
        $this->assertSame(1, Asset::where('type', 'digital')->where('renewal_date', '<', today()->toDateString())->count());

        // Mỗi tài sản vật lý đang dùng đúng 1 người giữ; tài sản đang dùng luôn có lượt giao mở
        foreach (Asset::where('type', 'physical')->get() as $asset) {
            $open = $asset->openAssignments()->count();
            $this->assertLessThanOrEqual(1, $open, $asset->code);
            $this->assertSame($asset->status === 'in_use', $open === 1, $asset->code);
        }
        $this->assertSame('in_use', Asset::where('code', 'SW-DSE-001')->value('status'));

        $this->seed(HrDotBSampleSeeder::class);
        $this->assertSame($first, $snapshot());
    }

    public function test_resigned_employee_holds_asset_and_inbox_surfaces_it(): void
    {
        $this->seed(HrDotBSampleSeeder::class);
        $resigned = Employee::where('code', 'DA-KT03')->firstOrFail();
        $this->assertFalse($resigned->is_active);
        $this->assertSame(1, $resigned->openAssetAssignments()->count());

        $admin = User::where('email', 'admin_dota@pcrm.test')->firstOrFail();
        $types = (new HrInboxService)->allTasks($admin)->pluck('type');

        $this->assertContains('resigned_holding_assets', $types->all());
        $this->assertContains('asset_renewal_due', $types->all());
    }
}
