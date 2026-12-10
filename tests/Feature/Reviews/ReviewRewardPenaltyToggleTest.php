<?php

namespace Tests\Feature\Reviews;

use App\Models\CustomerReview;
use App\Models\CustomerReviewEffect;
use App\Models\Penalty;
use App\Models\Reward;
use App\Models\Setting;
use App\Models\User;
use App\Services\Reviews\ReviewSettings;
use PHPUnit\Framework\Attributes\DataProvider;

/** Công tắc thưởng/phạt riêng, phạt theo từng sao, và validation form cài đặt tương ứng. */
class ReviewRewardPenaltyToggleTest extends ReviewTestCase
{
    private function good(array $over = []): array
    {
        return $this->payload(array_replace_recursive(['review' => ['rating' => 5, 'reason_category' => null, 'issue_tags' => []]], $over));
    }

    private function bad(int $rating): array
    {
        return $this->payload(['review' => ['rating' => $rating]]);
    }

    public function test_penalty_disabled_records_bad_review_without_penalty_or_deduction(): void
    {
        $this->setting('review_penalty_enabled', '0');

        $response = $this->signedPost($this->bad(1))->assertOk();

        $response->assertJson(['status' => 'recorded_no_points', 'sentiment' => 'bad', 'rating' => 1, 'notify' => false]);
        $this->assertSame(0, Penalty::count());
        $this->assertNull($this->monthly($this->waiter));
        $review = CustomerReview::firstOrFail();
        $this->assertSame(1, $review->rating);
        $this->assertContains('penalty_disabled', $review->integrity_flags);
        $this->assertSame(0, $review->points_total);
        $effect = CustomerReviewEffect::firstOrFail(); // vẫn ghi nhận NV gắn với review (0 điểm)
        $this->assertSame(0, $effect->points);
        $this->assertNull($effect->penalty_id);
    }

    public function test_penalty_disabled_does_not_block_reward(): void
    {
        $this->setting('review_penalty_enabled', '0');

        $this->signedPost($this->good())->assertOk()->assertJson(['status' => 'scored']);

        $this->assertSame(1, Reward::count());
    }

    public function test_reward_disabled_records_good_review_without_reward(): void
    {
        $this->setting('review_reward_enabled', '0');

        $this->signedPost($this->good())->assertOk()->assertJson(['status' => 'recorded_no_points', 'sentiment' => 'good']);

        $this->assertSame(0, Reward::count());
        $this->assertContains('reward_disabled', CustomerReview::firstOrFail()->integrity_flags);
        $this->assertSame(0, CustomerReviewEffect::count());
    }

    public function test_reward_disabled_does_not_block_penalty(): void
    {
        $this->setting('review_reward_enabled', '0');

        $this->signedPost($this->bad(2))->assertOk()->assertJson(['status' => 'scored']);

        $this->assertSame(1, Penalty::count());
    }

    public function test_master_switch_off_still_wins_over_enabled_toggles(): void
    {
        $this->setting('review_integration_enabled', '0');

        $this->signedPost($this->bad(1))->assertOk();
        $this->signedPost($this->good())->assertOk();

        $this->assertSame(0, Penalty::count());
        $this->assertSame(0, Reward::count());
    }

    public function test_per_review_mode_is_default_and_rewards_each_good_review(): void
    {
        $this->assertSame('per_review', app(ReviewSettings::class)->rewardMode());

        $this->signedPost($this->good())->assertOk()->assertJson(['status' => 'scored']);
        $this->signedPost($this->good())->assertOk()->assertJson(['status' => 'scored']);

        $this->assertSame(2, Reward::count());
        $this->assertSame(10, $this->monthly($this->waiter)->rewarded_points);
    }

    public function test_penalty_is_per_star_for_1_2_3_and_none_for_4_or_5(): void
    {
        $this->setting('review_bad_points_by_rating', ['1' => 5, '2' => 3, '3' => 1]);
        $this->setting('review_bad_points', 99); // fallback ngầm không được dùng khi sao 1..3 có trong map

        foreach ([1 => 5, 2 => 3, 3 => 1] as $star => $points) {
            $r = $this->signedPost($this->bad($star))->assertOk();
            $this->assertSame(-$points, $r->json('effects.0.points'), "{$star} sao");
        }
        $this->assertSame(100 - 9, $this->monthly($this->waiter)->final_score);

        $four = $this->signedPost($this->bad(4))->assertOk();
        $this->assertSame('recorded_no_points', $four->json('status'));
        $this->assertSame('neutral', $four->json('sentiment'));
        $this->assertSame(3, Penalty::count());
    }

    public function test_db_value_above_3_is_clamped_at_runtime_and_form(): void
    {
        $this->setting('review_bad_max_rating', 4);
        $this->setting('review_bad_points', 7); // fallback KHÔNG được dùng cho 4★

        $four = $this->signedPost($this->bad(4))->assertOk();

        $this->assertSame('neutral', $four->json('sentiment'));
        $this->assertSame(0, Penalty::count());
        $this->assertSame(3, app(ReviewSettings::class)->badMaxRating());
        $this->actingAs($this->settingsUser())->get(route('review-settings.index'))->assertOk()
            ->assertSee('name="review_bad_max_rating" min="1" max="3" step="1" value="3"', false);
    }

