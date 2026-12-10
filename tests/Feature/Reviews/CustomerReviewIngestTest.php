<?php

namespace Tests\Feature\Reviews;

use App\Models\CustomerReview;
use App\Models\CustomerReviewEffect;
use App\Models\EmployeeScore;
use App\Models\Notification;
use App\Models\Penalty;
use App\Models\Reward;
use App\Models\User;
use Database\Seeders\ReviewIntegrationSeeder;
use Spatie\Activitylog\Models\Activity;

class CustomerReviewIngestTest extends ReviewTestCase
{
    public function test_two_star_service_review_creates_approved_penalty_and_deducts_points(): void
    {
        $payload = $this->payload();

        $response = $this->signedPost($payload);

        $response->assertOk()->assertJson([
            'ok' => true, 'duplicate' => false, 'notify' => true, 'status' => 'scored',
            'branch' => ['code' => 'D1', 'name' => 'Darcy Q1'], 'table_label' => 'A1 + A2',
            'source' => 'payment_qr', 'rating' => 2, 'sentiment' => 'bad',
            'reason_category' => 'service', 'reason_label' => 'Phục vụ', 'capped' => false,
        ]);
        $effect = $response->json('effects.0');
        $this->assertSame('NV0123', $effect['employee_code']);
        $this->assertSame('penalty', $effect['kind']);
        $this->assertSame(-10, $effect['points']);
        $this->assertSame(90, $effect['score_after']);
        $this->assertSame(0, $effect['surplus_after']);
        $this->assertSame('green', $effect['zone']);
        $this->assertMatchesRegularExpression('/^PNL-\d{6}-\d{4}$/', $effect['penalty_code']);
        $this->assertMatchesRegularExpression('/^CRV-\d{6}-\d{4}$/', $response->json('reference'));

        $system = User::where('email', ReviewIntegrationSeeder::SYSTEM_USER_EMAIL)->first();
        $penalty = Penalty::first();
        $this->assertSame('approved', $penalty->status);
        $this->assertSame($this->waiter->id, $penalty->employee_id);
        $this->assertSame(10, $penalty->total_points_deducted);
        $this->assertSame($system->id, $penalty->created_by);
        $this->assertSame($system->id, $penalty->approved_by);
        $this->assertNotNull($penalty->approved_at);
        $this->assertStringContainsString('[Tự động - Review khách]', $penalty->description);
        $this->assertStringContainsString($response->json('reference'), $penalty->description);
        $this->assertSame(0, $penalty->members()->count());

        $score = EmployeeScore::where('employee_id', $this->waiter->id)->first();
        $this->assertSame(-10, $score->points);
        $this->assertSame('penalty', $score->type);
        $this->assertSame($penalty->id, $score->reference_id);

        $monthly = $this->monthly($this->waiter);
        $this->assertSame(90, $monthly->final_score);
        $this->assertSame(10, $monthly->deducted_points);

        $this->assertSame(1, CustomerReviewEffect::count());
        $this->assertSame($penalty->id, CustomerReviewEffect::first()->penalty_id);

        $log = Activity::where('log_name', 'customer_review')->first();
        $this->assertNotNull($log);
        $this->assertSame($system->id, $log->causer_id);
        $this->assertSame($payload['event_id'], $log->properties['event_id']);
        $penaltyLog = Activity::where('log_name', 'penalty')->first();
        $this->assertSame($system->id, $penaltyLog->causer_id);
    }

    public function test_penalty_approved_notification_is_dispatched_without_breaking_ingest(): void
    {
        $this->signedPost($this->payload())->assertOk();

        $this->assertGreaterThanOrEqual(1, Notification::where('type', 'penalty_approved')->count());
    }

    public function test_five_star_review_rewards_into_surplus_when_already_at_full_score(): void
    {
        $response = $this->signedPost($this->payload([
            'review' => ['rating' => 5, 'reason_category' => null, 'issue_tags' => []],
        ]));

        $response->assertOk()->assertJson(['status' => 'scored', 'sentiment' => 'good', 'notify' => true]);
        $effect = $response->json('effects.0');
        $this->assertSame('reward', $effect['kind']);
        $this->assertSame(5, $effect['points']);
        $this->assertSame(100, $effect['score_after']);
        $this->assertSame(5, $effect['surplus_after']);

        $reward = Reward::first();
        $this->assertSame('approved', $reward->status);
        $this->assertSame(5, $reward->total_points_awarded);
        $this->assertSame($this->waiter->id, $reward->employee_id);
        $this->assertSame('individual', $reward->target_type);
        $this->assertSame(0, $reward->members()->count());

        $monthly = $this->monthly($this->waiter);
        $this->assertSame(100, $monthly->final_score);
        $this->assertSame(5, $monthly->surplus_points);
        $this->assertSame(5, $monthly->rewarded_points);
        $this->assertSame(1, EmployeeScore::where('type', 'reward')->count());
    }

