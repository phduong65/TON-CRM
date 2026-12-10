<?php

namespace Database\Seeders;

use App\Models\Asset;
use App\Models\AssetAssignment;
use App\Models\AssetCategory;
use App\Models\AssetHandoverDocument;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\Onboarding;
use App\Models\OnboardingTemplate;
use App\Models\User;
use App\Services\Hr\Onboarding\OnboardingService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Dữ liệu mẫu Đợt B: M5 (Thiết bị, tài sản), M9 (Hội nhập nhân sự mới) và M13 (Tài khoản nhân viên, người duyệt theo đội).
 *
 * Yêu cầu đã chạy HrDotASampleSeeder (dùng chi nhánh DSE/DSH và nhân viên DA-*).
 * Chỉ THÊM, idempotent theo khoá tự nhiên (tên nhóm, mã tài sản, tài sản+nhân viên+ngày giao, số phiếu).
 * Ngày tính tương đối so với hôm nay; với tài sản mẫu đã có sẵn chỉ làm mới các cột ngày (mua, gia hạn),
 * không đụng vào trạng thái hay dữ liệu người dùng đã sửa.
 * Số phiếu mẫu dùng dải 9001+ trong tháng lập để không trùng số phiếu thật do AssetHandoverService sinh.
 */
class HrDotBSampleSeeder extends Seeder
{
    private const MARK = 'Dữ liệu mẫu Đợt B';

    private CarbonImmutable $today;

    /** @var array<string,int> */
    private array $branch = [];

    /** @var array<string,int> */
    private array $emp = [];

    /** @var array<string,int> */
    private array $category = [];

    /** @var array<string,int> */
    private array $asset = [];

    /** @var array<string,int> */
    private array $docs = [];

    private int $docSeq = 9000;

    public function run(): void
    {
        $this->today = CarbonImmutable::today();
        $this->branch = Branch::query()->whereIn('code', ['DSE', 'DSH'])->pluck('id', 'code')->all();
        $this->emp = Employee::query()->where('code', 'like', 'DA-%')->pluck('id', 'code')->all();
        if (count($this->branch) < 2 || ! isset($this->emp['DA-KT03'])) {
            $this->command?->warn('HrDotBSampleSeeder: chạy HrDotASampleSeeder trước (cần chi nhánh DSE/DSH và nhân viên DA-*).');

            return;
        }

        DB::transaction(function () {
            $this->assets();
        });
        $this->onboarding();
        $this->staffAccounts();
    }

    private function d(int $offsetDays): string
    {
        return $this->today->addDays($offsetDays)->toDateString();
    }

    // ───────────────────────── M5: Thiết bị, tài sản ─────────────────────────

