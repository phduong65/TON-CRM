<?php

namespace Tests\Feature;

use App\Models\Notification;
use App\Models\User;
use App\Services\Hr\Inbox\HrInboxContext;
use App\Services\Hr\Inbox\HrInboxService;
use App\Services\Hr\Inbox\Providers\AbstractProvider;
use Illuminate\Support\Facades\Artisan;
use Spatie\Permission\Models\Permission;
use Tests\Unit\HrInbox\InboxTestCase;

/** Provider giả đòi quyền 'view-recruitment' — mô phỏng provider tuyển dụng lộ tên ứng viên. */
class GatedFakeProvider extends AbstractProvider
{
    protected string $type = 'fake_gated';

    protected string $label = 'Giả có quyền';

    protected string $category = 'recruitment';

    public function requiredPermission(): ?string
    {
        return 'view-recruitment';
    }

    public function collect(HrInboxContext $ctx): iterable
    {
        return [$this->task('fake:1', 'urgent', 'Ứng viên Bí Mật chờ duyệt', 'mô tả', 'cơ sở')];
    }
}

class HrInboxPermissionGatingTest extends InboxTestCase
{
    private User $noPerm;

    private User $withPerm;

    protected function setUp(): void
    {
        parent::setUp();
        config(['hr-inbox.providers' => array_merge(config('hr-inbox.providers'), [GatedFakeProvider::class])]);

        Permission::firstOrCreate(['name' => 'view-recruitment', 'guard_name' => 'web']);
        $this->withPerm = $this->userWith(['view-hr-inbox', 'manage-hr-all-branches', 'view-recruitment']);
        $this->noPerm = $this->userWith(['view-hr-inbox', 'manage-hr-all-branches']);
    }

    private function userWith(array $permissions): User
    {
        $user = User::factory()->create();
        $user->givePermissionTo($permissions);
        $this->grantHrAccess($user);

        return $user;
    }

    public function test_provider_is_skipped_for_user_without_required_permission(): void
    {
        $this->assertSame([], (new HrInboxService)->allTasks($this->noPerm)->pluck('key')->all());
        $this->assertSame(['fake:1'], (new HrInboxService)->allTasks($this->withPerm)->pluck('key')->all());
    }

    public function test_inbox_page_hides_gated_task_from_user_without_permission(): void
    {
        $this->actingAs($this->noPerm)->get(route('hr-inbox.index'))->assertOk()->assertDontSee('Ứng viên Bí Mật');
        $this->actingAs($this->withPerm)->get(route('hr-inbox.index'))->assertOk()->assertSee('Ứng viên Bí Mật');
    }

    public function test_digest_does_not_leak_to_same_scope_user_without_permission_when_permitted_user_is_first(): void
    {
        $this->assertLessThan($this->noPerm->id, $this->withPerm->id);

        Artisan::call('hr:inbox-notify');

        $this->assertSame(1, Notification::where('user_id', $this->withPerm->id)->where('type', 'hr_inbox')->count());
        $this->assertSame(0, Notification::where('user_id', $this->noPerm->id)->where('type', 'hr_inbox')->count());
    }

    public function test_digest_does_not_leak_when_user_without_permission_is_processed_first(): void
    {
        $later = $this->userWith(['view-hr-inbox', 'manage-hr-all-branches', 'view-recruitment']);
        $earlier = $this->noPerm; // id nhỏ hơn $later: được xử lý trước, cùng phạm vi 'all'

        Artisan::call('hr:inbox-notify');

        $this->assertSame(0, Notification::where('user_id', $earlier->id)->where('type', 'hr_inbox')->count());
        $this->assertSame(1, Notification::where('user_id', $later->id)->where('type', 'hr_inbox')->count());
    }

    public function test_providers_skips_classes_that_do_not_exist(): void
    {
        config(['hr-inbox.providers' => ['App\\Nope\\Missing', GatedFakeProvider::class]]);

        $this->assertSame(['fake_gated'], array_keys((new HrInboxService)->providers()));
    }

    public function test_new_key_prefixes_are_registered(): void
    {
        $expected = [
            'cand_pending', 'offer_overdue', 'hire_unconverted', 'req_overdue', 'req_wording',
            'cand_retention', 'portal_policy', 'course_overdue', 'quiz_grading',
        ];
        foreach ($expected as $prefix) {
            $this->assertArrayHasKey($prefix, HrInboxService::KEY_PREFIXES);
        }
    }

    public function test_config_registers_new_providers_and_categories(): void
    {
        foreach (['CandidatePendingReviewProvider', 'OfferReplyOverdueProvider', 'AcceptedNotConvertedProvider', 'RequisitionOverdueProvider',
            'RequisitionWordingReviewProvider', 'CandidateRetentionProvider', 'PortalWithoutPolicyProvider',
            'MandatoryCourseOverdueProvider', 'QuizPendingGradingProvider'] as $name) {
            $this->assertContains('App\\Services\\Hr\\Inbox\\Providers\\'.$name, config('hr-inbox.providers'));
        }
        $this->assertSame('Tuyển dụng', config('hr-inbox.categories.recruitment'));
        $this->assertSame('Đào tạo', config('hr-inbox.categories.learning'));
        foreach (['job-requisitions.index', 'candidates.index', 'learning-tracking.index'] as $r) {
            $this->assertArrayHasKey($r, config('hr-inbox.recurring_routes'));
        }
    }
}
