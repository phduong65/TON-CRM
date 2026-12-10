<?php

namespace Tests\Feature\Reviews;

use App\Models\CustomerReview;
use App\Models\CustomerReviewEffect;
use App\Models\Penalty;
use App\Models\Reward;
use App\Models\Setting;
use App\Models\User;
use App\Services\Reviews\CustomerReviewScoringService;
use App\Services\Reviews\ReviewSettings;
use Spatie\Permission\Models\Permission;

/**
 * Các sửa sau review: chia điểm split, scoring_key no_scan, người miễn chấm điểm khi phạt,
 * cache settings, validate, comment, JSON lỗi.
 *
 * Giới hạn: SQLite in-memory không mô phỏng được request song song thật (REPEATABLE READ / FOR UPDATE),
 * nên việc đọc có khoá trong usedToday() chỉ được kiểm gián tiếp (logic cắt trần tuần tự ở CustomerReviewIngestTest).
 */
class CustomerReviewHardeningTest extends ReviewTestCase
{
    public function test_split_shares_always_sum_to_points(): void
    {
        $svc = app(CustomerReviewScoringService::class);

        $this->assertSame([4, 3, 3], $svc->shares(10, 3, true));
        $this->assertSame(array_merge(array_fill(0, 10, 1), array_fill(0, 5, 0)), $svc->shares(10, 15, true));
        $this->assertSame([10], $svc->shares(10, 1, true));
        $this->assertSame([10, 10, 10], $svc->shares(10, 3, false));
        $this->assertSame([], $svc->shares(10, 0, true));
        foreach ([[10, 3], [10, 15], [7, 4], [10, 10], [1, 5]] as [$p, $n]) {
            $this->assertSame($p, array_sum($svc->shares($p, $n, true)));
        }
    }

    public function test_split_mode_end_to_end_gives_4_3_3(): void
    {
        $cook3 = $this->makeEmployee('NV0203', 'Đầu Bếp D', $this->kitchenTeam);
        $this->mapReason('food');
        foreach ([$this->cook, $this->cook2, $cook3] as $c) {
            $this->putOnShift($c);
        }
        $this->setting('review_team_penalty_mode', 'split');

        $response = $this->signedPost($this->payload(['review' => ['reason_category' => 'food']]))->assertOk();

        $this->assertSame([-4, -3, -3], array_column($response->json('effects'), 'points'));
        $this->assertSame(-10, CustomerReview::first()->points_total);
    }

    public function test_exempt_top_candidate_blocks_penalty_instead_of_falling_through(): void
    {
        $adminUser = User::factory()->create();
        $adminUser->assignRole('admin');
        $exempt = $this->makeEmployee('NV0900', 'Quản trị', $this->serviceTeam);
        $exempt->update(['user_id' => $adminUser->id]);

        $response = $this->signedPost($this->payload(['served_by' => [
            ['employee_code' => 'NV0900', 'role' => 'call_ack'],
            ['employee_code' => 'NV0123', 'role' => 'most_served'],
        ]]))->assertOk();

        $response->assertJson(['status' => 'unassigned', 'effects' => []]);
        $this->assertSame(0, Penalty::count());
        $this->assertNull($this->monthly($this->waiter));
    }

    public function test_exempt_top_candidate_is_skipped_for_rewards(): void
    {
        $adminUser = User::factory()->create();
        $adminUser->assignRole('admin');
        $exempt = $this->makeEmployee('NV0900', 'Quản trị', $this->serviceTeam);
        $exempt->update(['user_id' => $adminUser->id]);

        $response = $this->signedPost($this->payload([
            'review'    => ['rating' => 5, 'reason_category' => null, 'issue_tags' => []],
            'served_by' => [
                ['employee_code' => 'NV0900', 'role' => 'call_ack'],
                ['employee_code' => 'NV0123', 'role' => 'most_served'],
            ],
        ]))->assertOk();

        $this->assertSame('NV0123', $response->json('effects.0.employee_code'));
        $this->assertSame(1, Reward::count());
    }