    private function assets(): void
    {
        foreach ([['Máy tính', 'physical', 36], ['Màn hình', 'physical', 48], ['Phần mềm', 'digital', null]] as $i => [$name, $type, $life]) {
            $this->category[$name] = AssetCategory::query()->firstOrCreate(['name' => $name, 'type' => $type],
                ['default_useful_life_months' => $life, 'sort_order' => $i + 1, 'is_active' => true])->id;
        }

        // [mã, tên, nhóm, chi nhánh, ngày mua (so với hôm nay), nguyên giá, số tháng sử dụng, trạng thái, serial, nhà cung cấp, tình trạng]
        $physical = [
            ['LT-DSE-001', 'Laptop Dell Latitude 5440', 'Máy tính', 'DSE', -400, 22000000, 36, 'in_use', 'DL5440-0001', 'Phong Vũ', 'Tốt'],
            ['LT-DSE-002', 'Laptop HP ProBook 450', 'Máy tính', 'DSE', -300, 18500000, 36, 'in_use', 'HP450-0002', 'Phong Vũ', 'Tốt'],
            ['LT-DSE-003', 'Laptop Lenovo ThinkPad E14', 'Máy tính', 'DSE', -200, 25000000, 36, 'stock', 'TP-E14-0003', 'FPT Shop', 'Tốt'],
            ['LT-DSE-004', 'MacBook Air M2', 'Máy tính', 'DSE', -700, 28000000, 36, 'in_use', 'MBA-M2-0004', 'Apple Store', 'Cũ'],
            ['LT-DSE-005', 'Laptop Acer Aspire (cũ)', 'Máy tính', 'DSE', -1300, 12000000, 36, 'disposed', 'ACER-0005', 'FPT Shop', 'Hỏng nặng'],
            ['MN-DSE-001', 'Màn hình Dell 24 inch', 'Màn hình', 'DSE', -500, 4500000, 48, 'in_use', 'DLM24-0006', 'Phong Vũ', 'Tốt'],
            ['MN-DSE-002', 'Màn hình LG 27 inch', 'Màn hình', 'DSE', -120, 5200000, 48, 'repair', 'LG27-0007', 'Phong Vũ', 'Hỏng nhẹ'],
            ['LT-DSH-001', 'Laptop Asus Vivobook', 'Máy tính', 'DSH', -250, 16000000, 36, 'in_use', 'ASV-0008', 'FPT Shop', 'Tốt'],
            ['MN-DSH-001', 'Màn hình Samsung 22 inch', 'Màn hình', 'DSH', -900, 3800000, 48, 'lost', 'SS22-0009', 'Phong Vũ', null],
        ];
        foreach ($physical as [$code, $name, $cat, $br, $offset, $value, $life, $status, $serial, $vendor, $condition]) {
            $this->asset[$code] = $this->upsertAsset($code, [
                'name' => $name, 'asset_category_id' => $this->category[$cat], 'type' => 'physical', 'branch_id' => $this->branch[$br], 'original_value' => $value,
                'useful_life_months' => $life, 'status' => $status, 'serial_no' => $serial, 'vendor' => $vendor, 'condition' => $condition,
                'disposed_on' => $status === 'disposed' ? $this->d(-100) : null,
            ], ['purchase_date' => $this->d($offset)]);
        }

        // Phần mềm: [mã, tên, gói, chi nhánh, số lượt, hạn gia hạn (so với hôm nay), chu kỳ, chi phí, tài khoản]
        $digital = [
            ['SW-DSE-001', 'Microsoft 365 Business', 'Business Standard', 'DSE', 10, -5, 12, 28000000, 'it@dotsang.example'],   // quá hạn gia hạn
            ['SW-DSE-002', 'Adobe Creative Cloud', 'All Apps', 'DSE', 3, 12, 12, 21000000, 'design@dotsang.example'],            // sắp hết hạn
            ['SW-DSH-001', 'Phần mềm quản lý phòng khám', 'Standard', 'DSH', 5, 120, 12, 36000000, 'admin@clinic.example'],
        ];
        foreach ($digital as [$code, $name, $plan, $br, $seats, $renewOffset, $cycle, $cost, $account]) {
            $this->asset[$code] = $this->upsertAsset($code, [
                'name' => $name, 'asset_category_id' => $this->category['Phần mềm'], 'type' => 'digital', 'branch_id' => $this->branch[$br], 'original_value' => $cost,
                'status' => 'stock', 'plan_name' => $plan, 'seats' => $seats, 'renewal_cycle_months' => $cycle, 'renewal_cost' => $cost, 'account_ref' => $account,
            ], ['purchase_date' => $this->d(-365 + $renewOffset), 'renewal_date' => $this->d($renewOffset)]);
        }

        // Lượt giao đang mở
        $open = [
            ['LT-DSE-001', 'DA-NS01', -60], ['SW-DSE-001', 'DA-NS01', -60], ['SW-DSE-001', 'DA-KT01', -55], ['SW-DSE-001', 'DA-MK01', -50],
            ['LT-DSE-002', 'DA-MK01', -45], ['MN-DSE-001', 'DA-KT01', -100], ['LT-DSH-001', 'DA-QL02', -200],
            ['SW-DSE-002', 'DA-MK01', -30], ['SW-DSE-002', 'DA-MK02', -30],
            ['LT-DSE-004', 'DA-KT03', -250], // DA-KT03 đã nghỉ việc nhưng còn giữ máy: để thử banner "Cần thu hồi" và việc cần xử lý
        ];
        foreach ($open as [$assetCode, $empCode, $offset]) {
            $this->assign($assetCode, $empCode, $offset, null);
        }
        // Đã thu hồi (lịch sử)
        $this->assign('LT-DSE-003', 'DA-MK02', -150, -30, 'Tốt');
        $this->assign('LT-DSE-005', 'DA-DT01', -1000, -120, 'Hỏng nặng');

        // Phần mềm đang có lượt cấp mở thì ở trạng thái đang sử dụng
        foreach (['SW-DSE-001', 'SW-DSE-002'] as $code) {
            if (AssetAssignment::query()->where('asset_id', $this->asset[$code])->whereNull('returned_on')->exists()) {
                Asset::query()->where('id', $this->asset[$code])->where('status', 'stock')->update(['status' => 'in_use']);
            }
        }
    }