    public function test_percent_mode_does_not_reward_each_review_but_attributes_employee(): void
    {
        $this->setting('review_reward_mode', 'percent_week');

        $this->signedPost($this->good())->assertOk()->assertJson(['status' => 'recorded_no_points']);
        $this->signedPost($this->bad(4))->assertOk(); // neutral: vẫn tính vào tổng của NV

        $this->assertSame(0, Reward::count());
        $this->assertSame(2, CustomerReviewEffect::where('employee_id', $this->waiter->id)->where('points', 0)->count());
        $this->assertContains('reward_period_mode', CustomerReview::orderBy('id')->firstOrFail()->integrity_flags);
    }

    public function test_percent_mode_still_penalizes_bad_reviews(): void
    {
        $this->setting('review_reward_mode', 'percent_month');

        $this->signedPost($this->bad(2))->assertOk()->assertJson(['status' => 'scored']);

        $this->assertSame(1, Penalty::count());
    }

    public function test_cannot_assign_when_penalty_disabled(): void
    {
        $this->setting('review_unassigned_policy', 'hold');
        $r = $this->signedPost($this->payload(['review' => ['rating' => 2, 'reason_category' => 'food'], 'served_by' => []]))->assertOk();
        $this->assertSame('unassigned', $r->json('status'));
        $review = CustomerReview::firstOrFail();
        $svc = app(\App\Services\Reviews\CustomerReviewScoringService::class);
        $this->assertTrue($svc->canApplyPoints($review));

        $this->setting('review_penalty_enabled', '0');

        $this->assertFalse($svc->canApplyPoints($review->fresh()));
    }

    // ------------------------------------------------------------ validation form

    public function test_form_saves_toggles_mode_and_percent_values(): void
    {
        $this->actingAs($this->settingsUser())->put(route('review-settings.update'), $this->formPayload([
            'review_reward_enabled'        => '0',
            'review_penalty_enabled'       => '0',
            'review_reward_mode'           => 'percent_week',
            'review_percent_min_reviews'   => '8',
            'review_percent_threshold'     => '90',
            'review_percent_reward_points' => '7',
        ]))->assertRedirect(route('review-settings.index'))->assertSessionHasNoErrors();

        $s = app(ReviewSettings::class);
        $this->assertFalse($s->rewardEnabled());
        $this->assertFalse($s->penaltyEnabled());
        $this->assertSame('percent_week', $s->rewardMode());
        $this->assertSame(8, $s->int('review_percent_min_reviews'));
        $this->assertSame(90, $s->int('review_percent_threshold'));
        $this->assertSame(7, $s->int('review_percent_reward_points'));
    }

    public function test_form_does_not_require_or_overwrite_hidden_bad_points_fallback(): void
    {
        $before = app(ReviewSettings::class)->int('review_bad_points');

        $this->actingAs($this->settingsUser())->put(route('review-settings.update'), $this->formPayload())
            ->assertSessionHasNoErrors();

        $this->assertSame($before, app(ReviewSettings::class)->int('review_bad_points'));
    }

    public function test_settings_page_shows_new_controls_and_hides_single_bad_points_input(): void
    {
        $this->actingAs($this->settingsUser())->get(route('review-settings.index'))->assertOk()
            ->assertSee('name="review_reward_enabled"', false)
            ->assertSee('name="review_penalty_enabled"', false)
            ->assertSee('name="review_reward_mode"', false)
            ->assertSee('name="review_percent_threshold"', false)
            ->assertDontSee('name="review_bad_points"', false);
    }

    #[DataProvider('invalidProvider')]
    public function test_invalid_new_settings_are_rejected_without_changes(string $field, mixed $value): void
    {
        $before = Setting::where('key', 'like', 'review_%')->orderBy('key')->pluck('value', 'key')->all();

        $this->actingAs($this->settingsUser())->put(route('review-settings.update'), $this->formPayload([$field => $value]))
            ->assertSessionHasErrors($field);

        $this->assertSame($before, Setting::where('key', 'like', 'review_%')->orderBy('key')->pluck('value', 'key')->all());
    }

    public static function invalidProvider(): array
    {
        return [
            'mode lạ'            => ['review_reward_mode', 'daily'],
            'bad max 4 sao'      => ['review_bad_max_rating', '4'],
            'bad max 5 sao'      => ['review_bad_max_rating', '5'],
            'threshold 0'        => ['review_percent_threshold', '0'],
            'threshold 101'      => ['review_percent_threshold', '101'],
            'min reviews 0'      => ['review_percent_min_reviews', '0'],
            'điểm % âm'          => ['review_percent_reward_points', '-1'],
            'điểm % chữ'         => ['review_percent_reward_points', 'abc'],
            'reward toggle lạ'   => ['review_reward_enabled', '2'],
            'penalty toggle lạ'  => ['review_penalty_enabled', 'yes'],
        ];
    }
}
