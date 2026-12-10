<?php

namespace Tests\Feature\Reviews;

use App\Models\Branch;
use App\Models\CustomerReview;
use App\Models\IntegrationClient;
use App\Models\Penalty;
use App\Models\Regulation;
use App\Models\ReviewReasonTeamMapping;
use App\Models\Setting;
use App\Models\Team;
use App\Models\User;
use App\Models\Violation;
use App\Services\Reviews\ReviewSettings;
use Database\Seeders\ReviewIntegrationSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/** UI quản trị đánh giá khách (P6): /customer-reviews, /review-settings, lọc violation hệ thống. */
class CustomerReviewsUiTest extends ReviewTestCase
{
    private function userWith(string ...$permissions): User
    {
        $user = User::factory()->create();
        foreach ($permissions as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
            $user->givePermissionTo($p);
        }
        // Người dùng thuộc chi nhánh D1 (phạm vi review theo chi nhánh của nhân viên gắn với user).
        $this->makeEmployee('U' . $user->id, 'User ' . $user->id)->update(['user_id' => $user->id]);
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        return $user;
    }

    private function manager(): User
    {
        return $this->userWith('view-customer-reviews', 'manage-customer-reviews');
    }

    private function settingsAdmin(): User
    {
        return $this->userWith('manage-review-settings');
    }

    private function ingest(array $over = []): CustomerReview
    {
        $response = $this->signedPost($this->payload($over))->assertOk();

        return CustomerReview::where('reference_code', $response->json('reference'))->firstOrFail();
    }

    private function unassigned(): CustomerReview
    {
        $review = $this->ingest(['served_by' => []]);
        $this->assertSame('unassigned', $review->status);

        return $review;
    }

    // ---------------------------------------------------------------- quyền / đăng nhập

    private function allRoutes(CustomerReview $review, ReviewReasonTeamMapping $mapping): array
    {
        return [
            [['GET', route('customer-reviews.index')], ['GET', route('customer-reviews.show', $review)]],
            [['POST', route('customer-reviews.void', $review)], ['POST', route('customer-reviews.assign', $review)]],
            [
                ['GET', route('review-settings.index')],
                ['PUT', route('review-settings.update')],
                ['POST', route('review-settings.mappings.store')],
                ['PUT', route('review-settings.mappings.update', $mapping)],
                ['DELETE', route('review-settings.mappings.destroy', $mapping)],
            ],
        ];
    }

    private function makeMapping(): ReviewReasonTeamMapping
    {
        return ReviewReasonTeamMapping::create(['branch_id' => $this->branch->id, 'team_id' => $this->kitchenTeam->id, 'reason_category' => 'food']);
    }

    public function test_every_new_route_redirects_guests_to_login(): void
    {
        $review = $this->ingest();

        foreach ($this->allRoutes($review, $this->makeMapping()) as $group) {
            foreach ($group as [$method, $url]) {
                $this->call($method, $url)->assertRedirect(route('login'));
            }
        }
    }

    public function test_every_new_route_is_forbidden_without_permission(): void
    {
        $review = $this->ingest();
        $nobody = User::factory()->create();

        foreach ($this->allRoutes($review, $this->makeMapping()) as $group) {
            foreach ($group as [$method, $url]) {
                $this->actingAs($nobody)->call($method, $url)->assertForbidden();
            }
        }
    }

    public function test_viewer_can_read_but_not_void_or_assign(): void
    {
        $review = $this->ingest();
        $viewer = $this->userWith('view-customer-reviews');

        $this->actingAs($viewer)->get(route('customer-reviews.index'))->assertOk();
        $this->actingAs($viewer)->get(route('customer-reviews.show', $review))->assertOk()
            ->assertDontSee('voidReviewModal');
        $this->actingAs($viewer)->post(route('customer-reviews.void', $review), ['reason' => 'xx yy'])->assertForbidden();
        $this->actingAs($viewer)->post(route('customer-reviews.assign', $review), ['employee_ids' => [$this->waiter->id]])->assertForbidden();
        $this->assertSame('scored', $review->fresh()->status);
    }

