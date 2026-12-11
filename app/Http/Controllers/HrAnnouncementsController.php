<?php

namespace App\Http\Controllers;

use App\Http\Requests\HrAnnouncementRequest;
use App\Models\Announcement;
use App\Models\DocumentVersion;
use App\Models\Notification;
use App\Services\Hr\HrAccess;
use App\Services\Hr\HrPublicationService;
use App\Services\Hr\PrivateUpload;
use App\Support\TableSort;
use App\Support\AnnouncementHtml;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class HrAnnouncementsController extends Controller
{
    public function index(Request $request, HrAccess $access)
    {
        $user = $request->user();
        $query = Announcement::withCount(['recipients', 'recipients as opened_count' => fn ($q) => $q->whereNotNull('opened_at'),
            'recipients as acknowledged_count' => fn ($q) => $q->whereNotNull('acknowledged_at')]);
        $query->where(function ($q) use ($user) {
            if ($user->can('manage-announcements') && $user->can('manage-hr-all-branches')) {
                $q->whereRaw('1 = 1');
            } elseif ($user->can('manage-announcements') && $user->can('view-hr-team') && $user->employee?->branch_id) {
                $q->where('branch_id', $user->employee->branch_id);
            } else {
                $q->whereRaw('1 = 0');
            }
            $q->orWhere(fn ($r) => $r->where('status', 'sent')->whereHas('recipients', fn ($p) => $p->where('employee_id', $user->employee?->id ?? 0)));
        });
        if ($request->filled('search')) {
            $query->where('title', 'like', '%'.mb_substr((string) $request->query('search'), 0, 100).'%');
        }
        $statusCounts = ['all' => (clone $query)->count()];
        foreach (['draft', 'scheduled', 'sent', 'withdrawn'] as $status) {
            $statusCounts[$status] = (clone $query)->where('status', $status)->count();
        }
        if (in_array($request->query('status'), ['draft', 'scheduled', 'sent', 'withdrawn'], true)) {
            $query->where('status', $request->query('status'));
        }
        $announcements = $query->latest()->paginate(12)->withQueryString();
        $documentVersions = DocumentVersion::whereNotNull('published_at')->whereHas('document', function ($q) use ($user) {
            $q->whereNull('archived_at');
            if (! $user->can('manage-hr-all-branches')) {
                $q->where('branch_id', $user->employee?->branch_id ?? 0);
            }
        })->orderByDesc('id')->get(['id', 'title', 'number']);

        return view('hr-announcements.index', compact('announcements', 'documentVersions', 'access', 'statusCounts') + $access->options($user));
    }

    public function store(HrAnnouncementRequest $request, HrAccess $access, PrivateUpload $upload)
    {
        return $this->save($request, new Announcement, $access, $upload);
    }

    public function update(HrAnnouncementRequest $request, Announcement $announcement, HrAccess $access, PrivateUpload $upload)
    {
        abort_unless($access->manages($request->user(), $announcement->branch_id, 'manage-announcements'), 403);

        return $this->save($request, $announcement, $access, $upload);
    }

    public function duplicate(Request $request, Announcement $announcement, HrAccess $access)
    {
        abort_unless($access->manages($request->user(), $announcement->branch_id, 'manage-announcements'), 403);
        $copy = DB::transaction(function () use ($request, $announcement, $access) {
            $source = Announcement::lockForUpdate()->findOrFail($announcement->id);
            abort_unless($access->manages($request->user(), $source->branch_id, 'manage-announcements'), 403);
            $copy = new Announcement;
            $copy->fill(['title' => $source->title, 'body' => $source->body, 'body_html' => $source->body_html,
                'image_path' => $source->image_path, 'branch_id' => $source->branch_id,
                'document_version_id' => $source->document_version_id, 'requires_acknowledgement' => $source->requires_acknowledgement,
                'audience' => ['target' => 'employees', 'target_ids' => []], 'status' => 'draft', 'created_by' => $request->user()->id]);
            $copy->save();
            activity()->performedOn($copy)->causedBy($request->user())->withProperties(['source_announcement_id' => $source->id])->log('copied_announcement_draft');

            return $copy;
        });

        return redirect()->route('hr-announcements.index', ['status' => 'draft'])->with('edit_announcement', $copy->id)
            ->with('success', 'Đã tạo bản nháp mới. Chọn người nhận, lưu rồi gửi hoặc lên lịch.');
    }

    private function save(HrAnnouncementRequest $request, Announcement $announcement, HrAccess $access, PrivateUpload $upload)
    {
        $data = $request->validated();
        if (! empty($data['body_html'])) {
            $data['body_html'] = AnnouncementHtml::clean($data['body_html']);
        }
        $recipients = $access->recipients($request->user(), $data);
        if (! empty($data['document_version_id'])) {
            $version = DocumentVersion::with('document')->findOrFail($data['document_version_id']);
            abort_unless($version->isEffective() && $version->recipients()->whereIn('employee_id', $recipients->pluck('id'))->count() === $recipients->count(), 422, 'Tài liệu chưa được giao cho đầy đủ người nhận.');
        }
        $path = $upload->store($request->file('image'), 'hr/announcements');
        try {
            DB::transaction(function () use ($announcement, $request, $data, $path) {
                if ($announcement->exists) {
                    $announcement = Announcement::lockForUpdate()->findOrFail($announcement->id);
                    abort_unless($announcement->status === 'draft', 409, 'Thông báo đã gửi/lên lịch không thể chỉnh sửa.');
                }
                $announcement->fill(collect($data)->except(['image', 'target', 'target_ids', 'scheduled_at'])->all());
                $announcement->scheduled_at = ! empty($data['scheduled_at']) ? Carbon::parse($data['scheduled_at'], config('app.timezone'))->utc() : null;
                $announcement->audience = ['target' => $data['target'], 'target_ids' => $data['target_ids'] ?? []];
                if (! $announcement->exists) {
                    $announcement->created_by = $request->user()->id;
                    $announcement->branch_id = $request->user()->can('manage-hr-all-branches') ? null : $request->user()->employee?->branch_id;
                }
                if ($path) {
                    $announcement->image_path = $path;
                }
                $announcement->save();
                activity()->performedOn($announcement)->causedBy($request->user())->log('saved_announcement_draft');
            });
        } catch (\Throwable $e) {
            $upload->discard($path);
            throw $e;
        }

        return redirect()->route('hr-announcements.index')->with('success', 'Đã lưu bản nháp thông báo.');
    }

    public function show(Request $request, Announcement $announcement, HrAccess $access)
    {
        // Chế độ quản trị (danh sách người nhận) chỉ cho người vào được khu vực Nhân sự.
        $manager = $request->user()->can('access-hr') && $access->manages($request->user(), $announcement->branch_id, 'manage-announcements');
        $recipient = $announcement->recipients()->where('employee_id', $request->user()->employee?->id ?? 0)->first();
        abort_unless($manager || ($announcement->status === 'sent' && $recipient), 403);
        if ($recipient && ! $recipient->opened_at && $announcement->status === 'sent') {
            $recipient->update(['opened_at' => now()->utc()]);
        }
        $recipients = null;
        if ($manager) {
            $recipientsQuery = $announcement->recipients()->with('employee');
            TableSort::apply($recipientsQuery, $request, [
                'employee' => fn ($q, $dir) => $q->orderBy(\App\Models\Employee::query()->select('name')->whereColumn('employees.id', 'announcement_recipients.employee_id')->limit(1), $dir),
                'notified_at' => 'announcement_recipients.notified_at',
                'opened_at' => 'announcement_recipients.opened_at',
                'acknowledged_at' => 'announcement_recipients.acknowledged_at',
            ], null, 'asc', 'announcement_recipients.id');
            $recipients = $recipientsQuery->paginate(30)->withQueryString();
        }

        return view('hr-announcements.show', compact('announcement', 'recipient', 'recipients', 'manager'));
    }

    public function image(Request $request, Announcement $announcement, HrAccess $access)
    {
        abort_unless(($request->user()->can('access-hr') && $access->manages($request->user(), $announcement->branch_id, 'manage-announcements'))
            || ($announcement->status === 'sent' && $announcement->recipients()->where('employee_id', $request->user()->employee?->id ?? 0)->exists()), 403);
        abort_unless($announcement->image_path && Storage::disk('local')->exists($announcement->image_path), 404);

        return response()->file(Storage::disk('local')->path($announcement->image_path), ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function send(Request $request, Announcement $announcement, HrPublicationService $service)
    {
        $service->send($announcement, $request->user());

        return redirect()->route('hr-announcements.index')->with('success', 'Đã chốt người nhận và gửi/lên lịch thông báo. Scheduler chuyển thông báo vào hộp thư.');
    }

    public function withdraw(Request $request, Announcement $announcement, HrAccess $access)
    {
        abort_unless($access->manages($request->user(), $announcement->branch_id, 'send-announcements'), 403);
        DB::transaction(function () use ($announcement, $request) {
            $announcement = Announcement::lockForUpdate()->findOrFail($announcement->id);
            $announcement->update(['status' => 'withdrawn']);
            Notification::whereIn('id', $announcement->recipients()->whereNotNull('notification_id')->select('notification_id'))
                ->update(['title' => 'Thông báo đã thu hồi', 'body' => 'Nội dung này đã được người gửi thu hồi.', 'data' => null]);
            activity()->performedOn($announcement)->causedBy($request->user())->log('withdrawn_announcement');
        });

        return redirect()->route('hr-announcements.index')->with('success', 'Đã thu hồi thông báo, giữ lịch sử người nhận.');
    }

    public function acknowledge(Request $request, Announcement $announcement)
    {
        DB::transaction(function () use ($announcement, $request) {
            $announcement = Announcement::lockForUpdate()->findOrFail($announcement->id);
            abort_unless($announcement->status === 'sent' && $announcement->requires_acknowledgement, 403);
            $row = $announcement->recipients()->where('employee_id', $request->user()->employee?->id ?? 0)->lockForUpdate()->firstOrFail();
            if (! $row->acknowledged_at) {
                $row->update(['opened_at' => $row->opened_at ?? now()->utc(), 'acknowledged_at' => now()->utc()]);
                activity()->performedOn($announcement)->causedBy($request->user())->log('acknowledged_announcement');
            }
        });

        return redirect()->route('hr-announcements.show', $announcement)->with('success', 'Đã ghi nhận xác nhận.');
    }

    public function snooze(Request $request, Announcement $announcement)
    {
        abort_unless($announcement->status === 'sent', 403);
        $row = $announcement->recipients()->where('employee_id', $request->user()->employee?->id ?? 0)->firstOrFail();
        $row->update(['snoozed_until' => now()->utc()->addDay()]);

        return back()->with('success', 'Sẽ nhắc lại sau một ngày. Bạn vẫn có thể xem trong mục Truyền thông nội bộ.');
    }
}
