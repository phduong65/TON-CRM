<?php

namespace Tests\Feature\Reviews;

use App\Models\Branch;
use App\Models\CustomerReview;
use App\Models\Penalty;
use App\Models\Regulation;
use App\Models\ReviewReasonTeamMapping;
use App\Models\Team;
use App\Models\User;
use App\Models\Violation;
use App\Services\GoogleSheetsService;
use Database\Seeders\ReviewIntegrationSeeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/** Phạm vi theo chi nhánh + các lỗi nhỏ của Reviewer P6 (cờ is_system, retry assign, XSS, mapping...). */
class CustomerReviewsScopeAndHardeningTest extends ReviewTestCase
{
    private Branch $branchB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->branchB = Branch::create(['code' => 'D2', 'name' => 'Darcy Q2', 'is_active' => true]);
    }

    private function user(array $permissions, ?Branch $branch = null, bool $withEmployee = true): User
    {
        $user = User::factory()->create();
        foreach ($permissions as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
            $user->givePermissionTo($p);
        }
        if ($withEmployee) {
            $this->makeEmployee('U' . $user->id, 'User ' . $user->id, null, $branch ?? $this->branch)->update(['user_id' => $user->id]);
        }
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        return $user;
    }

    private function review(?Branch $branch, array $over = []): CustomerReview
    {
        return CustomerReview::factory()->create(array_merge(['branch_id' => $branch?->id], $over));
    }

    // ------------------------------------------------------------ phạm vi chi nhánh

    public function test_manager_sees_only_own_branch_reviews_and_scoped_counts(): void
    {
        $a = $this->review($this->branch, ['status' => 'unassigned']);
        $b = $this->review($this->branchB, ['status' => 'unassigned']);
        $null = $this->review(null, ['status' => 'unassigned']);
        $manager = $this->user(['view-customer-reviews', 'manage-customer-reviews'], $this->branch);

        $response = $this->actingAs($manager)->get(route('customer-reviews.index'))->assertOk();
        $this->assertSame([$a->id], $response->viewData('reviews')->pluck('id')->all());
        $this->assertSame(1, $response->viewData('unassignedCount'));
        $this->assertSame([$this->branch->id], $response->viewData('branches')->pluck('id')->all());
        $response->assertDontSee('Darcy Q2');

        // lọc thử sang chi nhánh khác vẫn không lộ review
        $this->actingAs($manager)->get(route('customer-reviews.index', ['branch_id' => $this->branchB->id]))
            ->assertOk()->assertViewHas('reviews', fn ($r) => $r->count() === 0);
        $this->assertNotNull($b->id.$null->id);
    }

    public function test_other_branch_review_is_denied_for_show_void_and_assign_without_changes(): void
    {
        $foreign = $this->review($this->branchB, ['status' => 'unassigned']);
        $manager = $this->user(['view-customer-reviews', 'manage-customer-reviews'], $this->branch);
        $theirs = $this->makeEmployee('NV0990', 'Người CN B', null, $this->branchB);

        $this->actingAs($manager)->get(route('customer-reviews.show', $foreign))->assertForbidden();
        $this->actingAs($manager)->post(route('customer-reviews.void', $foreign), ['reason' => 'thử xoá chéo'])->assertForbidden();
        $this->actingAs($manager)->post(route('customer-reviews.assign', $foreign), ['employee_ids' => [$theirs->id]])->assertForbidden();

        $foreign->refresh();
        $this->assertSame('unassigned', $foreign->status);
        $this->assertNull($foreign->voided_at);
        $this->assertSame(0, Penalty::count());
    }

    public function test_all_branch_users_see_everything_including_null_branch(): void
    {
        $a = $this->review($this->branch);
        $b = $this->review($this->branchB);
        $null = $this->review(null);
        $director = $this->user(['view-customer-reviews', 'view-all-branch-customer-reviews'], $this->branch);
        $noEmployee = $this->user(['view-customer-reviews', 'view-all-branch-customer-reviews'], null, false);

        foreach ([$director, $noEmployee] as $u) {
            $response = $this->actingAs($u)->get(route('customer-reviews.index'))->assertOk();
            $this->assertEqualsCanonicalizing([$a->id, $b->id, $null->id], $response->viewData('reviews')->pluck('id')->all());
            $this->assertCount(2, $response->viewData('branches')->filter(fn ($br) => in_array($br->id, [$this->branch->id, $this->branchB->id], true)));
            $this->actingAs($u)->get(route('customer-reviews.show', $null))->assertOk();
        }
    }

    public function test_null_branch_review_is_hidden_from_branch_scoped_user(): void
    {
        $null = $this->review(null);
        $manager = $this->user(['view-customer-reviews', 'manage-customer-reviews'], $this->branch);

        $this->actingAs($manager)->get(route('customer-reviews.show', $null))->assertForbidden();
        $this->actingAs($manager)->post(route('customer-reviews.void', $null), ['reason' => 'không có quyền'])->assertForbidden();
        $this->assertNotSame('voided', $null->fresh()->status);
    }

    public function test_user_without_employee_sees_nothing_and_gets_no_500(): void
    {
        $r = $this->review($this->branch, ['status' => 'unassigned']);
        $loner = $this->user(['view-customer-reviews', 'manage-customer-reviews'], null, false);

        $response = $this->actingAs($loner)->get(route('customer-reviews.index'))->assertOk();
        $this->assertCount(0, $response->viewData('reviews'));
        $this->assertSame(0, $response->viewData('unassignedCount'));
        $this->assertCount(0, $response->viewData('branches'));
        $this->actingAs($loner)->get(route('customer-reviews.show', $r))->assertForbidden();
    }

    public function test_review_settings_are_not_branch_scoped(): void
    {
        $admin = $this->user(['manage-review-settings'], $this->branchB);
        $this->mapReason('food');

        $this->actingAs($admin)->get(route('review-settings.index'))->assertOk()->assertSee('Bếp Q1')->assertSee('Darcy Q1');
    }

    public function test_all_branch_permission_is_seeded_for_admin_and_director_only(): void
    {
        foreach (['admin', 'director', 'manager', 'hr'] as $r) {
            Role::firstOrCreate(['name' => $r, 'guard_name' => 'web']);
        }
        (new ReviewIntegrationSeeder())->run();
        (new ReviewIntegrationSeeder())->run(); // idempotent
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        $perm = 'view-all-branch-customer-reviews';
        $this->assertTrue(Role::findByName('admin')->hasPermissionTo($perm));
        $this->assertTrue(Role::findByName('director')->hasPermissionTo($perm));
        $this->assertFalse(Role::findByName('manager')->hasPermissionTo($perm));
        $this->assertFalse(Role::findByName('hr')->hasPermissionTo($perm));
        $this->assertSame(1, Permission::where('name', $perm)->count());
    }

    // ------------------------------------------------------------ B1 + B2: violation hệ thống

    private function systemViolation(): Violation
    {
        return Violation::where('name', ReviewIntegrationSeeder::VIOLATIONS['food'])->firstOrFail();
    }

    private function plainViolation(?int $regulationId = null): Violation
    {
        return Violation::create([
            'name' => 'Vi phạm thường ' . uniqid(), 'severity' => 'low', 'regulation_id' => $regulationId,
            'penalty_type' => 'points', 'points_deducted' => 5, 'money_deducted' => 0, 'is_active' => true,
        ]);
    }

    private function pendingPenalty(Violation $violation): Penalty
    {
        return Penalty::create([
            'code' => 'PNL-TEST-0001', 'created_by' => $this->admin->id, 'employee_id' => $this->waiter->id,
            'violation_id' => $violation->id, 'description' => 'gốc', 'status' => 'pending',
            'total_points_deducted' => 5, 'total_money_deducted' => 0,
        ]);
    }

    public function test_seeded_system_flags_are_set_on_regulation_and_violations(): void
    {
        $this->assertTrue((bool) Regulation::where('name', ReviewIntegrationSeeder::REGULATION_NAME)->value('is_system'));
        $this->assertSame(count(ReviewIntegrationSeeder::VIOLATIONS), Violation::where('is_system', true)->count());
        $this->assertSame(0, Violation::selectableManually()->where('is_system', true)->count());
    }

    public function test_editing_pending_penalty_cannot_attach_system_violation_but_keeps_existing_one(): void
    {
        $user = $this->user(['view-penalties', 'create-penalties']);
        $normal = $this->plainViolation();
        $penalty = $this->pendingPenalty($normal);
        $payload = ['employee_id' => $this->waiter->id, 'points_deducted' => 5, 'description' => 'đã sửa'];

        $this->actingAs($user)->put(route('penalties.update', $penalty), $payload + ['violation_id' => $this->systemViolation()->id])
            ->assertSessionHasErrors('violation_id');
        $this->assertSame($normal->id, $penalty->fresh()->violation_id);

        // phiếu tự động/pending đã mang sẵn vi phạm hệ thống: sửa trường khác vẫn được, giữ nguyên vi phạm
        $autoPenalty = Penalty::create([
            'code' => 'PNL-TEST-0002', 'created_by' => $this->admin->id, 'employee_id' => $this->waiter->id,
            'violation_id' => $this->systemViolation()->id, 'description' => 'gốc', 'status' => 'pending',
            'total_points_deducted' => 5, 'total_money_deducted' => 0,
        ]);
        $this->actingAs($user)->put(route('penalties.update', $autoPenalty), $payload + ['violation_id' => $this->systemViolation()->id])
            ->assertSessionHasNoErrors();
        $this->assertSame('đã sửa', $autoPenalty->fresh()->description);

        // vi phạm thường (kể cả regulation_id NULL) chọn được
        $this->actingAs($user)->put(route('penalties.update', $penalty), $payload + ['violation_id' => $this->plainViolation()->id])
            ->assertSessionHasNoErrors();
    }

    public function test_null_regulation_violation_is_still_selectable_manually(): void
    {
        $user = $this->user(['view-penalties', 'create-penalties']);
        $nullReg = $this->plainViolation(null);

        $ids = $this->actingAs($user)->get(route('penalties.index'))->assertOk()->viewData('violations')->pluck('id')->all();
        $this->assertContains($nullReg->id, $ids);
        $this->assertNotContains($this->systemViolation()->id, $ids);
        $this->assertTrue(Violation::selectableManually()->whereKey($nullReg->id)->exists());
    }

    public function test_system_regulation_cannot_be_renamed_deactivated_or_bulk_deleted(): void
    {
        $user = $this->user(['view-regulations', 'edit-regulations', 'delete-regulations', 'delete-violations']);
        $regulation = Regulation::where('is_system', true)->firstOrFail();

        $this->actingAs($user)->put(route('regulations.update', $regulation), ['name' => 'Tên mới', 'is_active' => 1])->assertSessionHas('error');
        $this->actingAs($user)->delete(route('regulations.destroy', $regulation))->assertSessionHas('error');
        $regulation->refresh();
        $this->assertSame(ReviewIntegrationSeeder::REGULATION_NAME, $regulation->name);
        $this->assertTrue($regulation->is_active);

        // xoá hàng loạt (dùng chung destroy) cũng bị chặn
        $violation = $this->systemViolation();
        $this->actingAs($user)->post(route('bulk-delete', 'violations'), ['ids' => [$violation->id]])->assertSessionHas('error');
        $this->actingAs($user)->post(route('bulk-delete', 'regulations'), ['ids' => [$regulation->id]])->assertSessionHas('error');
        $this->assertTrue($violation->fresh()->is_active);
        $this->assertTrue($regulation->fresh()->is_active);

        // quy chế thường vẫn sửa được
        $normal = Regulation::create(['name' => 'Quy chế X', 'is_active' => true]);
        $this->actingAs($user)->put(route('regulations.update', $normal), ['name' => 'Quy chế Y', 'is_active' => 1])->assertSessionHas('success');
        $this->assertSame('Quy chế Y', $normal->fresh()->name);
    }

    public function test_google_sheets_import_skips_system_rows_and_still_imports_normal_ones(): void
    {
        $system = $this->systemViolation();
        $regulation = Regulation::where('is_system', true)->firstOrFail();
        $normalReg = Regulation::create(['name' => 'Quy chế thường', 'is_active' => true]);
        $normal = $this->plainViolation($normalReg->id);

        $service = $this->getMockBuilder(GoogleSheetsService::class)->disableOriginalConstructor()->onlyMethods(['readTabData'])->getMock();
        $service->method('readTabData')->willReturnCallback(function (string $tab) use ($system, $regulation, $normalReg, $normal) {
            if (str_contains(strtolower($tab), 'quy')) { // tab quy chế
                return [
                    [$regulation->id, 'Bị đổi tên', '', '', 'Hoạt động'],
                    [$normalReg->id, 'Quy chế thường đổi', '', '', 'Hoạt động'],
                ];
            }

            return [
                [$system->id, 'Ghi đè hệ thống', '', 'Nhẹ', '', 'Trừ điểm', 1, 0, 'Ngừng'],
                [null, 'Lén vào quy chế hệ thống', '', 'Nhẹ', $regulation->id . ' - ' . ReviewIntegrationSeeder::REGULATION_NAME, 'Trừ điểm', 1, 0, 'Hoạt động'],
                [$normal->id, 'Thường đổi tên', '', 'Nhẹ', $normalReg->id . ' - Quy chế thường', 'Trừ điểm', 7, 0, 'Hoạt động'],
            ];
        });

        $service->importRegulations();
        $service->importViolations();

        $this->assertSame(ReviewIntegrationSeeder::REGULATION_NAME, $regulation->fresh()->name);
        $this->assertSame(ReviewIntegrationSeeder::VIOLATIONS['food'], $system->fresh()->name);
        $this->assertTrue($system->fresh()->is_active);
        $this->assertDatabaseMissing('violations', ['name' => 'Lén vào quy chế hệ thống']);
        $this->assertSame('Thường đổi tên', $normal->fresh()->name);
        $this->assertSame(7, $normal->fresh()->points_deducted);
    }

    public function test_seeder_backfills_flag_on_a_renamed_regulation_without_duplicating(): void
    {
        $regulation = Regulation::where('is_system', true)->firstOrFail();
        $regulation->forceFill(['name' => 'Đã bị đổi tên', 'is_system' => false])->save();
        Violation::query()->update(['is_system' => false]);
        $count = Regulation::count();

        (new ReviewIntegrationSeeder())->run();

        $this->assertSame($count, Regulation::count());
        $this->assertTrue($regulation->fresh()->is_system);
        $this->assertSame(count(ReviewIntegrationSeeder::VIOLATIONS), Violation::where('is_system', true)->count());
    }

    // ------------------------------------------------------------ B3, B4, B5, B6: gán

    private function unassignedBad(): CustomerReview
    {
        $response = $this->signedPost($this->payload(['served_by' => []]))->assertOk();

        return CustomerReview::where('reference_code', $response->json('reference'))->firstOrFail();
    }

    public function test_second_assigner_sees_error_outside_the_modal(): void
    {
        $review = $this->unassignedBad();
        $first = $this->user(['view-customer-reviews', 'manage-customer-reviews']);
        $second = $this->user(['view-customer-reviews', 'manage-customer-reviews']);

        $this->actingAs($first)->post(route('customer-reviews.assign', $review), ['employee_ids' => [$this->waiter->id]])->assertSessionHas('success');
        $this->actingAs($second)->post(route('customer-reviews.assign', $review), ['employee_ids' => [$this->cook->id]])
            ->assertSessionHas('error');
        $this->assertSame(1, Penalty::count());
    }

    public function test_assign_retries_on_penalty_code_collision_and_leaves_clean_data(): void
    {
        $review = $this->unassignedBad();
        $manager = $this->user(['view-customer-reviews', 'manage-customer-reviews']);
        $fired = false;
        $adminId = $this->admin->id;
        $waiterId = $this->waiter->id;
        $violationId = $this->systemViolation()->id;

        DB::beforeExecuting(function (string $query, array $bindings) use (&$fired, $adminId, $waiterId, $violationId) {
            if ($fired || ! str_starts_with(strtolower($query), 'insert into "penalties"')) {
                return;
            }
            $fired = true; // một lần: chèn sẵn phiếu cùng mã ngay trước INSERT của service → đụng unique
            $code = collect($bindings)->first(fn ($b) => is_string($b) && str_starts_with($b, 'PNL-'));
            Penalty::create([
                'code' => $code, 'created_by' => $adminId, 'employee_id' => $waiterId, 'violation_id' => $violationId,
                'description' => 'đối thủ', 'status' => 'pending', 'total_points_deducted' => 0, 'total_money_deducted' => 0,
            ]);
        });

        $this->actingAs($manager)->post(route('customer-reviews.assign', $review), ['employee_ids' => [$this->waiter->id]])
            ->assertSessionHas('success')->assertSessionHasNoErrors();

        $this->assertTrue($fired);
        $review->refresh();
        $this->assertSame('scored', $review->status);
        $this->assertSame(-10, $review->points_total);
        $this->assertSame(90, $this->monthly($this->waiter)->final_score);
        $this->assertSame(1, $review->effects()->count());
        $this->assertSame(10, (int) DB::table('customer_review_daily_usages')->where('employee_id', $this->waiter->id)->where('kind', 'penalty')->value('used_points'));
        $this->assertSame(1, Penalty::where('description', 'like', '[Tự động - Review khách]%')->count());
    }

    public function test_assign_is_hidden_and_rejected_for_no_scan_review_without_points(): void
    {
        $manager = $this->user(['view-customer-reviews', 'manage-customer-reviews']);
        $review = $this->review($this->branch, ['status' => 'unassigned', 'sentiment' => 'no_scan', 'rating' => null, 'source' => 'no_scan']);

        $this->actingAs($manager)->get(route('customer-reviews.show', $review))->assertOk()->assertDontSee('assignReviewModal');
        $this->actingAs($manager)->post(route('customer-reviews.assign', $review), ['employee_ids' => [$this->waiter->id]])->assertSessionHasErrors('employee_ids');
        $this->assertSame(0, Penalty::count());

        // bật điểm no_scan thì hiện lại
        $this->setting('review_no_scan_mode', 'served_by');
        $this->setting('review_no_scan_points', 5);
        $this->actingAs($manager)->get(route('customer-reviews.show', $review))->assertOk()->assertSee('assignReviewModal');
    }

    public function test_assign_modal_keeps_selected_employees_after_validation_error(): void
    {
        $review = $this->unassignedBad();
        $manager = $this->user(['view-customer-reviews', 'manage-customer-reviews']);

        $response = $this->actingAs($manager)->from(route('customer-reviews.show', $review))->followingRedirects()
            ->post(route('customer-reviews.assign', $review), ['_modal' => 'assignReviewModal', 'employee_ids' => [$this->waiter->id, 999999]]);

        $response->assertOk()->assertSee('Phục Vụ A (NV0123)', false);
        $this->assertSame('unassigned', $review->fresh()->status);
    }

    // ------------------------------------------------------------ B8: mapping

    public function test_mapping_rejects_inactive_or_deleted_branch_and_team(): void
    {
        $admin = $this->user(['manage-review-settings']);
        $inactiveTeam = Team::create(['code' => 'XT', 'name' => 'Team tắt', 'branch_id' => $this->branch->id, 'is_active' => false]);
        $deletedBranch = Branch::create(['code' => 'D3', 'name' => 'Đã xoá', 'is_active' => true]);
        $teamOfDeleted = Team::create(['code' => 'T3', 'name' => 'Team CN xoá', 'branch_id' => $deletedBranch->id, 'is_active' => true]);
        $deletedBranch->delete();

        $this->actingAs($admin)->post(route('review-settings.mappings.store'), ['branch_id' => $this->branch->id, 'reason_category' => 'food', 'team_id' => $inactiveTeam->id])
            ->assertSessionHasErrors('team_id');
        $this->actingAs($admin)->post(route('review-settings.mappings.store'), ['branch_id' => $deletedBranch->id, 'reason_category' => 'food', 'team_id' => $teamOfDeleted->id])
            ->assertSessionHasErrors('branch_id');
        $this->assertSame(0, ReviewReasonTeamMapping::count());
    }

    public function test_mapping_unique_race_is_reported_not_500(): void
    {
        $admin = $this->user(['manage-review-settings']);
        $branchId = $this->branch->id;
        $teamId = $this->serviceTeam->id;
        $fired = false;

        DB::beforeExecuting(function (string $query) use (&$fired, $branchId, $teamId) {
            if ($fired || ! str_starts_with(strtolower($query), 'insert into "review_reason_team_mappings"')) {
                return;
            }
            $fired = true; // request song song đã chèn trước → INSERT của ta đụng unique
            DB::table('review_reason_team_mappings')->insert(['branch_id' => $branchId, 'reason_category' => 'food', 'team_id' => $teamId, 'created_at' => now(), 'updated_at' => now()]);
        });

        $this->actingAs($admin)->post(route('review-settings.mappings.store'), ['branch_id' => $branchId, 'reason_category' => 'food', 'team_id' => $this->kitchenTeam->id])
            ->assertSessionHasErrors('reason_category');
        $this->assertTrue($fired);
        $this->assertSame(1, ReviewReasonTeamMapping::count());
    }

    public function test_mapping_changes_are_written_to_activity_log(): void
    {
        $admin = $this->user(['manage-review-settings']);

        $this->actingAs($admin)->post(route('review-settings.mappings.store'), ['branch_id' => $this->branch->id, 'reason_category' => 'food', 'team_id' => $this->kitchenTeam->id]);
        $mapping = ReviewReasonTeamMapping::firstOrFail();
        $this->actingAs($admin)->put(route('review-settings.mappings.update', $mapping), ['branch_id' => $this->branch->id, 'reason_category' => 'food', 'team_id' => $this->serviceTeam->id]);
        $this->actingAs($admin)->delete(route('review-settings.mappings.destroy', $mapping));

        foreach (['Thêm ánh xạ lý do → team (đánh giá khách)', 'Sửa ánh xạ lý do → team (đánh giá khách)', 'Xoá ánh xạ lý do → team (đánh giá khách)'] as $description) {
            $this->assertDatabaseHas('activity_log', ['log_name' => 'customer_review', 'description' => $description, 'causer_id' => $admin->id]);
        }
    }

    // ------------------------------------------------------------ B9 + B10: XSS

    public function test_employee_names_are_json_escaped_in_combobox_data(): void
    {
        $evil = '<img src=x onerror=alert(1)>';
        $this->makeEmployee('NV6666', $evil);
        $viewer = $this->user(['view-customer-reviews', 'view-all-branch-customer-reviews']);

        $html = $this->actingAs($viewer)->get(route('customer-reviews.index'))->assertOk()->getContent();

        $this->assertStringNotContainsString($evil, $html);
        $this->assertStringContainsString('\u003Cimg src=x onerror=alert(1)\u003E', $html);
        // component không còn gán nhãn vào innerHTML
        $this->assertStringNotContainsString('safeLabel', $html);
        $this->assertStringContainsString('btn.textContent = e.label', $html);
    }

    public function test_customer_comment_and_tags_are_escaped_on_show_page(): void
    {
        $review = $this->review($this->branch, [
            'comment' => '<script>alert(1)</script>', 'issue_tags' => ['<b>x</b>'],
            'served_by_raw' => [['employee_code' => '<i>NV</i>', 'role' => '<u>r</u>']],
        ]);
        $viewer = $this->user(['view-customer-reviews']);

        $html = $this->actingAs($viewer)->get(route('customer-reviews.show', $review))->assertOk()->getContent();

        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
        $this->assertStringNotContainsString('<b>x</b>', $html);
        $this->assertStringNotContainsString('<i>NV</i>', $html);
    }
}