    public function test_review_settings_forbidden_for_user_with_only_manage_settings(): void
    {
        $director = $this->userWith('manage-settings', 'view-customer-reviews', 'manage-customer-reviews');

        $this->actingAs($director)->get(route('review-settings.index'))->assertForbidden();
        $this->actingAs($director)->put(route('review-settings.update'), $this->settingsPayload())->assertForbidden();
    }

    public function test_sidebar_hides_entries_without_permission(): void
    {
        $viewer = $this->userWith('view-customer-reviews');
        $html = $this->actingAs($viewer)->get(route('customer-reviews.index'))->assertOk()->getContent();
        $this->assertStringContainsString(route('customer-reviews.index'), $html);
        $this->assertStringNotContainsString(route('review-settings.index'), $html);
    }

    // ---------------------------------------------------------------- index + lọc

    public function test_index_filters_by_each_criterion_and_unassigned_tab(): void
    {
        $manager = $this->userWith('view-customer-reviews', 'view-all-branch-customer-reviews');
        $other = Branch::create(['code' => 'D2', 'name' => 'Darcy Q2', 'is_active' => true]);

        $bad = $this->ingest();
        $good = $this->ingest([
            'review' => ['rating' => 5, 'reason_category' => null, 'issue_tags' => []],
            'business_date' => now()->subDays(2)->toDateString(),
            'occurred_at' => now()->subDays(2)->toIso8601String(),
        ]);
        $good->update(['business_date' => now()->subDays(40)->toDateString()]); // sửa trực tiếp để thử lọc tháng/ngày
        $unassigned = $this->unassigned();
        $d2 = CustomerReview::factory()->create(['branch_id' => $other->id, 'status' => 'recorded_no_points', 'sentiment' => 'neutral', 'rating' => 4]);

        $ids = fn (array $q) => $this->actingAs($manager)->get(route('customer-reviews.index', $q))->assertOk()
            ->viewData('reviews')->pluck('id')->sort()->values()->all();

        $this->assertEqualsCanonicalizing([$bad->id, $good->id, $unassigned->id, $d2->id], $ids([]));
        $this->assertSame([$d2->id], $ids(['branch_id' => $other->id]));
        $this->assertSame([$good->id], $ids(['sentiment' => 'good']));
        $this->assertEqualsCanonicalizing([$bad->id, $unassigned->id], $ids(['sentiment' => 'bad']));
        $this->assertSame([$unassigned->id], $ids(['status' => 'unassigned']));
        $this->assertSame([$d2->id], $ids(['status' => 'recorded_no_points']));
        $this->assertEqualsCanonicalizing([$bad->id, $good->id], $ids(['employee_id' => $this->waiter->id]));
        $this->assertSame([$good->id], $ids(['month' => now()->subDays(40)->format('Y-m')]));
        $this->assertSame([$good->id], $ids(['date' => now()->subDays(40)->toDateString()]));
        $this->assertEqualsCanonicalizing([$bad->id, $unassigned->id], $ids(['reason' => 'service']));
        $this->assertSame([$unassigned->id], $ids(['branch_id' => $this->branch->id, 'status' => 'unassigned', 'sentiment' => 'bad']));

        $this->actingAs($manager)->get(route('customer-reviews.index'))->assertOk()
            ->assertSee('data-unassigned-count', false)->assertSee('Chưa quy lỗi');
    }

    public function test_index_rejects_invalid_filter_values(): void
    {
        $manager = $this->manager();
        $this->unassigned();

        // tham số sai bị bỏ qua và báo ngay trên trang (không redirect, không 500)
        $this->actingAs($manager)->get(route('customer-reviews.index', ['status' => 'bogus']))
            ->assertOk()->assertSee('data-filter-errors', false)->assertViewHas('reviews', fn ($r) => $r->count() === 1);
        $this->actingAs($manager)->get(route('customer-reviews.index', ['month' => '2026-13', 'status' => 'unassigned']))
            ->assertOk()->assertSee('data-filter-errors', false)->assertViewHas('reviews', fn ($r) => $r->count() === 1);
        $this->actingAs($manager)->get(route('customer-reviews.index', ['status' => 'unassigned']))
            ->assertOk()->assertDontSee('data-filter-errors', false);
    }