    public function test_four_star_review_is_neutral_and_changes_nothing(): void
    {
        $response = $this->signedPost($this->payload(['review' => ['rating' => 4]]));

        $response->assertOk()->assertJson(['status' => 'recorded_no_points', 'sentiment' => 'neutral', 'notify' => false, 'effects' => []]);
        $this->assertSame(0, Penalty::count());
        $this->assertSame(0, Reward::count());
        $this->assertSame(1, CustomerReview::count());
    }

    public function test_same_event_id_twice_is_idempotent(): void
    {
        $payload = $this->payload();

        $first = $this->signedPost($payload)->assertOk();
        $second = $this->signedPost($payload)->assertOk();

        $this->assertFalse($first->json('duplicate'));
        $this->assertTrue($second->json('duplicate'));
        $this->assertFalse($second->json('notify'));
        $this->assertSame($first->json('reference'), $second->json('reference'));
        $this->assertSame(1, Penalty::count());
        $this->assertSame(1, CustomerReview::count());
        $this->assertSame(90, $this->monthly($this->waiter)->final_score);
        $this->assertSame(-10, $second->json('effects.0.points'));
    }

    public function test_second_review_for_same_session_with_new_event_id_is_marked_duplicate_session(): void
    {
        $first = $this->payload();
        $second = $this->payload(['table_session' => ['id' => $first['table_session']['id']]]);
        $this->assertNotSame($first['event_id'], $second['event_id']);

        $this->signedPost($first)->assertOk()->assertJson(['status' => 'scored']);
        $this->signedPost($second)->assertOk()->assertJson(['status' => 'duplicate_session', 'duplicate' => false, 'notify' => false, 'effects' => []]);

        $this->assertSame(1, Penalty::count());
        $this->assertSame(2, CustomerReview::count());
        $this->assertSame(90, $this->monthly($this->waiter)->final_score);
        $this->assertSame(1, CustomerReview::whereNotNull('scoring_key')->count());
    }

    public function test_three_sequential_identical_requests_apply_only_once(): void
    {
        $payload = $this->payload();

        for ($i = 0; $i < 3; $i++) {
            $this->signedPost($payload)->assertOk();
        }

        $this->assertSame(1, Penalty::count());
        $this->assertSame(1, CustomerReviewEffect::count());
        $this->assertSame(90, $this->monthly($this->waiter)->final_score);
    }

    public function test_daily_penalty_cap_is_not_exceeded(): void
    {
        $this->setting('review_daily_penalty_cap', 20);

        $r1 = $this->signedPost($this->payload())->assertOk();
        $r2 = $this->signedPost($this->payload())->assertOk();
        $r3 = $this->signedPost($this->payload())->assertOk();

        $this->assertSame(-10, $r1->json('effects.0.points'));
        $this->assertSame(-10, $r2->json('effects.0.points'));
        $this->assertFalse($r2->json('capped'));
        $this->assertTrue($r3->json('capped'));
        $this->assertSame([], $r3->json('effects'));
        $this->assertSame('recorded_no_points', $r3->json('status'));
        $this->assertFalse($r3->json('notify'));

        $this->assertSame(2, Penalty::count());
        $this->assertSame(80, $this->monthly($this->waiter)->final_score);
    }

    public function test_partial_cap_trims_points_and_flags_capped(): void
    {
        $this->setting('review_daily_penalty_cap', 15);

        $this->signedPost($this->payload())->assertOk();
        $r2 = $this->signedPost($this->payload())->assertOk();

        $this->assertSame(-5, $r2->json('effects.0.points'));
        $this->assertTrue($r2->json('capped'));
        $this->assertSame(85, $this->monthly($this->waiter)->final_score);
    }

