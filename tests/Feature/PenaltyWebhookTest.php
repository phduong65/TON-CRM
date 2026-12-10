<?php

namespace Tests\Feature;

use App\Jobs\SendPenaltyWebhook;
use App\Models\AttendanceImportRule;
use App\Models\AttendanceLog;
use App\Models\Branch;
use App\Models\CustomerReview;
use App\Models\CustomerReviewEffect;
use App\Models\Employee;
use App\Models\EmployeeScore;
use App\Models\Penalty;
use App\Models\PenaltyMember;
use App\Models\Setting;
use App\Models\Team;
use App\Models\User;
use App\Models\Violation;
use App\Services\AttendanceAutoPenaltyService;
use App\Services\Integrations\PenaltyWebhookNotifier;
use App\Services\Reviews\ReviewSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Ramsey\Uuid\Uuid;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** Phiếu phạt P-CRM có hiệu lực (approved) -> webhook n8n/Zalo. Loại trừ phiếu của tích hợp đánh giá khách. */
class PenaltyWebhookTest extends TestCase
{
    use RefreshDatabase;

    private const URL = 'https://n8n.example.test/webhook/penalty';
    private const SECRET = 'test-secret';

    private User $approver;
    private Employee $employee;
    private Violation $violation;
    private Branch $branch;
    private Team $team;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['default_score_per_month' => 100, 'greenzone_min' => 90, 'yellowzone_min' => 80, 'orangezone_min' => 70] as $k => $v) {
            Setting::create(['key' => $k, 'value' => $v]);
        }
        app()[PermissionRegistrar::class]->forgetCachedPermissions();
        Role::firstOrCreate(['name' => 'manager'])->givePermissionTo(Permission::firstOrCreate(['name' => 'approve-penalties']));
        $this->approver = User::factory()->create();
        $this->approver->assignRole('manager');

        $this->branch = Branch::create(['code' => 'D1', 'name' => 'Darcy Q1', 'status' => 'active']);
        $this->team = Team::create(['code' => 'BAR', 'name' => 'Bar', 'branch_id' => $this->branch->id, 'is_active' => true]);
        $this->employee = Employee::create(['code' => 'EMP-001', 'name' => 'Nguyễn Văn A', 'branch_id' => $this->branch->id, 'team_id' => $this->team->id, 'is_active' => true]);
        $this->violation = Violation::create(['name' => 'Đi trễ', 'penalty_type' => 'both', 'points_deducted' => 20, 'money_deducted' => 50000, 'is_active' => true]);

        config(['app.url' => 'https://hr.toncapital.net', 'services.pcrm_penalty_webhook.url' => self::URL, 'services.pcrm_penalty_webhook.secret' => self::SECRET]);
    }

    private function pending(int $points = 20, ?string $description = 'Quên đồng phục'): Penalty
    {
        return Penalty::create([
            'code' => Penalty::nextCode(), 'employee_id' => $this->employee->id, 'violation_id' => $this->violation->id,
            'status' => 'pending', 'total_points_deducted' => $points, 'total_money_deducted' => 50000,
            'description' => $description, 'created_by' => $this->approver->id,
        ]);
    }

    public function test_approving_a_manual_penalty_dispatches_one_job_with_correct_payload_and_signature(): void
    {
        Http::fake(['*' => Http::response(['ok' => true], 200)]);
        $penalty = $this->pending();

        $this->actingAs($this->approver)->post(route('penalties.approve', $penalty))->assertSessionHasNoErrors();

        Http::assertSentCount(1);
        Http::assertSent(function ($request) use ($penalty) {
            $body = $request->body();
            $payload = json_decode($body, true);
            $expectedSig = hash_hmac('sha256', $request->header('X-Pcrm-Timestamp')[0] . '.' . $body, self::SECRET);

            return $request->url() === self::URL
                && $request->header('X-Pcrm-Signature')[0] === $expectedSig
                && $request->header('X-Pcrm-Event-Id')[0] === PenaltyWebhookNotifier::eventId($penalty->id)
                && $payload['event_id'] === PenaltyWebhookNotifier::eventId($penalty->id)
                && $payload['event_type'] === 'penalty.applied'
                && $payload['schema_version'] === 1
                && $payload['penalty']['code'] === $penalty->code
                && $payload['penalty']['source'] === 'manual'
                && $payload['penalty']['type'] === 'individual'
                && $payload['penalty']['violation_name'] === 'Đi trễ'
                && $payload['penalty']['points_each'] === 20
                && (float) $payload['penalty']['money'] === 50000.0
                && $payload['penalty']['note'] === 'Quên đồng phục'
                && $payload['penalty']['complaint_url'] === 'https://hr.toncapital.net/appeals'
                && $payload['branch'] === ['code' => 'D1', 'name' => 'Darcy Q1']
                && $payload['members'] === [['employee_code' => 'EMP-001', 'employee_name' => 'Nguyễn Văn A', 'team_name' => 'Bar', 'points' => 20]];
        });
    }

    public function test_note_is_truncated_to_120_chars_and_members_are_listed(): void
    {
        Http::fake(['*' => Http::response([], 200)]);
        $other = Employee::create(['code' => 'EMP-002', 'name' => 'Trần B', 'branch_id' => $this->branch->id, 'team_id' => $this->team->id, 'is_active' => true]);
        $penalty = $this->pending(10, str_repeat('x', 300));
        PenaltyMember::create(['penalty_id' => $penalty->id, 'employee_id' => $other->id, 'points_deducted' => 5, 'money_deducted' => 0]);

        $this->actingAs($this->approver)->post(route('penalties.approve', $penalty));

        Http::assertSent(function ($request) {
            $p = json_decode($request->body(), true);

            return mb_strlen($p['penalty']['note']) === 120
                && $p['penalty']['type'] === 'responsible'
                && count($p['members']) === 2
                && $p['members'][1]['employee_code'] === 'EMP-002' && $p['members'][1]['points'] === 5;
        });
    }

    public function test_bulk_approve_sends_once_per_penalty_and_second_call_sends_nothing(): void
    {
        // Bus::fake: callback "after response" của app test được tích luỹ giữa các request nên đếm job thay vì HTTP.
        Bus::fake();
        $a = $this->pending(10);
        $b = $this->pending(5);
        $ids = [$a->id, $b->id];

        $this->actingAs($this->approver)->post(route('penalties.bulk-approve'), ['ids' => $ids]);
        Bus::assertDispatchedAfterResponseTimes(SendPenaltyWebhook::class, 2);

        $this->actingAs($this->approver)->post(route('penalties.bulk-approve'), ['ids' => $ids]);
        Bus::assertDispatchedAfterResponseTimes(SendPenaltyWebhook::class, 2);
    }

    public function test_second_single_approve_does_not_resend(): void
    {
        Bus::fake();
        $penalty = $this->pending();

        $this->actingAs($this->approver)->post(route('penalties.approve', $penalty));
        $this->actingAs($this->approver)->post(route('penalties.approve', $penalty))->assertStatus(403);

        Bus::assertDispatchedAfterResponseTimes(SendPenaltyWebhook::class, 1);
    }

    public function test_pending_and_rejected_penalties_send_nothing(): void
    {
        Http::fake();
        Bus::fake();
        $penalty = $this->pending();
        $this->assertSame('pending', $penalty->fresh()->status);

        $penalty->update(['status' => 'rejected', 'rejected_reason' => 'x']);

        Http::assertNothingSent();
        Bus::assertNotDispatched(SendPenaltyWebhook::class);
        Bus::assertNotDispatchedAfterResponse(SendPenaltyWebhook::class);
    }

    public function test_empty_url_disables_everything(): void
    {
        config(['services.pcrm_penalty_webhook.url' => '']);
        Bus::fake();
        Http::fake();
        $penalty = $this->pending();

        $this->actingAs($this->approver)->post(route('penalties.approve', $penalty))->assertSessionHasNoErrors();

        Bus::assertNotDispatched(SendPenaltyWebhook::class);
        Http::assertNothingSent();
        $this->assertSame('approved', $penalty->fresh()->status);
    }

    public function test_dispatches_exactly_one_job_per_penalty(): void
    {
        Bus::fake();
        $penalty = $this->pending();

        $this->actingAs($this->approver)->post(route('penalties.approve', $penalty));

        Bus::assertDispatchedAfterResponseTimes(SendPenaltyWebhook::class, 1);
        Bus::assertDispatchedAfterResponse(SendPenaltyWebhook::class, fn ($job) => $job->penaltyId === $penalty->id);
    }

    public function test_http_500_does_not_break_approval(): void
    {
        Http::fake(['*' => Http::response('boom', 500)]);
        $penalty = $this->pending();

        $this->actingAs($this->approver)->post(route('penalties.approve', $penalty))->assertSessionHasNoErrors();

        $this->assertSame('approved', $penalty->fresh()->status);
        $this->assertEquals(-20, (int) EmployeeScore::where('employee_id', $this->employee->id)->sum('points'));
    }

    public function test_connection_exception_does_not_break_approval(): void
    {
        Http::fake(fn () => throw new ConnectionException('down'));
        $penalty = $this->pending();

        $this->actingAs($this->approver)->post(route('penalties.approve', $penalty))->assertSessionHasNoErrors();

        $this->assertSame('approved', $penalty->fresh()->status);
    }

    public function test_auto_late_penalty_is_sent_when_it_is_approved(): void
    {
        Http::fake(['*' => Http::response([], 200)]);
        $violation = Violation::create(['name' => 'Đi trễ 15-30 phút', 'penalty_type' => 'points', 'points_deducted' => 10, 'is_active' => true]);
        AttendanceImportRule::create(['type' => 'late', 'min_minutes' => 15, 'max_minutes' => 30, 'violation_id' => $violation->id, 'label' => 'Rule late', 'is_active' => true]);
        $log = AttendanceLog::create(['employee_id' => $this->employee->id, 'work_date' => now()->toDateString(), 'check_in_at' => now()]);

        $this->actingAs($this->approver);
        $penalty = app(AttendanceAutoPenaltyService::class)->createIfNeeded($log, 'late', 20);
        $this->assertNotNull($penalty);
        Http::assertNothingSent(); // còn pending: chưa báo

        $this->post(route('penalties.approve', $penalty));

        Http::assertSentCount(1);
        Http::assertSent(fn ($r) => json_decode($r->body(), true)['penalty']['source'] === 'auto_late');
    }

    public function test_review_integration_penalty_is_excluded(): void
    {
        Http::fake();
        Bus::fake();
        // Cách 1: created_by = tài khoản hệ thống tích hợp, tạo thẳng approved.
        $sys = User::factory()->create(['status' => 'inactive']);
        Setting::updateOrCreate(['key' => 'integration_system_user_id'], ['value' => (string) $sys->id]);
        ReviewSettings::forget();
        Penalty::create([
            'code' => Penalty::nextCode(), 'employee_id' => $this->employee->id, 'violation_id' => $this->violation->id,
            'status' => 'approved', 'total_points_deducted' => 5, 'total_money_deducted' => 0, 'created_by' => $sys->id, 'approved_at' => now(),
        ]);

        // Cách 2: có customer_review_effects trỏ tới phiếu (người tạo khác).
        DB::transaction(function () {
            $p2 = Penalty::create([
                'code' => Penalty::nextCode(), 'employee_id' => $this->employee->id, 'violation_id' => $this->violation->id,
                'status' => 'approved', 'total_points_deducted' => 5, 'total_money_deducted' => 0, 'created_by' => $this->approver->id, 'approved_at' => now(),
            ]);
            CustomerReviewEffect::factory()->create(['customer_review_id' => CustomerReview::factory()->create()->id, 'penalty_id' => $p2->id, 'employee_id' => $this->employee->id]);
        });

        Bus::assertNotDispatched(SendPenaltyWebhook::class);
    }

    public function test_event_id_is_a_stable_uuid_v5(): void
    {
        $id = PenaltyWebhookNotifier::eventId(42);

        $this->assertSame($id, PenaltyWebhookNotifier::eventId(42));
        $this->assertNotSame($id, PenaltyWebhookNotifier::eventId(43));
        $this->assertTrue(Uuid::isValid($id));
        $this->assertSame(5, Uuid::fromString($id)->getFields()->getVersion());
    }

    public function test_sync_queue_defers_http_until_after_response(): void
    {
        config(['queue.default' => 'sync']);
        Bus::fake();
        $penalty = $this->pending();

        $this->actingAs($this->approver)->post(route('penalties.approve', $penalty));

        Bus::assertDispatchedAfterResponse(SendPenaltyWebhook::class, fn ($job) => $job->penaltyId === $penalty->id);
    }

    public function test_non_sync_queue_uses_normal_dispatch(): void
    {
        config(['queue.default' => 'database']);
        Bus::fake();
        $penalty = $this->pending();

        $this->actingAs($this->approver)->post(route('penalties.approve', $penalty));

        Bus::assertDispatched(SendPenaltyWebhook::class);
        Bus::assertNotDispatchedAfterResponse(SendPenaltyWebhook::class);
    }

    public function test_auto_early_source_is_detected(): void
    {
        $penalty = $this->pending();
        AttendanceLog::create(['employee_id' => $this->employee->id, 'work_date' => now()->toDateString(), 'check_in_at' => now(), 'early_penalty_id' => $penalty->id]);

        $this->assertSame('auto_early', app(PenaltyWebhookNotifier::class)->sourceOf($penalty));
    }

    public function test_import_source_is_detected_from_description(): void
    {
        $penalty = $this->pending(10, '[Import chấm công] đi trễ 20 phút');

        $this->assertSame('import', app(PenaltyWebhookNotifier::class)->sourceOf($penalty));
    }

    public function test_empty_secret_sends_nothing(): void
    {
        config(['services.pcrm_penalty_webhook.secret' => '']);
        Http::fake();
        $penalty = $this->pending();

        $this->actingAs($this->approver)->post(route('penalties.approve', $penalty))->assertSessionHasNoErrors();

        Http::assertNothingSent();
        $this->assertSame('approved', $penalty->fresh()->status);
    }

    public function test_real_queue_job_rethrows_sanitized_error_without_url(): void
    {
        Http::fake(['*' => Http::response('secret-body', 500)]);
        $penalty = Penalty::create([
            'code' => Penalty::nextCode(), 'employee_id' => $this->employee->id, 'violation_id' => $this->violation->id,
            'status' => 'approved', 'total_points_deducted' => 5, 'total_money_deducted' => 0, 'created_by' => $this->approver->id, 'approved_at' => now(),
        ]);
        $job = (new SendPenaltyWebhook($penalty->id))->withFakeQueueInteractions();

        try {
            $job->handle(app(PenaltyWebhookNotifier::class));
            $this->fail('Expected exception');
        } catch (\RuntimeException $e) {
            $this->assertStringNotContainsString('n8n.example.test', $e->getMessage());
            $this->assertStringNotContainsString('secret-body', $e->getMessage());
            $this->assertStringContainsString('status=500', $e->getMessage());
            $this->assertNull($e->getPrevious());
        }
    }

    public function test_redirect_response_is_treated_as_failure(): void
    {
        Http::fake(['*' => Http::response('', 302, ['Location' => 'https://evil.test'])]);
        $penalty = Penalty::create([
            'code' => Penalty::nextCode(), 'employee_id' => $this->employee->id, 'violation_id' => $this->violation->id,
            'status' => 'approved', 'total_points_deducted' => 5, 'total_money_deducted' => 0, 'created_by' => $this->approver->id, 'approved_at' => now(),
        ]);

        $this->expectException(\RuntimeException::class);
        (new SendPenaltyWebhook($penalty->id))->withFakeQueueInteractions()->handle(app(PenaltyWebhookNotifier::class));
    }

    public function test_penalty_revoked_before_job_runs_is_not_sent(): void
    {
        Http::fake();
        Bus::fake();
        $penalty = $this->pending();
        $this->actingAs($this->approver)->post(route('penalties.approve', $penalty));
        Bus::assertDispatched(SendPenaltyWebhook::class);

        $penalty->forceFill(['revoked_at' => now()])->save();
        (new SendPenaltyWebhook($penalty->id))->handle(app(PenaltyWebhookNotifier::class));

        Http::assertNothingSent();
    }

    public function test_penalty_created_directly_approved_by_non_integration_is_sent(): void
    {
        Bus::fake();
        Penalty::create([
            'code' => Penalty::nextCode(), 'employee_id' => $this->employee->id, 'violation_id' => $this->violation->id,
            'status' => 'approved', 'total_points_deducted' => 5, 'total_money_deducted' => 0, 'created_by' => $this->approver->id, 'approved_at' => now(),
        ]);

        Bus::assertDispatchedAfterResponseTimes(SendPenaltyWebhook::class, 1);
    }
}
