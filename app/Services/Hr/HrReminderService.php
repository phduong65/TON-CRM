<?php

namespace App\Services\Hr;

use App\Jobs\SendHrPush;
use App\Models\DocumentRecipient;
use App\Models\EmployeeContract;
use App\Models\HrReminderEvent;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class HrReminderService
{
    public function __construct(private readonly HrAccess $access) {}

    public function run(): void
    {
        $reviewers = User::permission('manage-employee-contracts')->get();
        EmployeeContract::with('employee')->whereNull('terminated_on')->where('starts_on', '<=', today()->toDateString())->whereBetween('ends_on', [today()->toDateString(), today()->addDays(30)->toDateString()])
            ->chunkById(100, function ($contracts) use ($reviewers) {
                foreach ($contracts as $contract) {
                    if (! $contract->employee?->is_active) {
                        continue;
                    }
                    $days = (int) today()->diffInDays($contract->ends_on);
                    if (! in_array($days, [30, 7, 0], true)) {
                        continue;
                    }
                    foreach ($reviewers as $user) {
                        if ($this->access->employees($user)->whereKey($contract->employee_id)->exists()) {
                            DB::transaction(function () use ($contract, $user, $days) {
                                $locked = EmployeeContract::lockForUpdate()->findOrFail($contract->id);
                                if ($locked->terminated_on || $locked->ends_on?->toDateString() !== $contract->ends_on->toDateString()) {
                                    return;
                                }
                                $key = "contract:{$contract->id}:{$contract->ends_on->toDateString()}:{$days}:{$user->id}";
                                $this->notify($key, $user->id, 'hr_contract', "Hợp đồng {$contract->number} còn {$days} ngày", 'Kiểm tra thời hạn hợp đồng tại mục Hợp đồng nhân viên.', []);
                            });
                        }
                    }
                }
            });
        DocumentRecipient::with(['version.document', 'employee'])->whereNull('acknowledged_at')
            ->whereHas('version', fn ($q) => $q->whereNotNull('published_at')->where('requires_acknowledgement', true)->where('due_on', '<', today()->toDateString()))
            ->chunkById(100, function ($recipients) {
                foreach ($recipients as $recipient) {
                    if (! $recipient->employee?->is_active || ! $recipient->employee->user_id || ! $recipient->version->isEffective()) {
                        continue;
                    }
                    DB::transaction(function () use ($recipient) {
                        $locked = DocumentRecipient::lockForUpdate()->findOrFail($recipient->id);
                        if ($locked->acknowledged_at) {
                            return;
                        }
                        $this->notify('document-overdue:'.$recipient->id, $recipient->employee->user_id,
                            'hr_document', 'Tài liệu cần xác nhận: '.$recipient->version->title,
                            'Đã quá hạn xác nhận. Vui lòng đọc tài liệu và xác nhận khi hoàn tất.', ['document_version_id' => $recipient->document_version_id]);
                    });
                }
            });
    }

    public function notify(string $key, int $userId, string $type, string $title, string $body, array $data): bool
    {
        if (HrReminderEvent::where('event_key', $key)->exists()) {
            return false;
        }
        $event = HrReminderEvent::create(['event_key' => $key]);
        $notification = Notification::create(['user_id' => $userId, 'type' => $type, 'title' => $title, 'body' => $body, 'data' => $data]);
        $event->update(['notification_id' => $notification->id]);
        SendHrPush::dispatch($notification->id)->afterCommit();

        return true;
    }
}