    public function test_no_scan_has_its_own_scoring_key_and_does_not_block_real_review(): void
    {
        $this->setting('review_no_scan_points', 10);
        $this->setting('review_no_scan_mode', 'served_by');
        $noScan = fn (string $sid) => $this->payload([
            'event_type'    => 'customer_review.no_scan',
            'table_session' => ['id' => $sid],
            'review'        => ['source' => 'no_scan', 'rating' => null, 'reason_category' => null, 'issue_tags' => [], 'no_scan_reason' => 'expired'],
        ]);

        $this->signedPost($noScan('S-1'))->assertOk()->assertJson(['status' => 'scored']);
        $this->signedPost($noScan('S-1'))->assertOk()->assertJson(['status' => 'duplicate_session', 'effects' => []]);
        $this->assertSame(1, Penalty::count());
        $this->assertSame('pss:S-1:no_scan', CustomerReview::orderBy('id')->first()->scoring_key);

        // Review thật của cùng phiên đến sau vẫn được tính.
        $this->signedPost($this->payload(['table_session' => ['id' => 'S-1']]))->assertOk()->assertJson(['status' => 'scored']);
        $this->assertSame(2, Penalty::count());
    }

    public function test_no_scan_with_zero_points_sets_no_scoring_key(): void
    {
        $this->signedPost($this->payload([
            'event_type' => 'customer_review.no_scan',
            'review'     => ['source' => 'no_scan', 'rating' => null, 'reason_category' => null, 'issue_tags' => []],
        ]))->assertOk();

        $this->assertNull(CustomerReview::first()->scoring_key);
    }

    public function test_no_scan_reason_is_validated_and_kept(): void
    {
        $base = ['event_type' => 'customer_review.no_scan', 'review' => ['source' => 'no_scan', 'rating' => null, 'reason_category' => null, 'issue_tags' => []]];

        $this->signedPost($this->payload(array_replace_recursive($base, ['review' => ['no_scan_reason' => 'bogus']])))->assertStatus(422);
        $this->signedPost($this->payload(array_replace_recursive($base, ['review' => ['no_scan_reason' => 'declined']])))->assertOk();

        $this->assertSame('declined', CustomerReview::first()->payload['review']['no_scan_reason']);
    }

    public function test_array_values_for_string_fields_return_422_not_500(): void
    {
        $this->signedPost($this->payload(['branch' => ['code' => ['x']]]))->assertStatus(422);
        $this->signedPost($this->payload(['table_session' => ['id' => ['x']]]))->assertStatus(422);
    }

    public function test_comment_stored_once_and_truncated_to_500(): void
    {
        $this->signedPost($this->payload(['review' => ['comment' => str_repeat('a', 900)]]))->assertOk();

        $review = CustomerReview::first();
        $this->assertSame(500, mb_strlen($review->comment));
        $this->assertArrayNotHasKey('comment', $review->payload['review']);
    }

    public function test_settings_cache_is_cleared_when_setting_is_written(): void
    {
        $settings = app(ReviewSettings::class);
        $this->assertSame(10, $settings->int('review_bad_points'));

        Setting::setValue('review_bad_points', '6');

        $this->assertSame(6, $settings->int('review_bad_points'));

        Setting::where('key', 'review_bad_points')->first()->delete();
        $this->assertSame(10, $settings->int('review_bad_points'));
    }

    public function test_settings_cache_is_cleared_when_saved_through_settings_page(): void
    {
        $settings = app(ReviewSettings::class);
        $this->assertSame(10, $settings->int('review_bad_points'));

        $user = User::factory()->create();
        $user->givePermissionTo(Permission::firstOrCreate(['name' => 'manage-settings']));
        $user->givePermissionTo(Permission::firstOrCreate(['name' => 'manage-review-settings']));
        $this->actingAs($user)->post(route('settings.update'), ['settings' => ['review_bad_points' => '8']]);

        $this->assertSame(8, $settings->int('review_bad_points'));
    }

