<?php

namespace Tests\Feature\Reviews;

use App\Models\Appeal;
use App\Models\CustomerReview;
use App\Models\EmployeeScore;
use App\Models\MonthlyEmployeeScore;
use App\Models\Penalty;
use App\Models\Reward;
use App\Models\User;
use App\Services\Reviews\CustomerReviewScoringService;
use DomainException;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class CustomerReviewVoidAssignTest extends ReviewTestCase
{
    private function service(): CustomerReviewScoringService
    {
        return app(CustomerReviewScoringService::class);
    }

    private function reviewFrom(\Illuminate\Testing\TestResponse $response): CustomerReview
    {
        return CustomerReview::where('reference_code', $response->json('reference'))->firstOrFail();
    }

    public function test_voiding_review_revokes_penalty_and_refunds_points(): void
    {
        $review = $this->reviewFrom($this->signedPost($this->payload())->assertOk());
        $this->assertSame(90, $this->monthly($this->waiter)->final_score);

        $this->service()->void($review, $this->admin, 'Khách nhầm bàn');

        $review->refresh();
        $this->assertSame('voided', $review->status);
        $this->assertSame($this->admin->id, $review->voided_by);
        $this->assertNotNull($review->voided_at);
        $this->assertSame('Khách nhầm bàn', $review->void_reason);

        $penalty = Penalty::first();
        $this->assertSame('revoked', $penalty->status);
        $this->assertSame($this->admin->id, $penalty->revoked_by);
        $monthly = $this->monthly($this->waiter);
        $this->assertSame(100, $monthly->final_score);
        $this->assertSame(0, $monthly->deducted_points);
        $adjustment = EmployeeScore::where('type', 'adjustment')->first();
        $this->assertSame(10, $adjustment->points);
    }

    public function test_voiding_reward_review_removes_reward_points(): void
    {
        $review = $this->reviewFrom($this->signedPost($this->payload(['review' => ['rating' => 5, 'reason_category' => null, 'issue_tags' => []]]))->assertOk());
        $this->assertSame(5, $this->monthly($this->waiter)->surplus_points);

        $this->service()->void($review, $this->admin, 'Đánh giá ảo');

        $this->assertSame('revoked', Reward::first()->status);
        $monthly = $this->monthly($this->waiter);
        $this->assertSame(0, $monthly->surplus_points);
        $this->assertSame(0, $monthly->rewarded_points);
        $this->assertSame(100, $monthly->final_score);
    }

    public function test_second_void_is_rejected_and_refunds_only_once(): void
    {
        $review = $this->reviewFrom($this->signedPost($this->payload())->assertOk());
        $this->service()->void($review, $this->admin, 'lần 1');

        try {
            $this->service()->void($review->fresh(), $this->admin, 'lần 2');
            $this->fail('Huỷ lần 2 phải bị từ chối');
        } catch (DomainException $e) {
            $this->assertStringContainsString('đã được huỷ', $e->getMessage());
        }

        $this->assertSame(100, $this->monthly($this->waiter)->final_score);
        $this->assertSame(1, EmployeeScore::where('type', 'adjustment')->count());
    }

    public function test_void_refunds_the_month_the_penalty_was_approved_in(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 11, 15, 20, 0, 0, config('app.timezone')));
        $review = $this->reviewFrom($this->signedPost($this->payload(['business_date' => '2026-11-15', 'occurred_at' => now()->toIso8601String()]))->assertOk());
        $november = MonthlyEmployeeScore::where('employee_id', $this->waiter->id)->where('month', 11)->first();
        $this->assertSame(90, $november->final_score);

        Carbon::setTestNow(Carbon::create(2026, 12, 2, 9, 0, 0, config('app.timezone')));
        $this->service()->void($review, $this->admin, 'huỷ sau sang tháng');

        $this->assertSame(100, $november->fresh()->final_score);
        $this->assertNull(MonthlyEmployeeScore::where('employee_id', $this->waiter->id)->where('month', 12)->first());
        Carbon::setTestNow();
    }

    public function test_review_with_no_effects_can_be_voided(): void
    {
        $review = $this->reviewFrom($this->signedPost($this->payload(['review' => ['rating' => 4]]))->assertOk());

        $this->service()->void($review, $this->admin, 'rác');

        $this->assertSame('voided', $review->fresh()->status);
    }

    public function test_voided_review_does_not_free_daily_cap(): void
    {
        $this->setting('review_daily_penalty_cap', 10);
        $first = $this->reviewFrom($this->signedPost($this->payload())->assertOk());
        $this->service()->void($first, $this->admin, 'x');

        $next = $this->signedPost($this->payload())->assertOk();

        // Ngữ nghĩa bảng đếm: chỉ tăng, huỷ review không hoàn lại trần trong ngày.
        $this->assertSame([], $next->json('effects'));
        $this->assertTrue($next->json('capped'));
    }

    public function test_accepted_appeal_revokes_penalty_and_refunds_approved_month(): void
    {
        $user = User::factory()->create();
        $this->waiter->update(['user_id' => $user->id]);

        Carbon::setTestNow(Carbon::create(2026, 11, 20, 20, 0, 0, config('app.timezone')));
        $this->signedPost($this->payload(['business_date' => '2026-11-20', 'occurred_at' => now()->toIso8601String()]))->assertOk();
        $penalty = Penalty::first();
        $appeal = Appeal::create(['penalty_id' => $penalty->id, 'appellant_id' => $user->id, 'reason' => 'Không đúng', 'status' => 'pending']);

        $reviewer = User::factory()->create();
        $reviewer->givePermissionTo(Permission::firstOrCreate(['name' => 'review-appeals']));
        Carbon::setTestNow(Carbon::create(2026, 12, 2, 9, 0, 0, config('app.timezone')));

        $this->actingAs($reviewer)->post(route('appeals.accept', $appeal))->assertRedirect();

        $this->assertSame('revoked', $penalty->fresh()->status);
        $november = MonthlyEmployeeScore::where('employee_id', $this->waiter->id)->where('month', 11)->first();
        $this->assertSame(100, $november->final_score);
        $this->assertSame('scored', CustomerReview::first()->status);

        // Huỷ review sau khi phiếu đã thu hồi (qua khiếu nại) không hoàn điểm lần nữa.
        $this->service()->void(CustomerReview::first(), $this->admin, 'dọn dẹp');
        $this->assertSame(100, $november->fresh()->final_score);
        Carbon::setTestNow();
    }

    public function test_assign_applies_points_once_to_unassigned_review(): void
    {
        $review = $this->reviewFrom($this->signedPost($this->payload(['served_by' => []]))->assertOk());
        $this->assertSame('unassigned', $review->status);
        $this->assertSame(0, Penalty::count());

        $assigned = $this->service()->assign($review, [$this->waiter->id], $this->admin);

        $this->assertSame('scored', $assigned->status);
        $this->assertSame(-10, $assigned->points_total);
        $this->assertSame(90, $this->monthly($this->waiter)->final_score);
        $penalty = Penalty::first();
        $this->assertSame('approved', $penalty->status);
        $this->assertSame($this->admin->id, $penalty->approved_by);
        $this->assertSame(1, $assigned->effects->count());
    }

    public function test_team_assignment_splits_only_between_on_shift_members(): void
    {
        $review = $this->reviewFrom($this->signedPost($this->payload(['served_by' => []]))->assertOk());
        $this->putOnShift($this->cook);
        $this->putOnShift($this->cook2);
        $this->setting('review_team_penalty_mode', 'split');
        $assigned = $this->service()->assign($review, [], $this->admin, [$this->kitchenTeam->id]);
        $this->assertSame(-10, $assigned->points_total);
        $this->assertSame(95, $this->monthly($this->cook)->final_score);
        $this->assertSame(95, $this->monthly($this->cook2)->final_score);
        $this->assertNull($this->monthly($this->waiter));
    }

    public function test_team_assignment_rejects_empty_team_without_partial_scoring(): void
    {
        $review = $this->reviewFrom($this->signedPost($this->payload(['served_by' => []]))->assertOk());
        $this->putOnShift($this->cook);
        try {
            $this->service()->assign($review, [], $this->admin, [$this->kitchenTeam->id, $this->serviceTeam->id]);
            $this->fail('Đội không có nhân viên trong ca phải bị từ chối.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('không có nhân viên', $e->getMessage());
        }
        $this->assertSame('unassigned', $review->fresh()->status);
        $this->assertSame(0, Penalty::count());
    }

    public function test_team_assignment_rejects_other_branch(): void
    {
        $review = $this->reviewFrom($this->signedPost($this->payload(['served_by' => []]))->assertOk());
        $branch = \App\Models\Branch::create(['code' => 'OTHER', 'name' => 'Khác', 'is_active' => true]);
        $team = \App\Models\Team::create(['code' => 'OTHER', 'name' => 'Khác', 'branch_id' => $branch->id, 'is_active' => true]);
        $this->expectException(DomainException::class);
        $this->service()->assign($review, [], $this->admin, [$team->id]);
    }

    public function test_second_assign_is_blocked(): void
    {
        $review = $this->reviewFrom($this->signedPost($this->payload(['served_by' => []]))->assertOk());
        $this->service()->assign($review, [$this->waiter->id], $this->admin);

        $this->expectException(DomainException::class);
        try {
            $this->service()->assign($review->fresh(), [$this->cook->id], $this->admin);
        } finally {
            $this->assertSame(1, Penalty::count());
            $this->assertNull($this->monthly($this->cook));
        }
    }

    public function test_assign_rejects_scored_reviews_and_exempt_only_targets(): void
    {
        $scored = $this->reviewFrom($this->signedPost($this->payload())->assertOk());
        try {
            $this->service()->assign($scored, [$this->cook->id], $this->admin);
            $this->fail('Review đã tính điểm không được gán');
        } catch (DomainException) {
            $this->assertNull($this->monthly($this->cook));
        }

        $unassigned = $this->reviewFrom($this->signedPost($this->payload(['served_by' => []]))->assertOk());
        $adminUser = User::factory()->create();
        $adminUser->assignRole('admin');
        $this->cook->update(['user_id' => $adminUser->id]);
        $this->expectException(DomainException::class);
        $this->service()->assign($unassigned, [$this->cook->id], $this->admin);
    }

    public function test_assign_respects_daily_cap(): void
    {
        $this->setting('review_daily_penalty_cap', 10);
        $this->signedPost($this->payload())->assertOk(); // dùng hết trần của NV0123
        $review = $this->reviewFrom($this->signedPost($this->payload(['served_by' => []]))->assertOk());

        $assigned = $this->service()->assign($review, [$this->waiter->id], $this->admin);

        $this->assertSame('recorded_no_points', $assigned->status);
        $this->assertTrue($assigned->capped);
        $this->assertSame(90, $this->monthly($this->waiter)->final_score);
    }
}
