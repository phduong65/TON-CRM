@extends(request()->boolean('embed') ? 'hr-announcements.embed-layout' : 'layouts.admin')
@section('title', $announcement->title)
@section('page-title', $announcement->title)
@section('breadcrumb', 'Nhân sự / Truyền thông / Chi tiết')
@section('content')
@unless(request()->boolean('embed'))<a class="btn-secondary mb-5" href="{{ route('hr-announcements.index') }}">Truyền thông nội bộ</a>@endunless
<div class="grid items-start gap-4 {{ $manager ? 'lg:grid-cols-2' : '' }}"><article class="card min-w-0 overflow-hidden p-5 sm:p-6">
<div class="mb-6 flex flex-wrap items-center gap-3 border-b border-slate-200 pb-5 dark:border-slate-700"><span class="text-xs font-bold uppercase tracking-wider text-blue-700 dark:text-blue-300">Thông báo nội bộ</span>@if($announcement->sent_at)<span class="text-xs text-slate-500">{{ $announcement->sent_at->timezone(config('app.timezone'))->format('d/m/Y H:i') }}</span>@endif</div>
@if($announcement->image_path)<img src="{{ route('hr-announcements.image', $announcement) }}" class="mb-6 max-h-96 w-full rounded-xl object-contain" alt="Ảnh kèm thông báo {{ $announcement->title }}">@endif
<div id="announcement-viewer-doc" class="flex h-[70vh] min-h-[24rem] flex-col gap-2" data-doczoom>
<x-doc.toolbar mode="view" />
<x-doc.stage class="announcement-paper">@if($announcement->body_html){!! \App\Support\AnnouncementHtml::clean($announcement->body_html) !!}@else @foreach(preg_split('/\R/u', (string) $announcement->body) as $line)<p>@if(trim($line) === '')<br>@else{{ $line }}@endif</p>@endforeach @endif</x-doc.stage>
</div>
@if($announcement->document_version_id)<a class="btn-secondary mt-5" href="{{ route('hr-documents.show', $announcement->document_version_id) }}">Đọc tài liệu liên quan</a>@endif
@if($recipient && $announcement->requires_acknowledgement && $announcement->status === 'sent')
@if($recipient->acknowledged_at)<p class="mt-6 rounded-xl bg-emerald-50 p-4 text-emerald-800">Đã xác nhận {{ $recipient->acknowledged_at->timezone(config('app.timezone'))->format('d/m/Y H:i') }}</p>@else @can('acknowledge-announcements')<form method="POST" class="mt-6" action="{{ route('hr-announcements.acknowledge', $announcement) }}">@csrf<button class="btn-primary" type="submit">Tôi đã đọc và xác nhận</button></form>@endcan @endif
@endif
</article>
@if($manager)<section class="card min-w-0 p-5"><div class="mb-4 flex flex-wrap items-start justify-between gap-3"><div><h2 class="font-bold">Theo dõi người nhận</h2><p class="mt-1 text-xs text-slate-500">Đã mở và đã xác nhận là hai trạng thái riêng.</p></div>@can('export-announcement-receipts')<a href="{{ route('hr-announcements.export', $announcement) }}" class="btn-secondary btn-sm"><i class="bi bi-download" aria-hidden="true"></i> Xuất Excel</a>@endcan</div><div class="overflow-x-auto"><table class="w-full text-sm"><thead><tr><x-th-sort column="employee" label="Nhân viên" /><x-th-sort column="notified_at" label="Hộp thư" /><x-th-sort column="opened_at" label="Đã mở" /><x-th-sort column="acknowledged_at" label="Xác nhận" /></tr></thead><tbody>@forelse($recipients as $row)<tr class="border-t border-slate-100 dark:border-slate-700"><td class="p-3">{{ $row->employee?->name ?? 'Nhân viên không còn hoạt động' }}</td><td class="p-3">{{ $row->notified_at ? 'Đã tạo thông báo' : 'Chờ xử lý / chưa có tài khoản' }}</td><td class="p-3">{{ $row->opened_at?->timezone(config('app.timezone'))->format('d/m/Y H:i') ?? 'Chưa mở' }}</td><td class="p-3">{{ $row->acknowledged_at?->timezone(config('app.timezone'))->format('d/m/Y H:i') ?? 'Chưa xác nhận' }}</td></tr>@empty<tr><td colspan="4" class="p-4">Bản nháp chưa chốt người nhận.</td></tr>@endforelse</tbody></table></div>{{ $recipients->links() }}</section>@endif</div>
@endsection
@push('scripts')<script src="{{ asset('js/doc-zoom.js') }}?v={{ filemtime(public_path('js/doc-zoom.js')) }}"></script>@endpush
