<?php

namespace Tests\Feature\Reviews;

use App\Models\Regulation;
use App\Models\RewardType;
use App\Models\Setting;
use App\Models\User;
use App\Models\Violation;
use App\Services\Reviews\ReviewSettings;
use Database\Seeders\ReviewIntegrationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ReviewIntegrationSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_migration_seeds_system_data(): void
    {
        $user = User::where('email', ReviewIntegrationSeeder::SYSTEM_USER_EMAIL)->first();

        $this->assertNotNull($user);
        $this->assertSame('Hệ thống tích hợp', $user->name);
        $this->assertSame('inactive', $user->status);
        $this->assertCount(0, $user->roles);
        $this->assertSame((string) $user->id, Setting::getValue('integration_system_user_id'));

        $regulation = Regulation::where('name', ReviewIntegrationSeeder::REGULATION_NAME)->first();
        $this->assertNotNull($regulation);
        $this->assertSame(count(ReviewIntegrationSeeder::VIOLATIONS), Violation::where('regulation_id', $regulation->id)->count());
        $this->assertSame(1, RewardType::where('name', 'Khách đánh giá 5★')->count());
        $this->assertSame(1, RewardType::where('name', 'Thưởng sao TB tháng')->count());
        foreach (['view-customer-reviews', 'manage-customer-reviews', 'manage-review-settings'] as $permission) {
            $this->assertNotNull(Permission::where('name', $permission)->first());
        }
    }

    public function test_default_settings_match_spec(): void
    {
        $settings = app(ReviewSettings::class);

        $this->assertTrue($settings->enabled());
        $this->assertSame(5, $settings->int('review_good_min_rating'));
        $this->assertSame(5, $settings->int('review_good_points'));
        $this->assertSame(3, $settings->int('review_bad_max_rating'));
        $this->assertSame(10, $settings->int('review_bad_points'));
        $this->assertSame(0, $settings->int('review_no_scan_points'));
        $this->assertSame('none', $settings->get('review_no_scan_mode'));
        $this->assertSame('each', $settings->get('review_team_penalty_mode'));
        $this->assertSame(['call_ack', 'most_served', 'closed_by', 'paid_by'], $settings->attributionPriority());
        $this->assertSame('hold', $settings->get('review_unassigned_policy'));
        $this->assertSame(20, $settings->int('review_daily_penalty_cap'));
        $this->assertSame(15, $settings->int('review_daily_reward_cap'));
        $this->assertSame('food', $settings->tagCategoryMap()['food_cold']);
        $this->assertSame('drink', $settings->tagCategoryMap()['drink_issue']);
        $this->assertNull($settings->tagCategoryMap()['price']);
        $this->assertNotNull($settings->violationIdFor('food'));
        $this->assertNotNull($settings->rewardTypeId('good'));
    }

    public function test_seeder_is_idempotent_and_keeps_admin_edits(): void
    {
        Setting::where('key', 'review_bad_points')->update(['value' => '7']);
        ReviewSettings::forget();

        (new ReviewIntegrationSeeder())->run();
        (new ReviewIntegrationSeeder())->run();

        $this->assertSame(1, User::where('email', ReviewIntegrationSeeder::SYSTEM_USER_EMAIL)->count());
        $this->assertSame(1, Regulation::where('name', ReviewIntegrationSeeder::REGULATION_NAME)->count());
        $this->assertSame(count(ReviewIntegrationSeeder::VIOLATIONS), Violation::where('name', 'like', '%Đánh giá khách%')->orWhere('name', 'Khách không quét đánh giá')->count());
        $this->assertSame(1, RewardType::where('name', 'Khách đánh giá 5★')->count());
        $this->assertSame('7', Setting::getValue('review_bad_points'));
        $this->assertSame(1, Setting::where('key', 'review_daily_penalty_cap')->count());
    }

    public function test_permissions_are_granted_to_expected_roles(): void
    {
        foreach (['admin', 'director', 'manager', 'hr', 'employee'] as $name) {
            Role::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        (new ReviewIntegrationSeeder())->run();
        (new ReviewIntegrationSeeder())->run();

        $has = fn (string $role, string $perm) => Role::findByName($role)->hasPermissionTo($perm);
        foreach (['admin', 'director', 'manager', 'hr'] as $role) {
            $this->assertTrue($has($role, 'view-customer-reviews'), "$role view");
        }
        $this->assertFalse($has('employee', 'view-customer-reviews'));
        $this->assertTrue($has('admin', 'manage-customer-reviews'));
        $this->assertTrue($has('manager', 'manage-customer-reviews'));
        $this->assertFalse($has('hr', 'manage-customer-reviews'));
        $this->assertFalse($has('director', 'manage-customer-reviews'));
        $this->assertTrue($has('admin', 'manage-review-settings'));
        $this->assertFalse($has('manager', 'manage-review-settings'));
    }

    public function test_cache_is_cleared_automatically_when_setting_is_saved(): void
    {
        $settings = app(ReviewSettings::class);
        $this->assertSame(10, $settings->int('review_bad_points'));

        Setting::setValue('review_bad_points', '3');

        $this->assertSame(3, $settings->int('review_bad_points'));
    }
}