    public function test_daily_cap_applies_per_business_date(): void
    {
        $this->setting('review_daily_penalty_cap', 10);

        $this->signedPost($this->payload())->assertOk();
        $other = $this->signedPost($this->payload(['business_date' => now()->subDay()->toDateString()]))->assertOk();

        $this->assertSame(-10, $other->json('effects.0.points'));
        $this->assertSame(80, $this->monthly($this->waiter)->final_score);
    }

    public function test_no_scan_defaults_to_zero_points(): void
    {
        $payload = $this->payload([
            'event_type' => 'customer_review.no_scan',
            'review'     => ['source' => 'no_scan', 'rating' => null, 'reason_category' => null, 'issue_tags' => [], 'no_scan_reason' => 'expired'],
        ]);

        $response = $this->signedPost($payload)->assertOk();

        $response->assertJson(['status' => 'recorded_no_points', 'sentiment' => 'no_scan', 'rating' => null, 'notify' => false]);
        $this->assertSame(0, Penalty::count());
        $this->assertNull(CustomerReview::first()->scoring_key);
    }

    public function test_no_scan_with_setting_and_served_by_deducts_points(): void
    {
        $this->setting('review_no_scan_points', 10);
        $this->setting('review_no_scan_mode', 'served_by');

        $response = $this->signedPost($this->payload([
            'event_type' => 'customer_review.no_scan',
            'review'     => ['source' => 'no_scan', 'rating' => null, 'reason_category' => null, 'issue_tags' => []],
        ]))->assertOk();

        $response->assertJson(['status' => 'scored', 'sentiment' => 'no_scan']);
        $this->assertSame(-10, $response->json('effects.0.points'));
        $this->assertSame('NV0123', $response->json('effects.0.employee_code'));
        $this->assertSame(1, Penalty::count());
        $this->assertSame(90, $this->monthly($this->waiter)->final_score);
    }

    public function test_food_complaint_penalizes_kitchen_team_on_shift_not_the_waiter(): void
    {
        $this->mapReason('food');
        $this->putOnShift($this->cook);
        $this->putOnShift($this->cook2, now()->subHours(8), now()->subHours(2)); // đã ra ca từ 2 giờ trước

        $response = $this->signedPost($this->payload([
            'review' => ['reason_category' => 'food', 'issue_tags' => ['food_cold']],
        ]))->assertOk();

        $response->assertJson(['status' => 'scored', 'reason_category' => 'food', 'reason_label' => 'Đồ ăn']);
        $this->assertCount(1, $response->json('effects'));
        $this->assertSame('NV0201', $response->json('effects.0.employee_code'));
        $this->assertSame('Bếp Q1', $response->json('effects.0.team'));
        $this->assertSame(90, $this->monthly($this->cook)->final_score);
        $this->assertNull($this->monthly($this->waiter));
        $this->assertNull($this->monthly($this->cook2));
        $this->assertSame($this->kitchenTeam->id, CustomerReviewEffect::first()->team_id);
    }

    public function test_team_mode_each_penalizes_every_member_on_shift_and_split_divides_points(): void
    {
        $this->mapReason('food');
        $this->putOnShift($this->cook);
        $this->putOnShift($this->cook2);
        $food = ['review' => ['reason_category' => 'food', 'issue_tags' => []]];

        $this->signedPost($this->payload($food))->assertOk();
        $this->assertSame(90, $this->monthly($this->cook)->final_score);
        $this->assertSame(90, $this->monthly($this->cook2)->final_score);
        $this->assertSame(2, Penalty::count());

        $this->setting('review_team_penalty_mode', 'split');
        $this->setting('review_daily_penalty_cap', 0);
        $split = $this->signedPost($this->payload($food))->assertOk();
        $this->assertSame([-5, -5], array_column($split->json('effects'), 'points'));
        $this->assertSame(85, $this->monthly($this->cook)->final_score);
    }

    public function test_team_mode_none_records_without_penalty(): void
    {
        $this->mapReason('food');
        $this->putOnShift($this->cook);
        $this->setting('review_team_penalty_mode', 'none');

        $this->signedPost($this->payload(['review' => ['reason_category' => 'food']]))
            ->assertOk()->assertJson(['status' => 'unassigned']);
        $this->assertSame(0, Penalty::count());
    }

