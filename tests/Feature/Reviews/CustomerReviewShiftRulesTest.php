<?php

namespace Tests\Feature\Reviews;

use App\Models\AttendanceLog;
use App\Models\CustomerReview;
use App\Models\CustomerReviewEffect;
use App\Models\Employee;
use App\Models\Penalty;
use App\Models\Shift;
use App\Models\ShiftSchedule;
use App\Models\Setting;
use App\Models\User;
use App\Services\Reviews\ReviewSettings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Luật mới: điểm trừ theo sao (1★ -5, 2★ -3, 3★ -1) cho NV TRONG CA của team ánh xạ (food/drink/ambience/service),
 * mỗi NV tối đa 1 lần / 1 đánh giá. Ca xác định qua attendance_logs → shift_schedules → shifts (hỗ trợ ca qua đêm).
 */
class CustomerReviewShiftRulesTest extends ReviewTestCase
{
    private Employee $waiter2;
    private Employee $waiter3;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useNewRules();
        $this->mapReason('food', $this->kitchenTeam);
        $this->mapReason('service', $this->serviceTeam);
        $this->waiter2 = $this->makeEmployee('NV0124', 'Phục Vụ B', $this->serviceTeam);
        $this->waiter3 = $this->makeEmployee('NV0125', 'Phục Vụ C', $this->serviceTeam);
        $this->at('2026-12-10 20:30:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function at(string $time): void
    {
        Carbon::setTestNow(Carbon::parse($time, 'Asia/Ho_Chi_Minh'));
    }

    private function shift(string $name, string $start, string $end): Shift
    {
        return Shift::create(['code' => 'S' . Shift::count() . $start, 'name' => $name, 'branch_id' => $this->branch->id, 'start_time' => $start, 'end_time' => $end, 'is_overnight' => $end <= $start, 'work_mode' => 'onsite', 'is_active' => true]);
    }

    private function shiftLog(Employee $e, Shift $shift, string $workDate, string $checkIn, ?string $checkOut = null): AttendanceLog
    {
        $schedule = ShiftSchedule::create(['employee_id' => $e->id, 'shift_id' => $shift->id, 'branch_id' => $this->branch->id, 'work_date' => $workDate, 'status' => 'scheduled']);
        $tz = 'Asia/Ho_Chi_Minh';

        return AttendanceLog::create([
            'employee_id' => $e->id, 'shift_schedule_id' => $schedule->id, 'work_date' => $workDate,
            'check_in_at' => Carbon::parse($checkIn, $tz), 'check_out_at' => $checkOut ? Carbon::parse($checkOut, $tz) : null,
        ]);
    }

    private function review(int $rating, string $reason = 'service', array $over = []): \Illuminate\Testing\TestResponse
    {
        return $this->signedPost($this->payload(array_replace_recursive([
            'occurred_at'   => now()->toIso8601String(),
            'business_date' => now()->toDateString(),
            'review'        => ['rating' => $rating, 'reason_category' => $reason, 'issue_tags' => []],
            'served_by'     => [],
        ], $over)));
    }

    private function codes(\Illuminate\Testing\TestResponse $r): array
    {
        $codes = array_column($r->json('effects'), 'employee_code');
        sort($codes);

        return $codes;
    }

    public function test_points_by_star_are_5_3_1_each_and_four_stars_is_neutral(): void
    {
        $evening = $this->shift('Ca tối', '17:00', '23:00');
        $this->shiftLog($this->waiter, $evening, '2026-12-10', '2026-12-10 17:05');
        $this->shiftLog($this->waiter2, $evening, '2026-12-10', '2026-12-10 17:10');
        $this->setting('review_daily_penalty_cap', 0);

        $expected = [1 => -5, 2 => -3, 3 => -1];
        foreach ($expected as $stars => $points) {
            $r = $this->review($stars)->assertOk();
            $this->assertSame('scored', $r->json('status'), "{$stars}★");
            $this->assertSame([$points, $points], array_column($r->json('effects'), 'points'), "{$stars}★ mỗi NV");
            $this->assertSame(abs($points), $r->json('effects.0.points_each'));
            $this->assertSame('Ca tối', $r->json('effects.0.shift_name'));
        }

        $four = $this->review(4)->assertOk();
        $this->assertSame([], $four->json('effects'));
        $this->assertSame('recorded_no_points', $four->json('status'));
        $this->assertSame(91, $this->monthly($this->waiter)->final_score);
    }

    public function test_only_employees_of_the_mapped_team_are_penalized(): void
    {
        $evening = $this->shift('Ca tối', '17:00', '23:00');
        foreach ([$this->waiter, $this->cook] as $e) {
            $this->shiftLog($e, $evening, '2026-12-10', '2026-12-10 17:00');
        }

        $food = $this->review(2, 'food')->assertOk();
        $this->assertSame(['NV0201'], $this->codes($food));
        $this->assertSame('Bếp Q1', $food->json('effects.0.team'));

        $service = $this->review(2, 'service')->assertOk();
        $this->assertSame(['NV0123'], $this->codes($service));
        $this->assertSame(-3, $service->json('effects.0.points'));
    }

    public function test_evening_shift_penalized_morning_shift_and_out_of_hours_are_not(): void
    {
        $evening = $this->shift('Ca tối', '17:00', '23:00');
        $morning = $this->shift('Ca sáng', '07:00', '15:00');
        $short = $this->shift('Ca ngắn', '17:00', '19:00');
        $this->shiftLog($this->waiter, $evening, '2026-12-10', '2026-12-10 17:05');                      // A: trong ca tối
        $this->shiftLog($this->waiter2, $morning, '2026-12-10', '2026-12-10 07:00', '2026-12-10 15:02'); // B: ca sáng đã hết
        $this->shiftLog($this->waiter3, $short, '2026-12-10', '2026-12-10 17:00');                       // C: check-in nhưng ca đã kết thúc quá ân hạn

        $r = $this->review(1)->assertOk();

        $this->assertSame(['NV0123'], $this->codes($r));
        $this->assertSame(-5, $r->json('effects.0.points'));
        $this->assertNull($this->monthly($this->waiter2));
        $this->assertNull($this->monthly($this->waiter3));
    }

    public function test_employee_checked_in_morning_still_not_checked_out_is_excluded_by_shift_window(): void
    {
        $morning = $this->shift('Ca sáng', '07:00', '15:00');
        $this->shiftLog($this->waiter, $morning, '2026-12-10', '2026-12-10 07:00'); // quên check-out nhưng ca sáng không bao phủ 20:30

        $this->review(2)->assertOk()->assertJson(['status' => 'unassigned', 'effects' => []]);
    }

    public function test_grace_minutes_setting_extends_the_shift_window(): void
    {
        $short = $this->shift('Ca ngắn', '17:00', '19:00');
        $this->shiftLog($this->waiter, $short, '2026-12-10', '2026-12-10 17:00'); // 20:30 = end + 90'

        $this->review(2)->assertOk()->assertJson(['status' => 'unassigned']);

        $this->setting('review_shift_grace_minutes', 120);
        $this->review(2)->assertOk()->assertJson(['status' => 'scored']);
    }

    public function test_overnight_shift_review_after_midnight_belongs_to_previous_work_date(): void
    {
        $night = $this->shift('Ca đêm', '18:00', '02:00');
        $this->shiftLog($this->waiter, $night, '2026-12-09', '2026-12-09 18:00');
        $this->at('2026-12-10 01:30:00');

        $r = $this->review(2, 'service', ['business_date' => '2026-12-09'])->assertOk();

        $this->assertSame(['NV0123'], $this->codes($r));
        $this->assertSame('Ca đêm', $r->json('effects.0.shift_name'));

        // Sau giờ kết thúc + ân hạn thì không còn trong ca.
        $this->at('2026-12-10 03:00:00');
        $this->review(2, 'service', ['business_date' => '2026-12-09'])->assertOk()->assertJson(['status' => 'unassigned']);
    }

    public function test_one_employee_with_two_covering_logs_is_penalized_once_per_review_and_twice_for_two_reviews(): void
    {
        $evening = $this->shift('Ca tối', '17:00', '23:00');
        // Bản ghi hôm qua không gắn ca (cửa sổ check-in/out) + bản ghi hôm nay gắn ca tối: cùng bao phủ 20:30.
        AttendanceLog::create(['employee_id' => $this->waiter->id, 'work_date' => '2026-12-09', 'check_in_at' => Carbon::parse('2026-12-10 16:30', 'Asia/Ho_Chi_Minh')]);
        $this->shiftLog($this->waiter, $evening, '2026-12-10', '2026-12-10 17:00');

        $first = $this->review(2)->assertOk();
        $this->assertCount(1, $first->json('effects'));
        $this->assertSame('Ca tối', $first->json('effects.0.shift_name'));
        $this->assertSame(1, CustomerReviewEffect::where('customer_review_id', CustomerReview::first()->id)->count());

        $this->review(2)->assertOk();

        $this->assertSame(2, Penalty::count());
        $this->assertSame(94, $this->monthly($this->waiter)->final_score);
        $this->assertSame(6, (int) DB::table('customer_review_daily_usages')->where('employee_id', $this->waiter->id)->value('used_points'));
    }

    public function test_daily_cap_still_applies_with_star_points(): void
    {
        $evening = $this->shift('Ca tối', '17:00', '23:00');
        $this->shiftLog($this->waiter, $evening, '2026-12-10', '2026-12-10 17:00');
        $this->setting('review_daily_penalty_cap', 7);

        $this->review(1)->assertOk();                 // -5
        $second = $this->review(1)->assertOk();       // còn 2

        $this->assertSame(-2, $second->json('effects.0.points'));
        $this->assertTrue($second->json('capped'));
        $this->assertSame(93, $this->monthly($this->waiter)->final_score);
    }

    public function test_exempt_and_inactive_employees_are_not_penalized(): void
    {
        $evening = $this->shift('Ca tối', '17:00', '23:00');
        $adminUser = User::factory()->create();
        $adminUser->assignRole('admin');
        $this->waiter->update(['user_id' => $adminUser->id]);        // miễn chấm điểm
        $this->waiter2->update(['is_active' => false]);              // không active
        foreach ([$this->waiter, $this->waiter2, $this->waiter3] as $e) {
            $this->shiftLog($e, $evening, '2026-12-10', '2026-12-10 17:00');
        }

        $r = $this->review(1)->assertOk();

        $this->assertSame(['NV0125'], $this->codes($r));
        $this->assertNull($this->monthly($this->waiter));
        $this->assertNull($this->monthly($this->waiter2));
    }

    public function test_no_mapping_for_branch_and_reason_is_unassigned_with_zero_points(): void
    {
        $evening = $this->shift('Ca tối', '17:00', '23:00');
        $this->shiftLog($this->waiter, $evening, '2026-12-10', '2026-12-10 17:00');

        $r = $this->review(1, 'ambience')->assertOk();

        $r->assertJson(['status' => 'unassigned', 'effects' => [], 'notify' => false]);
        $this->assertSame(0, Penalty::count());
    }

    public function test_served_by_mode_keeps_old_behavior_for_service_reason(): void
    {
        $this->setting('review_service_penalty_mode', 'served_by');
        // Không ai có chấm công trong ca; người phục vụ do PSS gửi sang vẫn bị trừ theo bảng sao mới.
        $r = $this->review(2, 'service', ['served_by' => [['employee_code' => 'NV0123', 'role' => 'call_ack']]])->assertOk();

        $this->assertSame(['NV0123'], $this->codes($r));
        $this->assertSame(-3, $r->json('effects.0.points'));
        $this->assertNull($r->json('effects.0.shift_name'));
    }

    public function test_missing_star_in_table_falls_back_to_legacy_bad_points(): void
    {
        $evening = $this->shift('Ca tối', '17:00', '23:00');
        $this->shiftLog($this->waiter, $evening, '2026-12-10', '2026-12-10 17:00');
        $this->setting('review_bad_points_by_rating', ['1' => 5]);
        $this->setting('review_bad_points', 7);
        $this->setting('review_daily_penalty_cap', 0);

        $this->assertSame(-5, $this->review(1)->json('effects.0.points'));
        $this->assertSame(-7, $this->review(3)->json('effects.0.points'));
    }

    public function test_idempotency_duplicate_session_void_and_assign_still_work_with_new_rules(): void
    {
        $evening = $this->shift('Ca tối', '17:00', '23:00');
        $this->shiftLog($this->waiter, $evening, '2026-12-10', '2026-12-10 17:00');
        $payload = $this->payload(['occurred_at' => now()->toIso8601String(), 'business_date' => now()->toDateString(), 'review' => ['rating' => 2, 'reason_category' => 'service', 'issue_tags' => []], 'served_by' => []]);

        $first = $this->signedPost($payload)->assertOk();
        $this->assertTrue($this->signedPost($payload)->json('duplicate'));
        $other = $payload;
        $other['event_id'] = (string) \Illuminate\Support\Str::uuid();
        $this->signedPost($other)->assertJson(['status' => 'duplicate_session']);
        $this->assertSame(1, Penalty::count());

        $service = app(\App\Services\Reviews\CustomerReviewScoringService::class);
        $service->void(CustomerReview::where('reference_code', $first->json('reference'))->first(), $this->admin, 'x');
        $this->assertSame(100, $this->monthly($this->waiter)->final_score);

        // unassigned (không ai trong ca) rồi gán tay: dùng bảng sao của review (1★ = 5).
        $this->at('2026-12-10 22:50:00');
        $un = $this->review(1, 'service', ['occurred_at' => Carbon::parse('2026-12-10 04:00', 'Asia/Ho_Chi_Minh')->toIso8601String()])->assertOk();
        $un->assertJson(['status' => 'unassigned']);
        $review = CustomerReview::where('reference_code', $un->json('reference'))->first();
        $assigned = $service->assign($review, [$this->waiter2->id], $this->admin);
        $this->assertSame(-5, $assigned->points_total);
    }

    public function test_unscheduled_open_log_from_previous_day_is_not_on_shift(): void
    {
        AttendanceLog::create(['employee_id' => $this->waiter->id, 'work_date' => '2026-12-09', 'check_in_at' => Carbon::parse('2026-12-09 09:00', 'Asia/Ho_Chi_Minh')]);

        $this->review(1)->assertOk()->assertJson(['status' => 'unassigned']);
        $this->assertSame(0, Penalty::count());
    }

    public function test_unscheduled_open_log_checked_in_four_hours_ago_is_penalized(): void
    {
        AttendanceLog::create(['employee_id' => $this->waiter->id, 'work_date' => '2026-12-10', 'check_in_at' => Carbon::parse('2026-12-10 16:30', 'Asia/Ho_Chi_Minh')]);

        $r = $this->review(1)->assertOk();
        $this->assertSame(['NV0123'], $this->codes($r));
        $this->assertNull($r->json('effects.0.shift_name'));
    }

    public function test_unscheduled_open_hours_setting_is_respected_and_has_a_code_default(): void
    {
        AttendanceLog::create(['employee_id' => $this->waiter->id, 'work_date' => '2026-12-10', 'check_in_at' => Carbon::parse('2026-12-10 16:30', 'Asia/Ho_Chi_Minh')]);
        $this->setting('review_unscheduled_open_hours', 2);

        $this->review(1)->assertOk()->assertJson(['status' => 'unassigned']);
    }

    public function test_check_in_after_review_time_is_not_penalized(): void
    {
        $evening = $this->shift('Ca tối', '17:00', '23:00');
        $this->shiftLog($this->waiter, $evening, '2026-12-10', '2026-12-10 21:00');

        $this->review(1)->assertOk()->assertJson(['status' => 'unassigned']);
    }

    public function test_early_check_out_beyond_grace_is_not_penalized_even_if_shift_still_covers(): void
    {
        $evening = $this->shift('Ca tối', '17:00', '23:00');
        $this->shiftLog($this->waiter, $evening, '2026-12-10', '2026-12-10 17:00', '2026-12-10 19:30');   // 20:30 - 30' = 20:00 > 19:30

        $this->review(1)->assertOk()->assertJson(['status' => 'unassigned']);
    }

    public function test_occurred_at_in_utc_z_format_maps_to_the_right_shift(): void
    {
        $evening = $this->shift('Ca tối', '17:00', '23:00');
        $this->shiftLog($this->waiter, $evening, '2026-12-10', '2026-12-10 17:00');
        // 20:30 ICT = 13:30 UTC
        $r = $this->review(1, 'service', ['occurred_at' => '2026-12-10T13:30:00Z'])->assertOk();

        $this->assertSame(['NV0123'], $this->codes($r));
        $this->assertSame('Ca tối', $r->json('effects.0.shift_name'));
    }

    public function test_long_shift_name_is_truncated_and_does_not_break_ingest(): void
    {
        $long = $this->shift(str_repeat('Ca dài ', 30), '17:00', '23:00');
        $this->shiftLog($this->waiter, $long, '2026-12-10', '2026-12-10 17:00');

        $r = $this->review(1)->assertOk();
        $this->assertSame(100, mb_strlen($r->json('effects.0.shift_name')));
    }

    public function test_code_defaults_apply_when_settings_rows_are_missing(): void
    {
        Setting::whereIn('key', ['review_bad_points_by_rating', 'review_service_penalty_mode', 'review_shift_grace_minutes', 'review_unscheduled_open_hours'])->delete();
        ReviewSettings::forget();
        $s = app(ReviewSettings::class);

        $this->assertSame(5, $s->badPointsFor(1));
        $this->assertSame(3, $s->badPointsFor(2));
        $this->assertSame(1, $s->badPointsFor(3));
        $this->assertSame('team_on_shift', $s->get('review_service_penalty_mode'));
        $this->assertSame(30, (int) $s->get('review_shift_grace_minutes'));
        $this->assertSame(12, (int) $s->get('review_unscheduled_open_hours'));
    }
}
