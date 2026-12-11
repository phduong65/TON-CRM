<?php

namespace App\Services\Hr\Inbox;

use App\Models\HrReminderEvent;
use App\Models\User;
use App\Services\Hr\HrReminderService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Thông báo tổng hợp hằng ngày các việc GẤP chưa xử lý. Không trùng: marker hr-inbox:{task_key}:{user_id}
 * và 1 thông báo/ngày/người (hr-inbox-digest:{user_id}:{Y-m-d}). Bỏ qua contract_expiring (hr:remind đã nhắc).
 */
class HrInboxNotifier
{
    private const SKIP_TYPES = ['contract_expiring'];

    public function __construct(private readonly HrReminderService $reminders) {}

    /** @return int số thông báo tổng hợp đã tạo */
    public function run(): int
    {
        $created = 0;
        $cache = [];
        $gate = new HrInboxService;

        foreach (User::permission('view-hr-inbox')->with('employee')->get() as $user) {
            // Chỉ người vào được khu vực Nhân sự (access-hr) mới nhận thông báo việc gấp của HR.
            if (! $user->can('access-hr')) {
                continue;
            }

            $scope = $user->can('manage-hr-all-branches') ? 'all'
                : ($user->can('view-hr-team') && $user->employee?->branch_id ? 'branch:'.$user->employee->branch_id : 'user:'.$user->id);

            // Khoá cache = phạm vi + bộ quyền gating: user cùng phạm vi nhưng khác quyền được tính riêng
            // (provider lọc theo quyền của ctx->user; dùng chung kết quả sẽ lộ dữ liệu cho người thiếu quyền).
            $scope .= '|'.implode(',', $gate->gatingPermissionsFor($user));

            $cache[$scope] ??= (new HrInboxService)->tasks($user, ['status' => 'open'])
                ->map(fn ($i) => $i['task'])
                ->filter(fn (HrTask $t) => $t->severity === 'urgent' && ! in_array($t->type, self::SKIP_TYPES, true))->values();

            if ($this->notifyUser($user, $cache[$scope])) {
                $created++;
            }
        }

        return $created;
    }

    private function notifyUser(User $user, $urgent): bool
    {
        if ($urgent->isEmpty()) {
            return false;
        }
        $markers = $urgent->mapWithKeys(fn (HrTask $t) => [$t->key => "hr-inbox:{$t->key}:{$user->id}"]);
        $seen = HrReminderEvent::whereIn('event_key', $markers->values()->all())->pluck('event_key')->flip();
        $fresh = $urgent->reject(fn (HrTask $t) => $seen->has($markers[$t->key]))->values();
        if ($fresh->isEmpty()) {
            return false;
        }

        $digestKey = "hr-inbox-digest:{$user->id}:".today()->toDateString();
        $titles = $fresh->take(3)->pluck('title')->implode('; ');
        $body = $fresh->count() > 3 ? $titles.' và '.($fresh->count() - 3).' việc khác.' : $titles.'.';

        try {
            return DB::transaction(function () use ($user, $fresh, $digestKey, $markers, $body) {
                $ok = $this->reminders->notify($digestKey, $user->id, 'hr_inbox', "Có {$fresh->count()} việc gấp cần xử lý", $body, []);
                if ($ok) {
                    foreach ($fresh as $task) {
                        HrReminderEvent::insertOrIgnore([['event_key' => $markers[$task->key], 'created_at' => now(), 'updated_at' => now()]]);
                    }
                }

                return $ok;
            });
        } catch (QueryException) {
            return false;
        }
    }
}