    public function test_food_complaint_without_team_mapping_or_nobody_on_shift_is_unassigned(): void
    {
        $food = ['review' => ['reason_category' => 'food']];
        $this->putOnShift($this->cook);

        $this->signedPost($this->payload($food))->assertOk()->assertJson(['status' => 'unassigned', 'effects' => []]);

        $this->mapReason('food');
        $this->signedPost($this->payload(['review' => ['reason_category' => 'food'], 'occurred_at' => now()->subDay()->toIso8601String()]))
            ->assertOk()->assertJson(['status' => 'unassigned']);

        $this->assertSame(0, Penalty::count());
    }

    public function test_missing_reason_is_derived_from_issue_tag_map(): void
    {
        $this->mapReason('food');
        $this->putOnShift($this->cook);

        $response = $this->signedPost($this->payload([
            'review' => ['reason_category' => null, 'issue_tags' => ['price', 'food_cold']],
        ]))->assertOk();

        $response->assertJson(['reason_category' => 'food', 'status' => 'scored']);
        $this->assertSame('NV0201', $response->json('effects.0.employee_code'));
    }

    public function test_no_reason_at_all_is_unspecified_and_held_by_default(): void
    {
        $response = $this->signedPost($this->payload([
            'review' => ['reason_category' => null, 'issue_tags' => ['price']],
        ]))->assertOk();

        $response->assertJson(['reason_category' => 'unspecified', 'status' => 'unassigned']);
        $this->assertSame(0, Penalty::count());
    }

    public function test_unspecified_policy_served_by_penalizes_the_server(): void
    {
        $this->setting('review_unassigned_policy', 'served_by');

        $this->signedPost($this->payload(['review' => ['reason_category' => null, 'issue_tags' => []]]))
            ->assertOk()->assertJson(['status' => 'scored']);

        $this->assertSame(90, $this->monthly($this->waiter)->final_score);
    }

    public function test_attribution_follows_priority_and_skips_invalid_candidates(): void
    {
        $other = $this->makeEmployee('NV0999', 'Người Khác', $this->serviceTeam);

        $response = $this->signedPost($this->payload([
            'served_by' => [
                ['employee_code' => 'NV_KHONG_CO', 'role' => 'call_ack'],
                ['employee_code' => 'NV0999', 'role' => 'paid_by'],
                ['employee_code' => 'NV0123', 'role' => 'most_served'],
            ],
        ]))->assertOk();

        $this->assertSame('NV0123', $response->json('effects.0.employee_code'));
        $this->assertNull($this->monthly($other));
    }

    public function test_exempt_employee_gets_no_points(): void
    {
        $adminUser = User::factory()->create();
        $adminUser->assignRole('admin');
        $this->waiter->update(['user_id' => $adminUser->id]);

        $response = $this->signedPost($this->payload())->assertOk();

        $response->assertJson(['effects' => [], 'notify' => false]);
        $this->assertSame(0, Penalty::count());
        $this->assertNull($this->monthly($this->waiter));
        $this->assertSame(0, EmployeeScore::count());
    }

    public function test_unknown_employee_code_makes_review_unassigned(): void
    {
        $response = $this->signedPost($this->payload(['served_by' => [['employee_code' => 'NV_KHONG_CO', 'role' => 'call_ack']]]))->assertOk();

        $response->assertJson(['status' => 'unassigned', 'effects' => [], 'notify' => false]);
        $review = CustomerReview::first();
        $this->assertContains('unknown_employee_code', $review->integrity_flags);
        $this->assertSame(0, Penalty::count());
    }

    public function test_employee_from_other_branch_is_not_penalized(): void
    {
        $otherBranch = \App\Models\Branch::create(['code' => 'D2', 'name' => 'Darcy Q2', 'is_active' => true]);
        $this->makeEmployee('NV7777', 'Chi Nhánh Khác', null, $otherBranch);

        $this->signedPost($this->payload(['served_by' => [['employee_code' => 'NV7777', 'role' => 'call_ack']]]))
            ->assertOk()->assertJson(['status' => 'unassigned']);
    }

    public function test_unknown_branch_stores_raw_code_and_is_unassigned(): void
    {
        $response = $this->signedPost($this->payload(['branch' => ['code' => 'ZZ9', 'name' => 'Lạ']]))->assertOk();

        $response->assertJson(['status' => 'unassigned', 'branch' => ['code' => 'ZZ9', 'name' => 'Lạ']]);
        $review = CustomerReview::first();
        $this->assertNull($review->branch_id);
        $this->assertSame('ZZ9', $review->branch_code_raw);
        $this->assertSame(0, Penalty::count());
    }

