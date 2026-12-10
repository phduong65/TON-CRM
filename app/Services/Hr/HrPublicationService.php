<?php

namespace App\Services\Hr;

use App\Jobs\SendHrPush;
use App\Models\Announcement;
use App\Models\AnnouncementRecipient;
use App\Models\Document;
use App\Models\DocumentRecipient;
use App\Models\DocumentVersion;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class HrPublicationService
{
    public function __construct(private readonly HrAccess $access) {}

    public function publish(DocumentVersion $version, User $actor): void
    {
        DB::transaction(function () use ($version, $actor) {
            $document = Document::lockForUpdate()->findOrFail($version->document_id);
            abort_unless($this->access->manages($actor, $document->branch_id, 'publish-documents'), 403);
            $record = DocumentVersion::lockForUpdate()->findOrFail($version->id);
            if ($record->published_at) {
                return;
            }
            abort_if($document->archived_at, 409, 'Tài liệu đã lưu trữ.');
            $recipients = $this->access->recipients($actor, $record->audience);
            foreach ($recipients as $employee) {
                $record->recipients()->firstOrCreate(['employee_id' => $employee->id]);
            }
            $record->update(['published_at' => now()->utc()]);
            activity()->performedOn($record)->causedBy($actor)->withProperties(['recipients' => $recipients->count()])->log('published_document_version');
        });
    }

    public function send(Announcement $announcement, User $actor): void
    {
        DB::transaction(function () use ($announcement, $actor) {
            $record = Announcement::lockForUpdate()->findOrFail($announcement->id);
            abort_unless($this->access->manages($actor, $record->branch_id, 'send-announcements'), 403);
            if (in_array($record->status, ['scheduled', 'sent'], true)) {
                return;
            }
            abort_unless($record->status === 'draft', 409);
            $recipients = $this->access->recipients($actor, $record->audience);
            if ($record->document_version_id) {
                $version = DocumentVersion::with('document')->findOrFail($record->document_version_id);
                $assigned = $version->recipients()->whereIn('employee_id', $recipients->pluck('id'))->count();
                if (! $version->isEffective() || $assigned !== $recipients->count()) {
                    throw ValidationException::withMessages(['document_version_id' => 'Mỗi người nhận phải được giao phiên bản tài liệu đang hiệu lực.']);
                }
            }
            foreach ($recipients as $employee) {
                $record->recipients()->firstOrCreate(['employee_id' => $employee->id]);
            }
            $scheduled = $record->scheduled_at && $record->scheduled_at->isFuture();
            $record->update(['status' => $scheduled ? 'scheduled' : 'sent', 'sent_at' => $scheduled ? null : now()->utc()]);
            activity()->performedOn($record)->causedBy($actor)->withProperties(['recipients' => $recipients->count()])->log($scheduled ? 'scheduled_announcement' : 'sent_announcement');
        });
    }

    public function deliver(): void
    {
        Announcement::where('status', 'scheduled')->where('scheduled_at', '<=', now()->utc())->pluck('id')->each(function ($id) {
            DB::transaction(function () use ($id) {
                $record = Announcement::lockForUpdate()->find($id);
                if ($record?->status === 'scheduled') {
                    $record->update(['status' => 'sent', 'sent_at' => now()->utc()]);
                }
            });
        });
        DocumentRecipient::whereNull('notified_at')->whereHas('version', function ($query) {
            $query->whereNotNull('published_at')->where('effective_from', '<=', today()->toDateString())
                ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', today()->toDateString()))
                ->whereHas('document', fn ($q) => $q->whereNull('archived_at'));
        })->chunkById(100, function ($rows) {
            foreach ($rows as $row) {
                $this->notify($row, 'document');
            }
        });
        AnnouncementRecipient::whereNull('notified_at')->whereHas('announcement', fn ($q) => $q->where('status', 'sent'))
            ->chunkById(100, function ($rows) {
                foreach ($rows as $row) {
                    $this->notify($row, 'announcement');
                }
            });
    }

    private function notify(DocumentRecipient|AnnouncementRecipient $recipient, string $kind): void
    {
        DB::transaction(function () use ($recipient, $kind) {
            $row = $recipient->newQuery()->lockForUpdate()->findOrFail($recipient->id);
            $employee = $row->employee;
            if ($row->notified_at || $row->notification_id || ! $employee?->is_active || ! $employee->user_id) {
                return;
            }
            $subject = $kind === 'document' ? $row->version : $row->announcement;
            // Recheck while locked so withdrawal cannot create a usable new announcement.
            if ($kind === 'announcement' && $subject->status !== 'sent') {
                return;
            }
            $notification = Notification::create([
                'user_id' => $employee->user_id, 'type' => $kind === 'document' ? 'hr_document' : 'hr_announcement',
                'title' => $subject->title,
                'body' => $kind === 'document' ? 'Có tài liệu mới được giao cho bạn.' : mb_substr($subject->body, 0, 500),
                'data' => [$kind === 'document' ? 'document_version_id' : 'announcement_id' => $subject->id],
                'created_by' => $subject->created_by,
            ]);
            $row->update(['notification_id' => $notification->id, 'notified_at' => now()->utc()]);
            SendHrPush::dispatch($notification->id)->afterCommit();
        });
    }
}
