<?php

namespace Tests\Feature\Reviews;

use App\Models\AttendanceLog;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\IntegrationClient;
use App\Models\MonthlyEmployeeScore;
use App\Models\ReviewReasonTeamMapping;
use App\Models\Setting;
use App\Models\Team;
use App\Models\User;
use App\Services\Reviews\ReviewSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Nền chung cho test tích hợp đánh giá khách. Migration đã seed tài khoản hệ thống, vi phạm,
 * loại thưởng và settings mặc định (ReviewIntegrationSeeder) nên không tạo lại ở đây.
 * Token/secret chỉ là giá trị giả của test.
 */
abstract class ReviewTestCase extends TestCase
{
    use RefreshDatabase;

    protected const URL = '/api/integrations/v1/customer-reviews';
    protected const TOKEN = 'test-token-not-a-real-secret';
    protected const SECRET = 'test-signing-secret-not-real';

    protected IntegrationClient $client;
    protected Branch $branch;
    protected Team $serviceTeam;
    protected Team $kitchenTeam;
    protected Employee $waiter;
    protected Employee $cook;
    protected Employee $cook2;
    protected User $admin;
    protected int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();

        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
        ReviewSettings::forget();

        $this->client = IntegrationClient::factory()
            ->withCredentials(self::TOKEN, self::SECRET)
            ->create(['key_id' => 'ik_test_client']);

        $this->branch = Branch::create(['code' => 'D1', 'name' => 'Darcy Q1', 'is_active' => true]);
        $this->serviceTeam = Team::create(['code' => 'SV', 'name' => 'Phục vụ Q1', 'branch_id' => $this->branch->id, 'is_active' => true]);
        $this->kitchenTeam = Team::create(['code' => 'KT', 'name' => 'Bếp Q1', 'branch_id' => $this->branch->id, 'is_active' => true]);

        $this->waiter = $this->makeEmployee('NV0123', 'Phục Vụ A', $this->serviceTeam);
        $this->cook = $this->makeEmployee('NV0201', 'Đầu Bếp B', $this->kitchenTeam);
        $this->cook2 = $this->makeEmployee('NV0202', 'Đầu Bếp C', $this->kitchenTeam);

        // Mặc định của test cũ: mọi sao xấu trừ 10 và 'service' quy cho người phục vụ PSS gửi sang (luật cũ).
        // Test luật mới gọi useNewRules() để quay về mặc định mới (5/3/1 + team_on_shift).
        $this->setting('review_bad_points_by_rating', ['1' => 10, '2' => 10, '3' => 10]);
        $this->setting('review_service_penalty_mode', 'served_by');
        $this->setting('review_reward_enabled', '1'); // migration 2026_12_13_000002 tắt thưởng ở DB thật; test tự bật