    public function test_index_query_count_does_not_grow_with_rows(): void
    {
        $manager = $this->manager();
        CustomerReview::factory()->count(2)->create(['branch_id' => $this->branch->id]);
        $this->actingAs($manager)->get(route('customer-reviews.index'))->assertOk(); // khởi động (quyền, session) không tính

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($manager)->get(route('customer-reviews.index'))->assertOk();
        $few = count(DB::getQueryLog());

        CustomerReview::factory()->count(12)->create(['branch_id' => $this->branch->id]);
        DB::flushQueryLog();
        $this->actingAs($manager)->get(route('customer-reviews.index'))->assertOk();
        $many = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame($few, $many, 'số truy vấn không được tăng theo số dòng (N+1)');
    }

    public function test_show_page_lists_effects_and_links_to_penalty(): void
    {
        $review = $this->ingest();
        $viewer = $this->userWith('view-customer-reviews', 'view-penalties');
        $penalty = Penalty::first();

        $this->actingAs($viewer)->get(route('customer-reviews.show', $review))->assertOk()
            ->assertSee($review->reference_code)->assertSee($this->waiter->name)
            ->assertSee(route('penalties.show', $penalty), false)->assertSee('Phục vụ');
    }

    // ---------------------------------------------------------------- huỷ

    public function test_void_via_ui_refunds_points_and_blocks_second_void(): void
    {
        $manager = $this->manager();
        $review = $this->ingest();
        $this->assertSame(90, $this->monthly($this->waiter)->final_score);
        $usageBefore = DB::table('customer_review_daily_usages')->orderBy('id')->get()->toArray();

        $this->actingAs($manager)->post(route('customer-reviews.void', $review), ['reason' => 'Khách nhầm bàn'])
            ->assertRedirect(route('customer-reviews.show', $review))->assertSessionHas('success');

        $review->refresh();
        $this->assertSame('voided', $review->status);
        $this->assertSame($manager->id, $review->voided_by);
        $this->assertSame(100, $this->monthly($this->waiter)->final_score);
        // trần/ngày chỉ tăng — huỷ không đụng bảng đếm
        $this->assertEquals($usageBefore, DB::table('customer_review_daily_usages')->orderBy('id')->get()->toArray());
        $this->assertDatabaseHas('activity_log', ['log_name' => 'customer_review', 'causer_id' => $manager->id, 'description' => 'Huỷ đánh giá khách ' . $review->reference_code]);

        $this->actingAs($manager)->post(route('customer-reviews.void', $review), ['reason' => 'lần hai'])
            ->assertSessionHas('error');
        $this->assertSame(100, $this->monthly($this->waiter)->final_score);
        $this->assertSame(1, \App\Models\EmployeeScore::where('type', 'adjustment')->count());

        $this->actingAs($manager)->get(route('customer-reviews.show', $review))->assertOk()
            ->assertSee('Đã huỷ')->assertSee('Khách nhầm bàn')->assertDontSee('voidReviewModal');
    }

