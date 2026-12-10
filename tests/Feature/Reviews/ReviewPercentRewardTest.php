<?php

namespace Tests\Feature\Reviews;

use App\Models\CustomerReview;
use App\Models\CustomerReviewPeriodReward;
use App\Models\Employee;
use App\Models\CustomerReviewEffect;
use App\Models\Penalty;
use App\Models\Reward;
use App\Models\Setting;
use App\Models\RewardType;
use App\Services\Reviews\CustomerReviewScoringService;
use App\Services\Reviews\ReviewPeriodRewardService;
use Illuminate\Support\Carbon;

/** Thưởng cuối kỳ theo % đánh giá tốt (reviews:award-period). */
class ReviewPercentRewardTest extends ReviewTestCase
{
    private Carbon $lastWeekDay;
    private Carbon $prevWeekDay;
    private Carbon $lastMonthDay;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setting('review_reward_mode', 'percent_week');
        $this->setting('review_service_penalty_mode', 'served_by');
        $this->lastWeekDay = now()->subWeek()->startOfWeek(Carbon::MONDAY)->addDays(2);
        $this->prevWeekDay = $this->lastWeekDay->copy()->subWeek();
        $this->lastMonthDay = now()->subMonthNoOverflow()->startOfMonth()->addDays(9);
    }

    /** Gửi $count review sao $rating cho NV $code vào ngày nghiệp vụ $date (đi qua ingest thật). */
    private function reviews(string $code, int $rating, Carbon $date, int $count): void
    {
        for ($i = 0; $i < $count; $i++) {
            $this->signedPost($this->payload([
                'business_date' => $date->toDateString(),
                'occurred_at'   => ($date->isToday() ? now() : $date->copy()->setTime(20, 0))->toIso8601String(),
                'review'        => ['rating' => $rating, 'reason_category' => $rating >= 5 ? null : 'service', 'issue_tags' => []],
                'served_by'     => [['employee_code' => $code, 'role' => 'call_ack']],
            ]))->assertOk();
        }
    }

    private function runWeek(?Carbon $date = null, string $period = 'week'): void
    {
        $this->artisan('reviews:award-period', ['--period' => $period, '--date' => ($date ?? $this->lastWeekDay)->toDateString()])->assertSuccessful();
    }

    public function test_employee_meeting_min_reviews_and_threshold_is_rewarded_once(): void
    {
        $this->reviews('NV0123', 5, $this->lastWeekDay, 4);
        $this->reviews('NV0123', 4, $this->lastWeekDay, 1); // neutral vẫn tính vào tổng: 4/5 = 80%

        $this->runWeek();

        $reward = Reward::firstOrFail();
        $this->assertSame($this->waiter->id, $reward->employee_id);
        $this->assertSame(5, $reward->total_points_awarded);
        $this->assertSame('approved', $reward->status);
        $this->assertSame(RewardType::where('name', 'Thưởng sao TB tháng')->value('id'), $reward->reward_type_id);
        $this->assertSame(5, $this->monthly($this->waiter)->rewarded_points);
        $period = CustomerReviewPeriodReward::firstOrFail();
        $this->assertSame([4, 5], [$period->good_count, $period->total_count]);
        $this->assertMatchesRegularExpression('/^\d{4}-W\d{2}$/', $period->period_key);
    }

    public function test_rerun_does_not_award_twice(): void
    {
        $this->reviews('NV0123', 5, $this->lastWeekDay, 5);

        $this->runWeek();
        $this->runWeek();
        $this->runWeek($this->lastWeekDay->copy()->addDay()); // ngày khác nhưng cùng kỳ

        $this->assertSame(1, Reward::count());
        $this->assertSame(1, CustomerReviewPeriodReward::count());
        $this->assertSame(5, $this->monthly($this->waiter)->rewarded_points);
    }

    public function test_below_min_reviews_is_not_rewarded(): void
    {
        $this->reviews('NV0123', 5, $this->lastWeekDay, 4);

        $this->runWeek();

        $this->assertSame(0, Reward::count());
    }

    public function test_below_threshold_is_not_rewarded_and_exact_threshold_is(): void
    {
        $this->reviews('NV0201', 5, $this->lastWeekDay, 3);
        $this->reviews('NV0201', 2, $this->lastWeekDay, 2); // 3/5 = 60%
        $this->reviews('NV0202', 5, $this->lastWeekDay, 4);
        $this->reviews('NV0202', 2, $this->lastWeekDay, 1); // 4/5 = 80% (đúng ngưỡng)

        $this->runWeek();

        $this->assertSame([$this->cook2->id], Reward::pluck('employee_id')->all());

        $this->setting('review_percent_threshold', 90);
        CustomerReviewPeriodReward::query()->delete();
        Reward::query()->delete();
        $this->runWeek();
        $this->assertSame(0, Reward::count());
    }

    public function test_reviews_from_other_periods_are_not_mixed(): void
    {
        $this->reviews('NV0123', 5, $this->lastWeekDay, 3);
        $this->reviews('NV0123', 5, $this->prevWeekDay, 3); // tuần trước nữa: 3 + 3 không được cộng gộp
        $this->reviews('NV0123', 5, now(), 3);              // tuần hiện tại

        $this->runWeek();

        $this->assertSame(0, Reward::count());
    }

    public function test_voided_review_is_not_counted(): void
    {
        $this->reviews('NV0123', 5, $this->lastWeekDay, 5);
        $this->runWeekDryCountIs(5);

        app(CustomerReviewScoringService::class)->void(CustomerReview::orderBy('id')->first(), $this->admin, 'test');

        $this->runWeek();

        $this->assertSame(0, Reward::count()); // còn 4 < tối thiểu 5
    }

    /** Sanity: trước khi huỷ NV có đủ 5 review gắn với mình. */
    private function runWeekDryCountIs(int $n): void
    {
        $stats = app(ReviewPeriodRewardService::class)
            ->statsByEmployee(app(ReviewPeriodRewardService::class)->periodFor('week', $this->lastWeekDay), 5);
        $this->assertSame($n, $stats[$this->waiter->id]['total']);
    }

    public function test_bad_reviews_blocked_by_daily_cap_still_count_in_percent_mode(): void
    {
        $this->setting('review_daily_penalty_cap', 1);
        $this->setting('review_bad_points_by_rating', ['1' => 5, '2' => 5, '3' => 5]);
        $this->reviews('NV0123', 5, $this->lastWeekDay, 4);
        $this->reviews('NV0123', 2, $this->lastWeekDay, 2); // review xấu thứ 2 bị trần chặn hoàn toàn nhưng vẫn phải tính

        $this->runWeek();

        $this->assertSame(0, Reward::count()); // 4/6 = 66% < 80
    }

    public function test_month_mode_awards_with_month_key_and_week_command_is_ignored(): void
    {
        $this->setting('review_reward_mode', 'percent_month');
        $this->reviews('NV0123', 5, $this->lastMonthDay, 5);

        $this->runWeek($this->lastMonthDay, 'week'); // chế độ là tháng → lệnh tuần bỏ qua
        $this->assertSame(0, Reward::count());

        $this->runWeek($this->lastMonthDay, 'month');

        $this->assertSame(1, Reward::count());
        $this->assertSame($this->lastMonthDay->format('Y-m'), CustomerReviewPeriodReward::firstOrFail()->period_key);
        $this->assertSame('month', CustomerReviewPeriodReward::firstOrFail()->period_type);
    }

    public function test_per_review_mode_ignores_the_command(): void
    {
        $this->setting('review_reward_mode', 'per_review');
        $this->reviews('NV0123', 5, $this->lastWeekDay, 5);
        $rewardsBefore = Reward::count(); // thưởng từng review (5)

        $this->runWeek();

        $this->assertSame($rewardsBefore, Reward::count());
        $this->assertSame(0, CustomerReviewPeriodReward::count());
    }

    public function test_reward_disabled_or_integration_disabled_blocks_period_award(): void
    {
        $this->reviews('NV0123', 5, $this->lastWeekDay, 5);

        $this->setting('review_reward_enabled', '0');
        $this->runWeek();
        $this->setting('review_reward_enabled', '1');
        $this->setting('review_integration_enabled', '0');
        $this->runWeek();

        $this->assertSame(0, Reward::count());
    }

    public function test_unfinished_period_is_not_awarded(): void
    {
        $this->reviews('NV0123', 5, now(), 5);

        $this->runWeek(now());

        $this->assertSame(0, Reward::count());
    }

    public function test_exempt_or_inactive_employee_is_not_rewarded_even_with_effects(): void
    {
        $this->reviews('NV0123', 5, $this->lastWeekDay, 5);
        $this->reviews('NV0201', 5, $this->lastWeekDay, 5);
        $this->assertSame(10, CustomerReviewEffect::count()); // effect đã có trước khi NV đổi trạng thái
        $this->waiter->update(['user_id' => $this->admin->id]); // admin: miễn chấm điểm
        $this->cook->update(['is_active' => false]);

        $this->runWeek();

        $this->assertSame(0, Reward::count());
        $this->assertSame(0, CustomerReviewPeriodReward::count());
    }

    public function test_zero_point_bad_star_still_counts_in_total(): void
    {
        $this->setting('review_bad_points_by_rating', ['1' => 5, '2' => 3, '3' => 0]);
        $this->reviews('NV0123', 5, $this->lastWeekDay, 5);
        $this->reviews('NV0123', 3, $this->lastWeekDay, 5); // 3★ = 0 điểm: không phiếu nhưng vẫn phải tính

        $this->runWeek();

        $this->assertSame(0, Reward::count()); // 5/10 = 50%
        $this->assertSame(0, Penalty::count());
    }

    public function test_split_share_of_zero_still_counts_for_that_employee(): void
    {
        $this->setting('review_team_penalty_mode', 'split');
        $this->setting('review_bad_points_by_rating', ['1' => 1, '2' => 1, '3' => 1]);
        $this->mapReason('food');
        $this->putOnShift($this->cook);
        $this->putOnShift($this->cook2);

        $this->signedPost($this->payload([
            'review' => ['rating' => 1, 'reason_category' => 'food', 'issue_tags' => []],
        ]))->assertOk();

        $svc = app(ReviewPeriodRewardService::class);
        $stats = $svc->statsByEmployee($svc->periodFor('week', now()), 5);
        $this->assertSame(1, $stats[$this->cook->id]['total']);
        $this->assertSame(1, $stats[$this->cook2->id]['total']); // phần chia = 0 điểm vẫn được ghi nhận
    }

    public function test_switching_to_percent_mode_mid_period_skips_that_period_but_not_later_ones(): void
    {
        $this->setting('review_reward_mode', 'per_review');
        $this->setting('review_daily_reward_cap', 0); // không trần: cả 5 review có effect
        $this->reviews('NV0123', 5, $this->lastMonthDay, 5);
        $this->actingAs($this->settingsUser())->put(route('review-settings.update'), $this->formPayload(['review_reward_mode' => 'percent_month']))
            ->assertSessionHasNoErrors();
        $this->assertSame(now()->toDateString(), Setting::getValue('review_percent_active_since'));
        $rewardsBefore = Reward::count();

        $this->runWeek($this->lastMonthDay, 'month'); // tháng trước bắt đầu trước ngày chuyển → bỏ qua
        $this->assertSame($rewardsBefore, Reward::count());
        $this->assertSame(0, CustomerReviewPeriodReward::count());

        // Kỳ bắt đầu sau ngày áp dụng thì được thưởng bình thường.
        $this->setting('review_percent_active_since', $this->lastMonthDay->copy()->startOfMonth()->toDateString());
        $this->runWeek($this->lastMonthDay, 'month');
        $this->assertSame(1, CustomerReviewPeriodReward::count());
    }

    public function test_active_since_resets_on_week_month_switch_and_reenable_but_not_on_plain_save(): void
    {
        $admin = $this->settingsUser();
        $this->setting('review_reward_mode', 'percent_week');
        $this->setting('review_percent_active_since', '2020-01-01');

        $this->actingAs($admin)->put(route('review-settings.update'), $this->formPayload(['review_reward_mode' => 'percent_week']));
        $this->assertSame('2020-01-01', Setting::getValue('review_percent_active_since')); // lưu lại không đổi

        $this->actingAs($admin)->put(route('review-settings.update'), $this->formPayload(['review_reward_mode' => 'percent_month']));
        $this->assertSame(now()->toDateString(), Setting::getValue('review_percent_active_since')); // tuần -> tháng

        $this->setting('review_percent_active_since', '2020-01-01');
        $this->actingAs($admin)->put(route('review-settings.update'), $this->formPayload(['review_reward_mode' => 'percent_month', 'review_reward_enabled' => '0']));
        $this->assertSame('2020-01-01', Setting::getValue('review_percent_active_since')); // tắt thưởng: không đặt mốc
        $this->actingAs($admin)->put(route('review-settings.update'), $this->formPayload(['review_reward_mode' => 'percent_month', 'review_reward_enabled' => '1']));
        $this->assertSame(now()->toDateString(), Setting::getValue('review_percent_active_since')); // bật lại thưởng
    }

    public function test_no_scan_is_skipped_when_penalty_disabled_even_with_points(): void
    {
        $this->setting('review_penalty_enabled', '0');
        $this->setting('review_no_scan_mode', 'served_by');
        $this->setting('review_no_scan_points', 5);

        $this->signedPost($this->payload([
            'event_type' => 'customer_review.no_scan',
            'review'     => ['source' => 'no_scan', 'rating' => null, 'reason_category' => null, 'issue_tags' => [], 'no_scan_reason' => 'expired'],
        ]))->assertOk()->assertJson(['status' => 'recorded_no_points', 'sentiment' => 'no_scan']);

        $this->assertSame(0, Penalty::count());
        $this->assertSame(0, CustomerReviewEffect::count());
        $review = CustomerReview::firstOrFail();
        $this->assertContains('penalty_disabled', $review->integrity_flags);
        $this->assertNull($review->scoring_key);
    }

    public function test_existing_period_ledger_row_prevents_duplicate_reward(): void
    {
        $this->reviews('NV0123', 5, $this->lastWeekDay, 5);
        $period = app(ReviewPeriodRewardService::class)->periodFor('week', $this->lastWeekDay);
        CustomerReviewPeriodReward::create([
            'employee_id' => $this->waiter->id, 'period_type' => 'week', 'period_key' => $period['key'],
            'period_start' => $period['start']->toDateString(), 'period_end' => $period['end']->toDateString(),
            'good_count' => 5, 'total_count' => 5, 'points' => 5,
        ]);

        $this->runWeek();

        $this->assertSame(0, Reward::count());
        $this->assertSame(1, CustomerReviewPeriodReward::count());
    }

    public function test_failure_for_one_employee_is_logged_and_command_returns_failure(): void
    {
        $this->reviews('NV0123', 5, $this->lastWeekDay, 5);
        $this->reviews('NV0201', 5, $this->lastWeekDay, 5);
        $this->setting('review_reward_type_map', []);
        RewardType::query()->delete(); // thiếu loại thưởng monthly_avg → mỗi NV ném lỗi, không NV nào làm dừng lượt

        $this->artisan('reviews:award-period', ['--period' => 'week', '--date' => $this->lastWeekDay->toDateString()])
            ->expectsOutputToContain('lỗi 2')->assertExitCode(1);

        $this->assertSame(0, Reward::count());
    }

    public function test_invalid_command_options_fail(): void
    {
        $this->artisan('reviews:award-period', ['--period' => 'year'])->assertExitCode(2);
        $this->artisan('reviews:award-period', ['--period' => 'week', '--date' => 'abc'])->assertExitCode(2);
    }

    public function test_period_boundaries_are_iso_week_and_calendar_month(): void
    {
        $svc = app(ReviewPeriodRewardService::class);

        $w = $svc->periodFor('week', Carbon::parse('2026-12-06')); // Chủ nhật
        $this->assertSame(['2026-11-30', '2026-12-06', '2026-W49'], [$w['start']->toDateString(), $w['end']->toDateString(), $w['key']]);
        $m = $svc->periodFor('month', Carbon::parse('2026-02-14'));
        $this->assertSame(['2026-02-01', '2026-02-28', '2026-02'], [$m['start']->toDateString(), $m['end']->toDateString(), $m['key']]);
        $this->assertInstanceOf(Employee::class, $this->waiter);
    }
}