    public function test_disabled_integration_records_but_gives_zero_points(): void
    {
        $this->setting('review_integration_enabled', 0);

        $this->signedPost($this->payload())->assertOk()->assertJson(['status' => 'recorded_no_points', 'effects' => []]);

        $this->assertSame(0, Penalty::count());
        $this->assertSame(1, CustomerReview::count());
        $this->assertNull(CustomerReview::first()->scoring_key);
    }

    public function test_staff_session_review_gets_no_reward_but_is_flagged(): void
    {
        $response = $this->signedPost($this->payload([
            'review'    => ['rating' => 5, 'reason_category' => null, 'issue_tags' => []],
            'integrity' => ['submitted_from_staff_session' => true],
        ]))->assertOk();

        $response->assertJson(['effects' => [], 'notify' => false]);
        $this->assertSame(0, Reward::count());
        $flags = CustomerReview::first()->integrity_flags;
        $this->assertContains('staff_session', $flags);
        $this->assertContains('reward_blocked_integrity', $flags);
    }

    public function test_settings_change_takes_effect_after_cache_is_cleared(): void
    {
        $this->signedPost($this->payload())->assertOk();
        $this->setting('review_bad_points_by_rating', ['1' => 4, '2' => 4, '3' => 4]);

        $second = $this->signedPost($this->payload())->assertOk();

        $this->assertSame(-4, $second->json('effects.0.points'));
    }

    public function test_pii_and_unknown_fields_are_not_stored(): void
    {
        $payload = $this->payload();
        $payload['contact_phone'] = '0900000000';
        $payload['review']['contact_name'] = 'Khách A';

        $this->signedPost($payload)->assertOk();

        $stored = json_encode(CustomerReview::first()->payload);
        $this->assertStringNotContainsString('0900000000', $stored);
        $this->assertStringNotContainsString('contact_name', $stored);
    }

    public function test_reference_codes_are_sequential_and_unique(): void
    {
        $a = $this->signedPost($this->payload(['review' => ['rating' => 4]]))->json('reference');
        $b = $this->signedPost($this->payload(['review' => ['rating' => 4]]))->json('reference');

        $this->assertNotSame($a, $b);
        $this->assertSame((int) substr($a, -4) + 1, (int) substr($b, -4));
    }

    public function test_floor_zero_is_respected_for_low_scores(): void
    {
        $this->setting('review_bad_points', 10);
        $this->setting('review_daily_penalty_cap', 0);
        $monthly = \App\Models\MonthlyEmployeeScore::ensureExists($this->waiter->id, now()->month, now()->year);
        $monthly->update(['final_score' => 6]);

        $this->signedPost($this->payload())->assertOk();

        $this->assertSame(0, $this->monthly($this->waiter)->final_score);
    }

    // ----- validation (luôn 422 JSON) -----

    public function test_rating_six_returns_422_json(): void
    {
        $response = $this->signedPost($this->payload(['review' => ['rating' => 6]]));

        $response->assertStatus(422)->assertJsonPath('ok', false)->assertJsonValidationErrorFor('review.rating', 'errors');
        $this->assertSame(0, CustomerReview::count());
    }

    public function test_missing_event_id_returns_422_json(): void
    {
        $payload = $this->payload();
        unset($payload['event_id']);

        $response = $this->signedPost($payload);

        $response->assertStatus(422)->assertJsonPath('ok', false);
        $this->assertArrayHasKey('event_id', $response->json('errors'));
        $this->assertFalse($response->isRedirect());
    }

    public function test_rating_is_required_unless_no_scan_and_bad_enums_are_rejected(): void
    {
        $noRating = $this->payload();
        $noRating['review']['rating'] = null;
        $this->signedPost($noRating)->assertStatus(422);

        $badEnum = $this->payload(['review' => ['reason_category' => 'weather']]);
        $this->signedPost($badEnum)->assertStatus(422);

        $badSource = $this->payload(['source_system' => 'other']);
        $this->signedPost($badSource)->assertStatus(422);

        $badRole = $this->payload(['served_by' => [['employee_code' => 'NV0123', 'role' => 'boss']]]);
        $this->signedPost($badRole)->assertStatus(422);
    }

    public function test_unknown_issue_tags_are_accepted(): void
    {
        $this->signedPost($this->payload(['review' => ['issue_tags' => ['brand_new_tag_from_pss']]]))->assertOk();
    }
}