    public function test_manage_settings_without_review_permission_cannot_change_review_or_integration_keys(): void
    {
        $settings = app(ReviewSettings::class);
        $director = User::factory()->create();
        $director->givePermissionTo(Permission::firstOrCreate(['name' => 'manage-settings']));

        $this->actingAs($director)->post(route('settings.update'), ['settings' => ['review_bad_points' => '1']])->assertForbidden();
        $this->actingAs($director)->post(route('settings.update'), ['settings' => ['integration_system_user_id' => '999', 'company_name' => 'X']])->assertForbidden();

        $this->assertSame(10, $settings->int('review_bad_points'));
        $this->assertNotSame('999', Setting::getValue('integration_system_user_id'));
        $this->assertNotSame('X', Setting::getValue('company_name'));

        // Key không liên quan vẫn ghi được.
        $this->actingAs($director)->post(route('settings.update'), ['settings' => ['company_name' => 'Y']])->assertRedirect();
        $this->assertSame('Y', Setting::getValue('company_name'));
    }

    public function test_cache_stays_fresh_when_setting_saved_inside_transaction(): void
    {
        $settings = app(ReviewSettings::class);
        $this->assertSame(10, $settings->int('review_bad_points'));

        \Illuminate\Support\Facades\DB::transaction(function () use ($settings) {
            Setting::setValue('review_bad_points', '2');
            $this->assertSame(2, $settings->int('review_bad_points')); // forget tức thời
        });

        $this->assertSame(2, $settings->int('review_bad_points'));
    }

    public function test_errors_on_integration_routes_are_json_without_accept_header(): void
    {
        $response = $this->call('GET', '/api/integrations/v1/does-not-exist');
        $this->assertStringContainsString('json', (string) $response->headers->get('Content-Type'));
        $this->assertSame(404, $response->status());

        $wrongMethod = $this->call('GET', '/api/integrations/v1/customer-reviews');
        $this->assertStringContainsString('json', (string) $wrongMethod->headers->get('Content-Type'));
    }

    public function test_ip_throttle_cannot_be_bypassed_by_rotating_key_header(): void
    {
        for ($i = 0; $i < 300; $i++) {
            $this->signedPost($this->payload(), ['X-Integration-Key' => 'ik_rot_' . ($i % 4 * 100 + intdiv($i, 4)), 'Authorization' => 'Bearer x'])->assertStatus(401);
        }

        $this->signedPost($this->payload(), ['X-Integration-Key' => 'ik_brand_new'])->assertStatus(429);
    }

    public function test_effects_count_matches_penalties_after_cap_with_locking_read(): void
    {
        $this->setting('review_daily_penalty_cap', 20);
        for ($i = 0; $i < 4; $i++) {
            $this->signedPost($this->payload())->assertOk();
        }

        $this->assertSame(20, abs((int) CustomerReviewEffect::where('employee_id', $this->waiter->id)->sum('points')));
        $this->assertSame(2, Penalty::count());
    }

    public function test_manage_settings_user_cannot_bypass_review_keys_with_case_or_accent_variants(): void
    {
        $director = User::factory()->create();
        $director->givePermissionTo(Permission::firstOrCreate(['name' => 'manage-settings']));

        foreach (['REVIEW_DAILY_PENALTY_CAP', 'rèview_bad_points', 'INTEGRATION_SYSTEM_USER_ID', 'review_bad_points '] as $key) {
            $this->actingAs($director)->post(route('settings.update'), ['settings' => [$key => '0']])->assertForbidden();
        }

        $this->assertSame(10, app(ReviewSettings::class)->int('review_bad_points'));
        $this->assertSame(20, app(ReviewSettings::class)->int('review_daily_penalty_cap'));
    }