    // ───────────────────────── M9: Hội nhập nhân sự mới ─────────────────────────

    /**
     * Chạy OnboardingTemplateSeeder rồi bắt đầu hội nhập cho 3 nhân viên DA-* (mới vào làm nhiều việc quá hạn, đang thử việc, gần xong).
     * DA-PK03 (vào làm 15 ngày trước) cố ý KHÔNG có hành trình để thử khối "Chuẩn bị hội nhập" và việc cần xử lý.
     * Idempotent: nhân viên đã có hành trình đang chạy/hoàn tất thì bỏ qua.
     */
    private function onboarding(): void
    {
        $this->call(OnboardingTemplateSeeder::class);
        $service = app(OnboardingService::class);
        $actor = User::query()->whereKey(Employee::query()->where('code', 'DA-NS01')->value('user_id'))->first()
            ?? User::query()->whereHas('roles', fn ($q) => $q->where('name', 'admin'))->first();
        $office = OnboardingTemplate::query()->where('code', 'ONB-VANPHONG')->first();
        $floor = OnboardingTemplate::query()->where('code', 'ONB-CA-NHAHANG')->first();
        if (! $actor || ! $office || ! $floor) {
            return;
        }

        // [mã NV, mẫu, cách đánh dấu việc đã làm]
        $plan = [
            ['DA-MK03', $office, 'first'],   // mới vào làm 20 ngày, chỉ xong 1 việc: nhiều việc quá hạn
            ['DA-NS02', $office, 'half'],    // đang thử việc: các việc đến hạn trước hôm nay 10 ngày đã xong
            ['DA-PK02', $floor, 'almost'],   // gần xong: chỉ còn các việc cuối
        ];
        foreach ($plan as [$code, $template, $mode]) {
            $employeeId = $this->emp[$code] ?? null;
            if (! $employeeId || Onboarding::query()->where('employee_id', $employeeId)->whereIn('status', ['active', 'completed'])->exists()) {
                continue;
            }
            $employee = Employee::query()->findOrFail($employeeId);
            $owners = $service->defaultOwners($employee, $actor);
            $onboarding = $service->start($employee, $template, $owners, \Carbon\Carbon::parse($employee->joined_at), $actor);
            $tasks = $onboarding->tasks()->get();
            $done = match ($mode) {
                'first' => $tasks->take(1),
                'half' => $tasks->filter(fn ($t) => $t->due_date && $t->due_date->lte($this->today->subDays(10))),
                default => $tasks->filter(fn ($t) => $t->is_required)->slice(0, max(0, $tasks->filter(fn ($t) => $t->is_required)->count() - 2)),
            };
            foreach ($done as $task) {
                $service->complete($task, $actor);
            }
        }
    }

    // ───────────────────────── M13: Tài khoản nhân viên + người duyệt theo đội ─────────────────────────

    /**
     * - DA-KT02, DA-MK02, DA-LT01, DA-DT02: chưa có tài khoản nhưng có email để thử "Cấp tài khoản" hàng loạt.
     * - DA-VP02: tài khoản "Chờ kích hoạt" (đã cấp, chưa đặt mật khẩu).
     * - DA-DT05: đã nghỉ việc nhưng tài khoản vẫn mở (hiện ở Việc cần xử lý).
     * - Đội Kế toán (DSE-KT) giao cho da.kt01 (Trưởng nhóm) duyệt đơn nghỉ phép và yêu cầu.
     * Idempotent theo email tài khoản và cặp (đội, người duyệt); không đụng tài khoản/nhân viên đã có người dùng thật.
     */
    private function staffAccounts(): void
    {
        $this->call(StaffAccountPermissionsSeeder::class);

        foreach (['DA-KT02', 'DA-MK02', 'DA-LT01', 'DA-DT02'] as $code) {
            if (isset($this->emp[$code])) {
                Employee::query()->whereKey($this->emp[$code])->whereNull('user_id')->whereNull('email')
                    ->update(['email' => strtolower(str_replace('-', '.', $code)).'@pcrm.test']);
            }
        }

        // [mã NV, email tài khoản, đã đặt mật khẩu?]
        foreach ([['DA-VP02', 'da.vp02@pcrm.test', false], ['DA-DT05', 'da.dt05@pcrm.test', true]] as [$code, $email, $passwordSet]) {
            $employee = isset($this->emp[$code]) ? Employee::query()->find($this->emp[$code]) : null;
            if (! $employee || ($employee->user_id && ! User::query()->where('email', $email)->whereKey($employee->user_id)->exists())) {
                continue;
            }
            $user = User::query()->firstOrNew(['email' => $email]);
            if (! $user->exists) {
                $user->forceFill([
                    'name' => $employee->name, 'status' => 'active', 'password' => \Illuminate\Support\Str::random(40),
                    'must_change_password' => ! $passwordSet, 'password_set_at' => $passwordSet ? now() : null,
                    'provisioned_at' => now(), 'invited_at' => $passwordSet ? null : now(), 'last_login_at' => $passwordSet ? now()->subDays(40) : null,
                ])->save();
                $user->assignRole('staff');
            }
            if (! $employee->user_id) {
                $employee->forceFill(['user_id' => $user->id])->save();
            }
        }

        $leader = User::query()->where('email', 'da.kt01@pcrm.test')->first();
        $teamId = \App\Models\Team::query()->where('code', 'DSE-KT')->value('id');
        if ($leader && $teamId) {
            \App\Models\TeamLeaveApprover::query()->firstOrCreate(['team_id' => $teamId, 'user_id' => $leader->id]);
        }
    }