        Role::firstOrCreate(['name' => 'admin']);
        Permission::firstOrCreate(['name' => 'approve-penalties']);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');
    }

    protected function makeEmployee(string $code, string $name, ?Team $team = null, ?Branch $branch = null): Employee
    {
        return Employee::create([
            'code'      => $code,
            'name'      => $name,
            'branch_id' => ($branch ?? $this->branch)->id,
            'team_id'   => $team?->id,
            'is_active' => true,
        ]);
    }

    protected function setting(string $key, mixed $value): void
    {
        Setting::updateOrCreate(['key' => $key], ['value' => is_array($value) ? json_encode($value) : (string) $value]);
        ReviewSettings::forget();
    }

    protected function useNewRules(): void
    {
        $this->setting('review_bad_points_by_rating', ['1' => 5, '2' => 3, '3' => 1]);
        $this->setting('review_service_penalty_mode', 'team_on_shift');
    }

    protected function mapReason(string $reason, ?Team $team = null): void
    {
        ReviewReasonTeamMapping::updateOrCreate(
            ['branch_id' => $this->branch->id, 'reason_category' => $reason],
            ['team_id' => ($team ?? $this->kitchenTeam)->id]
        );
    }

    /** NV đang trong ca tại thời điểm đánh giá (check-in trước, chưa check-out). */
    protected function putOnShift(Employee $employee, ?Carbon $checkIn = null, ?Carbon $checkOut = null): void
    {
        $checkIn ??= now()->subHours(3);
        AttendanceLog::create([
            'employee_id'  => $employee->id,
            'work_date'    => $checkIn->toDateString(),
            'check_in_at'  => $checkIn,
            'check_out_at' => $checkOut,
        ]);
    }

    protected function monthly(Employee $employee): ?MonthlyEmployeeScore
    {
        return MonthlyEmployeeScore::where('employee_id', $employee->id)
            ->where('month', now()->month)->where('year', now()->year)->first();
    }

    /** Payload mặc định: 2★ về phục vụ, NV0123 là người nhận cuộc gọi. */
    protected function payload(array $over = []): array
    {
        $this->seq++;
        $base = [
            'schema_version' => 1,
            'event_id'       => (string) Str::uuid(),
            'event_type'     => 'customer_review.submitted',
            'source_system'  => 'pss',
            'occurred_at'    => now()->toIso8601String(),
            'business_date'  => now()->toDateString(),
            'branch'         => ['code' => 'D1', 'name' => 'Darcy Q1'],
            'table_session'  => ['id' => (string) (48000 + $this->seq), 'table_label' => 'A1 + A2', 'guest_count' => 4, 'paid' => true],
            'review'         => [
                'source'           => 'payment_qr',
                'feedback_id'      => (string) (9000 + $this->seq),
                'rating'           => 2,
                'reason_category'  => 'service',
                'issue_tags'       => ['staff_attitude'],
                'category_ratings' => ['food' => 4, 'service' => 2, 'ambience' => 4],
                'comment'          => 'Phục vụ chậm',
            ],
            'served_by'      => [
                ['employee_code' => 'NV0123', 'role' => 'call_ack'],
            ],
            'integrity'      => ['seconds_after_close' => 313, 'submitted_from_staff_session' => false],
        ];

        if (array_key_exists('served_by', $over)) {
            $base['served_by'] = $over['served_by'];
            unset($over['served_by']);
        }

        return array_replace_recursive($base, $over);
    }

    protected function settingsUser(): User
    {
        Permission::firstOrCreate(['name' => 'manage-review-settings', 'guard_name' => 'web']);
        $user = User::factory()->create();
        $user->givePermissionTo('manage-review-settings');

        return $user;
    }

    protected function formPayload(array $over = []): array
    {
        return array_replace([
            'review_integration_enabled'  => '1',
            'review_reward_enabled'       => '1',
            'review_penalty_enabled'      => '1',
            'review_reward_mode'          => 'per_review',
            'review_percent_min_reviews'  => '5',
            'review_percent_threshold'    => '80',
            'review_percent_reward_points' => '5',
            'review_good_min_rating'      => '5',
            'review_bad_max_rating'       => '3',
            'review_good_points'          => '5',
            'review_bad_points_by_rating' => ['1' => 5, '2' => 3, '3' => 1],
            'review_no_scan_points'       => '0',
            'review_no_scan_mode'         => 'none',
            'review_team_penalty_mode'    => 'each',
            'review_unassigned_policy'    => 'hold',
            'review_daily_penalty_cap'    => '20',
            'review_daily_reward_cap'     => '15',
            'review_attribution_priority' => ['call_ack'],
            'review_tag_category_map'     => json_encode(['price' => null]),
            'integration_system_user_id'  => (string) (int) Setting::getValue('integration_system_user_id'),
        ], $over);
    }

    /** Gửi request đã ký đúng chuẩn; $h ghi đè header ('omit:Tên' để bỏ header). */
    protected function signedPost(array|string $body, array $h = []): TestResponse
    {
        $raw = is_string($body) ? $body : json_encode($body, JSON_UNESCAPED_UNICODE);
        $ts = $h['ts'] ?? time();
        $headers = [
            'Authorization'     => 'Bearer ' . self::TOKEN,
            'X-Integration-Key' => 'ik_test_client',
            'X-Timestamp'       => (string) $ts,
            'X-Signature'       => hash_hmac('sha256', $ts . '.' . $raw, self::SECRET),
            'Idempotency-Key'   => 'ignored',
        ];
        unset($h['ts']);
        foreach ($h as $k => $v) {
            if ($v === null) {
                unset($headers[$k]);
            } else {
                $headers[$k] = $v;
            }
        }

        $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];
        foreach ($headers as $k => $v) {
            $server['HTTP_' . strtoupper(str_replace('-', '_', $k))] = $v;
        }
        return $this->call('POST', self::URL, [], [], [], $server, $raw);
    }
}