    public function test_review_settings_admin_and_legacy_keys_still_writable(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo(Permission::firstOrCreate(['name' => 'manage-settings']));
        $user->givePermissionTo(Permission::firstOrCreate(['name' => 'manage-review-settings']));
        $this->actingAs($user)->post(route('settings.update'), ['settings' => ['review_bad_points' => '9', 'company_name' => 'Z', 'rows_per_page' => '25']])->assertRedirect();

        $this->assertSame(9, app(ReviewSettings::class)->int('review_bad_points'));
        $this->assertSame('Z', Setting::getValue('company_name'));
        $this->assertSame('25', Setting::getValue('rows_per_page'));
    }

    public function test_business_date_must_be_within_two_days_of_occurred_at(): void
    {
        $this->signedPost($this->payload(['business_date' => now()->subDay()->toDateString()]))->assertOk();
        $this->signedPost($this->payload(['business_date' => now()->addDays(3)->toDateString()]))->assertOk();

        $far = $this->signedPost($this->payload(['business_date' => now()->subDays(6)->toDateString()]));
        $far->assertStatus(422);
        $this->assertArrayHasKey('business_date', $far->json('errors'));
        $this->signedPost($this->payload(['business_date' => now()->addDays(4)->toDateString()]))->assertStatus(422);
    }

    public function test_no_scan_with_next_day_occurred_at_still_passes(): void
    {
        $this->signedPost($this->payload([
            'event_type'  => 'customer_review.no_scan',
            'occurred_at' => now()->addHours(24)->toIso8601String(),
            'review'      => ['source' => 'no_scan', 'rating' => null, 'reason_category' => null, 'issue_tags' => []],
        ]))->assertOk();
    }

    public function test_business_date_boundary_is_calendar_days_in_vn_time_at_any_time_of_day(): void
    {
        foreach (['00:05:00', '12:00:00', '23:55:00'] as $time) {
            \Illuminate\Support\Carbon::setTestNow(\Illuminate\Support\Carbon::parse('2026-12-10 ' . $time, 'Asia/Ho_Chi_Minh'));

            $this->signedPost($this->payload(['business_date' => '2026-12-07']))->assertOk();   // đúng 3 ngày: qua
            $this->signedPost($this->payload(['business_date' => '2026-12-13']))->assertOk();   // +3 ngày: qua
            $this->signedPost($this->payload(['business_date' => '2026-12-06']))->assertStatus(422); // 4 ngày
            $this->signedPost($this->payload(['business_date' => '2026-12-14']))->assertStatus(422);
        }
        \Illuminate\Support\Carbon::setTestNow();
    }

    public function test_occurred_at_in_utc_is_converted_to_vn_calendar_day(): void
    {
        // 2026-12-09 18:30 UTC = 2026-12-10 01:30 VN → business_date 2026-12-12 lệch đúng 3 ngày (qua), 12-14 lệch 4 (422).
        $this->signedPost($this->payload(['occurred_at' => '2026-12-09T18:30:00+00:00', 'business_date' => '2026-12-13']))->assertOk();
        $this->signedPost($this->payload(['occurred_at' => '2026-12-09T18:30:00+00:00', 'business_date' => '2026-12-14']))->assertStatus(422);
    }

    public function test_settings_keys_with_trailing_newline_or_too_long_are_forbidden(): void
    {
        $director = User::factory()->create();
        $director->givePermissionTo(Permission::firstOrCreate(['name' => 'manage-settings']));

        foreach (["review_x
", "company_name
", str_repeat('a', 101)] as $key) {
            $this->actingAs($director)->post(route('settings.update'), ['settings' => [$key => '1']])->assertForbidden();
        }
        $this->actingAs($director)->post(route('settings.update'), ['settings' => ['company_name' => 'Q']])->assertRedirect();
        $this->assertSame('Q', Setting::getValue('company_name'));
    }

    public function test_occurred_at_outside_supported_years_returns_422(): void
    {
        $this->signedPost($this->payload(['occurred_at' => '1999-06-01T10:00:00+07:00', 'business_date' => '1999-06-01']))->assertStatus(422);
        $this->signedPost($this->payload(['occurred_at' => '2050-06-01T10:00:00Z', 'business_date' => '2050-06-01']))->assertStatus(422);
        $this->signedPost($this->payload())->assertOk();
    }
}