    public function test_void_requires_reason(): void
    {
        $manager = $this->manager();
        $review = $this->ingest();

        $this->actingAs($manager)->post(route('customer-reviews.void', $review), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->actingAs($manager)->post(route('customer-reviews.void', $review), ['reason' => 'a'])->assertSessionHasErrors('reason');
        $this->assertSame('scored', $review->fresh()->status);
        $this->assertSame(90, $this->monthly($this->waiter)->final_score);
    }

    public function test_void_modal_shows_daily_cap_note_and_modal_key(): void
    {
        $manager = $this->manager();
        $review = $this->ingest();

        $this->actingAs($manager)->get(route('customer-reviews.show', $review))->assertOk()
            ->assertSee('chỉ tăng', false)->assertSee('name="_modal" value="voidReviewModal"', false);
    }

    // ---------------------------------------------------------------- gán

    public function test_assign_applies_points_once_and_blocks_second_assign(): void
    {
        $manager = $this->manager();
        $review = $this->unassigned();

        $this->actingAs($manager)->post(route('customer-reviews.assign', $review), ['employee_ids' => [$this->waiter->id, '']])
            ->assertRedirect(route('customer-reviews.show', $review))->assertSessionHas('success');

        $review->refresh();
        $this->assertSame('scored', $review->status);
        $this->assertSame(-10, $review->points_total);
        $this->assertSame(90, $this->monthly($this->waiter)->final_score);
        $this->assertSame(1, Penalty::count());
        $this->assertDatabaseHas('activity_log', ['log_name' => 'customer_review', 'causer_id' => $manager->id, 'description' => 'Gán nhân viên cho đánh giá ' . $review->reference_code]);

        $this->actingAs($manager)->post(route('customer-reviews.assign', $review), ['employee_ids' => [$this->cook->id]])
            ->assertSessionHasErrors('employee_ids');
        $this->assertSame(1, Penalty::count());
        $this->assertSame(90, $this->monthly($this->waiter)->final_score);
        $this->assertNull($this->monthly($this->cook));
    }

    public function test_assign_team_through_modal_uses_on_shift_members(): void
    {
        $manager = $this->manager();
        $review = $this->unassigned();
        $this->putOnShift($this->cook);
        $this->actingAs($manager)->post(route('customer-reviews.assign', $review), [
            'assignment_target' => 'teams', 'team_ids' => [$this->kitchenTeam->id],
        ])->assertSessionHas('success');
        $this->assertSame('scored', $review->fresh()->status);
        $this->assertSame(90, $this->monthly($this->cook)->final_score);
        $this->assertNull($this->monthly($this->cook2));
    }

    public function test_assign_rejects_employee_from_another_branch_and_creates_nothing(): void
    {
        $manager = $this->manager();
        $review = $this->unassigned();
        $other = Branch::create(['code' => 'D2', 'name' => 'Darcy Q2', 'is_active' => true]);
        $stranger = $this->makeEmployee('NV0777', 'Khác Chi Nhánh', null, $other);

        $this->actingAs($manager)->post(route('customer-reviews.assign', $review), ['employee_ids' => [$this->waiter->id, $stranger->id]])
            ->assertSessionHasErrors('employee_ids');

        $this->assertSame('unassigned', $review->fresh()->status);
        $this->assertSame(0, Penalty::count());
        $this->assertSame(0, $review->effects()->count());
        $this->assertNull($this->monthly($this->waiter));
        $this->assertNull($this->monthly($stranger));
    }

    public function test_assign_rejects_scoring_exempt_employee(): void
    {
        $manager = $this->manager();
        $review = $this->unassigned();
        $exemptEmployee = $this->makeEmployee('NV0888', 'Quản Trị', null);
        $exemptEmployee->update(['user_id' => $this->admin->id]); // admin => miễn chấm điểm
        $this->assertTrue($exemptEmployee->fresh()->isExemptFromScoring());

        $this->actingAs($manager)->post(route('customer-reviews.assign', $review), ['employee_ids' => [$exemptEmployee->id]])
            ->assertSessionHasErrors('employee_ids');

        $this->assertSame('unassigned', $review->fresh()->status);
        $this->assertSame(0, Penalty::count());
    }

    public function test_service_assign_rejects_other_branch_directly(): void
    {
        $review = $this->unassigned();
        $other = Branch::create(['code' => 'D2', 'name' => 'Darcy Q2', 'is_active' => true]);
        $stranger = $this->makeEmployee('NV0778', 'Khác CN', null, $other);

        try {
            app(\App\Services\Reviews\CustomerReviewScoringService::class)->assign($review, [$stranger->id], $this->admin);
            $this->fail('Phải từ chối NV khác chi nhánh');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('chi nhánh', $e->getMessage());
        }
        $this->assertSame(0, Penalty::count());
    }

    public function test_only_unassigned_reviews_can_be_assigned_and_validation_applies(): void
    {
        $manager = $this->manager();
        $scored = $this->ingest();

        $this->actingAs($manager)->post(route('customer-reviews.assign', $scored), ['employee_ids' => [$this->cook->id]])
            ->assertSessionHasErrors('employee_ids');
        $this->assertSame(1, Penalty::count());

        $unassigned = $this->unassigned();
        $this->actingAs($manager)->post(route('customer-reviews.assign', $unassigned), ['employee_ids' => []])->assertSessionHasErrors('employee_ids');
        $this->actingAs($manager)->post(route('customer-reviews.assign', $unassigned), ['employee_ids' => [999999]])->assertSessionHasErrors('employee_ids.0');
        $this->actingAs($manager)->post(route('customer-reviews.assign', $unassigned), ['employee_ids' => [$this->waiter->id, $this->waiter->id]])->assertSessionHasErrors('employee_ids.0');
        $this->assertSame('unassigned', $unassigned->fresh()->status);

        $this->actingAs($manager)->get(route('customer-reviews.show', $scored))->assertOk()->assertDontSee('assignReviewModal');
        $this->actingAs($manager)->get(route('customer-reviews.show', $unassigned))->assertOk()->assertSee('assignReviewModal');
    }

    // ---------------------------------------------------------------- cài đặt

    private function settingsPayload(array $over = []): array
    {
        $systemId = (int) Setting::getValue('integration_system_user_id');

        return array_replace([
            'review_integration_enabled'  => '1',
            'review_good_min_rating'      => '5',
            'review_bad_max_rating'       => '3',
            'review_good_points'          => '5',
            'review_bad_points'           => '12',
            'review_no_scan_points'       => '0',
            'review_no_scan_mode'         => 'none',
            'review_team_penalty_mode'    => 'split',
            'review_unassigned_policy'    => 'hold',
            'review_daily_penalty_cap'    => '30',
            'review_daily_reward_cap'     => '0',
            'review_attribution_priority' => ['most_served', 'call_ack'],
            'review_tag_category_map'     => json_encode(['food_cold' => 'food', 'price' => null]),
            'review_go_live_at'           => '2026-12-10T08:30',
            'integration_system_user_id'  => (string) $systemId,
        ], $over);
    }

    private function reviewSettingRows(): array
    {
        return Setting::where(fn ($q) => $q->where('key', 'like', 'review_%')->orWhere('key', 'integration_system_user_id'))
            ->orderBy('key')->pluck('value', 'key')->all();
    }

    public function test_valid_settings_update_changes_values_and_refreshes_cache(): void
    {
        $admin = $this->settingsAdmin();
        $this->assertSame(10, app(ReviewSettings::class)->int('review_bad_points')); // nạp cache giá trị cũ

        $this->actingAs($admin)->get(route('review-settings.index'))->assertOk();
        $this->actingAs($admin)->put(route('review-settings.update'), $this->settingsPayload())
            ->assertRedirect(route('review-settings.index'))->assertSessionHas('success');

        $fresh = app(ReviewSettings::class);
        $this->assertSame(12, $fresh->int('review_bad_points'));
        $this->assertSame(30, $fresh->int('review_daily_penalty_cap'));
        $this->assertSame(0, $fresh->int('review_daily_reward_cap'));
        $this->assertSame('split', $fresh->get('review_team_penalty_mode'));
        $this->assertSame(['most_served', 'call_ack'], $fresh->attributionPriority());
        $this->assertSame('food', $fresh->tagCategoryMap()['food_cold']);
        $this->assertStringStartsWith('2026-12-10 08:30', (string) $fresh->get('review_go_live_at'));
        $this->assertDatabaseHas('activity_log', ['description' => 'Cập nhật cài đặt đánh giá khách', 'causer_id' => $admin->id]);

        $this->actingAs($admin)->get(route('review-settings.index'))->assertOk()->assertSee('value="12"', false);
    }

    public static function invalidSettings(): array
    {
        return [
            'bad_points chữ'          => [['review_bad_points' => 'abc']],
            'bad_points âm'           => [['review_bad_points' => '-5']],
            'bad_points quá lớn'      => [['review_bad_points' => '101']],
            'bad_points thập phân'    => [['review_bad_points' => '1.5']],
            'good_min ngoài 1..5'     => [['review_good_min_rating' => '6']],
            'bad_max >= good_min'     => [['review_bad_max_rating' => '5']],
            'mode lạ'                 => [['review_no_scan_mode' => 'everyone']],
            'team mode lạ'            => [['review_team_penalty_mode' => 'all']],
            'policy lạ'               => [['review_unassigned_policy' => 'drop']],
            'enabled lạ'              => [['review_integration_enabled' => 'yes']],
            'cap chữ'                 => [['review_daily_penalty_cap' => 'x']],
            'cap âm'                  => [['review_daily_reward_cap' => '-1']],
            'priority lạ'             => [['review_attribution_priority' => ['hacker']]],
            'priority trùng'          => [['review_attribution_priority' => ['call_ack', 'call_ack']]],
            'priority rỗng'           => [['review_attribution_priority' => []]],
            'tag map không phải JSON' => [['review_tag_category_map' => '{bad json']],
            'tag map là danh sách'    => [['review_tag_category_map' => '["food"]']],
            'tag map lý do lạ'        => [['review_tag_category_map' => '{"a":"pizza"}']],
            'go_live không phải ngày' => [['review_go_live_at' => 'không phải ngày']],
            'system user không tồn tại' => [['integration_system_user_id' => '999999']],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('invalidSettings')]
    public function test_invalid_settings_are_rejected_and_nothing_changes(array $override): void
    {
        $admin = $this->settingsAdmin();
        $before = $this->reviewSettingRows();

        $this->actingAs($admin)->put(route('review-settings.update'), $this->settingsPayload($override))
            ->assertSessionHasErrors();

        $this->assertSame($before, $this->reviewSettingRows());
        $this->assertSame(10, app(ReviewSettings::class)->int('review_bad_points'));
    }

    public function test_system_user_with_role_or_active_status_is_rejected(): void
    {
        $admin = $this->settingsAdmin();
        $loginable = User::factory()->create(['status' => 'active']);
        $withRole = User::factory()->create(['status' => 'inactive']);
        Role::firstOrCreate(['name' => 'manager']);
        $withRole->assignRole('manager');

        $this->actingAs($admin)->put(route('review-settings.update'), $this->settingsPayload(['integration_system_user_id' => (string) $loginable->id]))
            ->assertSessionHasErrors('integration_system_user_id');
        $this->actingAs($admin)->put(route('review-settings.update'), $this->settingsPayload(['integration_system_user_id' => (string) $withRole->id]))
            ->assertSessionHasErrors('integration_system_user_id');
    }

    public function test_settings_page_never_leaks_token_or_secret(): void
    {
        $admin = $this->settingsAdmin();

        $html = $this->actingAs($admin)->get(route('review-settings.index'))->assertOk()->getContent();

        $this->assertStringContainsString('ik_test_client', $html);
        $this->assertStringNotContainsString(self::TOKEN, $html);
        $this->assertStringNotContainsString(self::SECRET, $html);
        $this->assertStringNotContainsString(hash('sha256', self::TOKEN), $html);
        $this->assertStringNotContainsString((string) IntegrationClient::first()->getRawOriginal('signing_secret'), $html);
        $this->assertStringContainsString('integrations:client-create', $html);
    }

    // ---------------------------------------------------------------- ánh xạ lý do → team

    public function test_mapping_crud_with_unique_and_branch_rules(): void
    {
        $admin = $this->settingsAdmin();
        $other = Branch::create(['code' => 'D2', 'name' => 'Darcy Q2', 'is_active' => true]);
        $otherTeam = Team::create(['code' => 'B2', 'name' => 'Bar Q2', 'branch_id' => $other->id, 'is_active' => true]);

        $this->actingAs($admin)->post(route('review-settings.mappings.store'), ['branch_id' => $this->branch->id, 'reason_category' => 'food', 'team_id' => $this->kitchenTeam->id])
            ->assertRedirect(route('review-settings.index'))->assertSessionHas('success');
        $mapping = ReviewReasonTeamMapping::firstOrFail();
        $this->assertSame($this->kitchenTeam->id, $mapping->team_id);

        // trùng (branch, reason)
        $this->actingAs($admin)->post(route('review-settings.mappings.store'), ['branch_id' => $this->branch->id, 'reason_category' => 'food', 'team_id' => $this->serviceTeam->id])
            ->assertSessionHasErrors('reason_category');
        // team khác chi nhánh
        $this->actingAs($admin)->post(route('review-settings.mappings.store'), ['branch_id' => $this->branch->id, 'reason_category' => 'drink', 'team_id' => $otherTeam->id])
            ->assertSessionHasErrors('team_id');
        // lý do không được phép
        $this->actingAs($admin)->post(route('review-settings.mappings.store'), ['branch_id' => $this->branch->id, 'reason_category' => 'weather', 'team_id' => $this->serviceTeam->id])
            ->assertSessionHasErrors('reason_category');
        $this->assertSame(1, ReviewReasonTeamMapping::count());

        // sửa (giữ nguyên lý do của chính nó không bị tính trùng)
        $this->actingAs($admin)->put(route('review-settings.mappings.update', $mapping), ['branch_id' => $this->branch->id, 'reason_category' => 'food', 'team_id' => $this->serviceTeam->id])
            ->assertRedirect(route('review-settings.index'))->assertSessionHas('success');
        $this->assertSame($this->serviceTeam->id, $mapping->fresh()->team_id);

        // sửa sang team khác chi nhánh bị từ chối
        $this->actingAs($admin)->put(route('review-settings.mappings.update', $mapping), ['branch_id' => $this->branch->id, 'reason_category' => 'food', 'team_id' => $otherTeam->id])
            ->assertSessionHasErrors('team_id');
        $this->assertSame($this->serviceTeam->id, $mapping->fresh()->team_id);

        // sửa đụng ánh xạ khác
        $second = ReviewReasonTeamMapping::create(['branch_id' => $this->branch->id, 'reason_category' => 'ambience', 'team_id' => $this->serviceTeam->id]);
        $this->actingAs($admin)->put(route('review-settings.mappings.update', $second), ['branch_id' => $this->branch->id, 'reason_category' => 'food', 'team_id' => $this->serviceTeam->id])
            ->assertSessionHasErrors('reason_category');

        // xoá
        $this->actingAs($admin)->delete(route('review-settings.mappings.destroy', $second))
            ->assertRedirect(route('review-settings.index'))->assertSessionHas('success');
        $this->assertDatabaseMissing('review_reason_team_mappings', ['id' => $second->id]);
    }

    public function test_settings_page_lists_mappings_without_create_edit_pages(): void
    {
        $admin = $this->settingsAdmin();
        $this->mapReason('food');

        $this->actingAs($admin)->get(route('review-settings.index'))->assertOk()
            ->assertSee('Bếp Q1')->assertSee('createMappingModal')->assertSee('editMappingModal')->assertSee('deleteMappingModal');
        $this->assertFalse(Route::has('customer-reviews.create'));
        $this->assertFalse(Route::has('customer-reviews.edit'));
        $this->assertFalse(Route::has('review-settings.create'));
    }

    // ---------------------------------------------------------------- violation hệ thống

    private function systemViolation(): Violation
    {
        return Violation::where('name', ReviewIntegrationSeeder::VIOLATIONS['food'])->firstOrFail();
    }

    private function normalViolation(): Violation
    {
        $reg = Regulation::create(['name' => 'Quy chế thường', 'is_active' => true]);

        return Violation::create([
            'name' => 'Đi trễ', 'severity' => 'low', 'regulation_id' => $reg->id,
            'penalty_type' => 'points', 'points_deducted' => 5, 'money_deducted' => 0, 'is_active' => true,
        ]);
    }

    public function test_system_violations_are_hidden_from_manual_penalty_dropdown(): void
    {
        $normal = $this->normalViolation();
        $user = $this->userWith('view-penalties', 'create-penalties');

        $response = $this->actingAs($user)->get(route('penalties.index'))->assertOk();
        $ids = $response->viewData('violations')->pluck('id')->all();

        $this->assertContains($normal->id, $ids);
        $this->assertNotContains($this->systemViolation()->id, $ids);
        $this->assertTrue(Violation::selectableManually()->whereKey($normal->id)->exists());
        $this->assertFalse(Violation::selectableManually()->whereKey($this->systemViolation()->id)->exists());
    }

    public function test_manual_penalty_with_system_violation_is_rejected(): void
    {
        $user = $this->userWith('view-penalties', 'create-penalties');

        $this->actingAs($user)->post(route('penalties.store'), [
            'violation_id' => $this->systemViolation()->id, 'employee_id' => $this->waiter->id, 'points_deducted' => 5,
        ])->assertSessionHasErrors('violation_id');
        $this->assertSame(0, Penalty::count());
    }

    public function test_system_violations_cannot_be_edited_or_disabled_but_normal_ones_can(): void
    {
        $user = $this->userWith('view-violations', 'edit-violations', 'delete-violations', 'create-violations');
        $system = $this->systemViolation();
        $normal = $this->normalViolation();
        $systemRegulationId = $system->regulation_id;

        $this->actingAs($user)->delete(route('violations.destroy', $system))->assertSessionHas('error');
        $this->assertTrue($system->fresh()->is_active);

        $this->actingAs($user)->put(route('violations.update', $system), [
            'name' => 'Đổi tên', 'severity' => 'low', 'regulation_id' => $systemRegulationId, 'penalty_type' => 'points', 'points_deducted' => 1,
        ])->assertSessionHas('error');
        $this->assertSame(ReviewIntegrationSeeder::VIOLATIONS['food'], $system->fresh()->name);

        // không tạo/chuyển vi phạm thường vào quy chế hệ thống
        $this->actingAs($user)->post(route('violations.store'), [
            'name' => 'Lẻn vào', 'severity' => 'low', 'regulation_id' => $systemRegulationId, 'penalty_type' => 'points', 'points_deducted' => 1,
        ])->assertSessionHasErrors('regulation_id');
        $this->actingAs($user)->put(route('violations.update', $normal), [
            'name' => 'Đi trễ', 'severity' => 'low', 'regulation_id' => $systemRegulationId, 'penalty_type' => 'points', 'points_deducted' => 5,
        ])->assertSessionHasErrors('regulation_id');
        $this->assertDatabaseMissing('violations', ['name' => 'Lẻn vào']);

        // vi phạm thường không bị ảnh hưởng
        $this->actingAs($user)->put(route('violations.update', $normal), [
            'name' => 'Đi trễ 2', 'severity' => 'low', 'regulation_id' => $normal->regulation_id, 'penalty_type' => 'points', 'points_deducted' => 6,
        ])->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->assertSame('Đi trễ 2', $normal->fresh()->name);
        $this->actingAs($user)->delete(route('violations.destroy', $normal))->assertSessionHas('success');
        $this->assertFalse($normal->fresh()->is_active);

        $this->actingAs($user)->get(route('violations.index'))->assertOk()->assertSee('Hệ thống');
    }

    public function test_new_rule_settings_are_validated_strictly_and_saved(): void
    {
        $admin = $this->settingsAdmin();
        $good = ['review_bad_points_by_rating' => ['1' => '6', '2' => '4', '3' => '2'], 'review_service_penalty_mode' => 'served_by', 'review_shift_grace_minutes' => '15'];

        foreach ([
            ['review_bad_points_by_rating' => ['1' => '101', '2' => '3', '3' => '1']],
            ['review_bad_points_by_rating' => ['1' => '5', '2' => 'abc', '3' => '1']],
            ['review_bad_points_by_rating' => ['1' => '5', '2' => '3']],
            ['review_service_penalty_mode' => 'nobody'],
            ['review_shift_grace_minutes' => '999'],
            ['review_shift_grace_minutes' => '-1'],
        ] as $bad) {
            $before = $this->reviewSettingRows();
            $this->actingAs($admin)->put(route('review-settings.update'), $this->settingsPayload($bad))->assertSessionHasErrors();
            $this->assertSame($before, $this->reviewSettingRows());
        }

        $this->actingAs($admin)->put(route('review-settings.update'), $this->settingsPayload($good))->assertRedirect(route('review-settings.index'));
        $settings = app(ReviewSettings::class);
        $this->assertSame(4, $settings->badPointsFor(2));
        $this->assertSame('served_by', $settings->get('review_service_penalty_mode'));
        $this->assertSame(15, $settings->int('review_shift_grace_minutes'));
        $this->actingAs($admin)->get(route('review-settings.index'))->assertOk()->assertSee('name="review_bad_points_by_rating[1]"', false);
    }

    public function test_service_reason_can_be_mapped_to_a_team(): void
    {
        $admin = $this->settingsAdmin();

        $this->actingAs($admin)->post(route('review-settings.mappings.store'), ['branch_id' => $this->branch->id, 'reason_category' => 'service', 'team_id' => $this->serviceTeam->id])
            ->assertSessionHasNoErrors();
        $this->assertSame(1, ReviewReasonTeamMapping::where('reason_category', 'service')->count());
    }
}