    /** Tạo nếu chưa có (kể cả đã xoá mềm); nếu là tài sản mẫu thì chỉ làm mới các cột ngày. */
    private function upsertAsset(string $code, array $values, array $dates): int
    {
        $asset = Asset::withTrashed()->where('code', $code)->first();
        if (! $asset) {
            return Asset::create(['code' => $code, 'note' => self::MARK] + $values + $dates)->id;
        }
        if ($asset->note === self::MARK && ! $asset->trashed()) {
            $asset->update($dates);
        }

        return $asset->id;
    }

    private function assign(string $assetCode, string $empCode, int $assignedOffset, ?int $returnedOffset, string $conditionIn = 'Tốt'): void
    {
        $assetId = $this->asset[$assetCode];
        $employeeId = $this->emp[$empCode];
        // Khoá tự nhiên (tài sản, nhân viên): chạy lại ở ngày khác không sinh thêm lượt giao dù ngày tương đối đã dời.
        if (AssetAssignment::query()->where(['asset_id' => $assetId, 'employee_id' => $employeeId])->exists()) {
            return;
        }
        $handover = $this->document('handover', $empCode, $assignedOffset);
        $return = $returnedOffset !== null ? $this->document('return', $empCode, $returnedOffset) : null;
        AssetAssignment::create([
            'asset_id' => $assetId, 'employee_id' => $employeeId, 'assigned_on' => $this->d($assignedOffset), 'handover_document_id' => $handover,
            'condition_out' => 'Tốt', 'returned_on' => $returnedOffset !== null ? $this->d($returnedOffset) : null,
            'return_document_id' => $return, 'condition_in' => $returnedOffset !== null ? $conditionIn : null,
        ]);
    }

    /** Một phiếu cho mỗi (loại, nhân viên, ngày) để nhiều tài sản cùng lượt giao dùng chung phiếu. */
    private function document(string $kind, string $empCode, int $offset): int
    {
        $key = "{$kind}|{$empCode}|{$offset}";
        if (isset($this->docs[$key])) {
            return $this->docs[$key];
        }
        $employee = Employee::query()->with(['position:id,name', 'team:id,name'])->findOrFail($this->emp[$empCode]);
        $issuedOn = $this->d($offset);
        $prefix = ($kind === 'return' ? 'TH' : 'BG').'-'.$this->today->addDays($offset)->format('Ym').'-';
        while (true) {
            $docNo = $prefix.str_pad((string) ++$this->docSeq, 4, '0', STR_PAD_LEFT);
            $existing = AssetHandoverDocument::query()->where('doc_no', $docNo)->first();
            if (! $existing) {
                $existing = AssetHandoverDocument::create([
                    'doc_no' => $docNo, 'kind' => $kind, 'employee_id' => $employee->id, 'branch_id' => $employee->branch_id, 'issued_on' => $issuedOn,
                    'employee_snapshot' => ['name' => $employee->name, 'code' => $employee->code, 'position' => $employee->position?->name, 'department' => $employee->team?->name],
                    'note' => self::MARK,
                ]);
            } elseif ((int) $existing->employee_id !== (int) $employee->id || $existing->kind !== $kind) {
                continue; // số này đã thuộc phiếu khác: lấy số kế tiếp
            }

            return $this->docs[$key] = $existing->id;
        }
    }
}
