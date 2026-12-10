@extends('layouts.admin')
@section('title', 'Truyền thông nội bộ')
@section('page-title', 'Truyền thông nội bộ')
@section('page-subtitle', 'Thông báo đúng nhóm nhân viên, theo dõi đã mở và xác nhận độc lập với trạng thái push')
@section('breadcrumb', 'Nhân sự / Truyền thông')
@section('page-actions')
@can('manage-announcements')<button type="button" class="btn-primary" onclick="openModal('create-announcement')"><i class="bi bi-plus-lg" aria-hidden="true"></i> Soạn thông báo</button>@endcan
@endsection
@section('content')
@php
    $statusTabs = ['all' => 'Tất cả', 'draft' => 'Bản nháp', 'scheduled' => 'Đã lên lịch', 'sent' => 'Đã gửi', 'withdrawn' => 'Đã thu hồi'];
    $activeStatus = array_key_exists(request('status'), $statusTabs) ? request('status') : 'all';
@endphp
<div class="mb-4 grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
    @foreach([['all', 'Tổng thông báo', 'bi-megaphone', 'bg-pcrm-800'], ['draft', 'Bản nháp', 'bi-pencil-square', 'bg-slate-800'], ['scheduled', 'Đã lên lịch', 'bi-calendar-event', 'bg-amber-800'], ['sent', 'Đã gửi', 'bi-send-check', 'bg-emerald-800']] as [$key, $label, $icon, $color])
    <div class="flex items-center gap-3 rounded-xl {{ $color }} px-4 py-4 text-white"><span class="grid h-10 w-10 shrink-0 place-items-center rounded-lg bg-white/15"><i class="bi {{ $icon }} text-lg" aria-hidden="true"></i></span><div><p class="text-xs font-semibold text-white/80">{{ $label }}</p><p class="mt-1 text-xl font-bold leading-none tabular-nums">{{ $statusCounts[$key] }}</p></div></div>
    @endforeach
</div>
<section class="card mb-4 p-4 sm:p-5"><div class="mb-4 flex flex-wrap items-center justify-between gap-3"><div><h2 class="text-base font-bold">Danh sách thông báo</h2><p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Tìm kiếm và theo dõi tình trạng thông báo.</p></div><span class="rounded-lg bg-slate-100 px-3 py-1.5 text-xs font-semibold text-slate-600 dark:bg-slate-700 dark:text-slate-200">{{ $announcements->total() }} thông báo</span></div>
<form method="GET" class="flex flex-wrap items-end gap-2"><div class="min-w-48 flex-1"><label for="announcement-search" class="form-label">Tìm kiếm</label><input class="form-input w-full" id="announcement-search" name="search" value="{{ request('search') }}" placeholder="Tìm theo tiêu đề thông báo..."></div>@if($activeStatus !== 'all')<input type="hidden" name="status" value="{{ $activeStatus }}">@endif<button type="submit" class="btn-primary"><i class="bi bi-search" aria-hidden="true"></i> Tìm kiếm</button><a class="btn-secondary" href="{{ route('hr-announcements.index') }}">Xóa lọc</a></form>
<nav aria-label="Trạng thái thông báo" class="mt-4 flex flex-wrap gap-2 border-t border-slate-100 pt-4 dark:border-slate-700">@foreach($statusTabs as $key => $label)<a href="{{ route('hr-announcements.index', array_filter(['status' => $key === 'all' ? null : $key, 'search' => request('search')], fn($value) => $value !== null && $value !== '')) }}" class="{{ $activeStatus === $key ? 'btn-primary' : 'btn-secondary' }} btn-sm" @if($activeStatus === $key) aria-current="page" @endif>{{ $label }} <span class="ml-1 rounded-md bg-white/15 px-1.5 py-0.5 tabular-nums">{{ $statusCounts[$key] }}</span></a>@endforeach</nav></section>
<div class="grid grid-cols-1 items-stretch gap-3 xl:grid-cols-2 2xl:grid-cols-3">
@forelse($announcements as $announcement)
@php
    $manager = $access->manages(auth()->user(), $announcement->branch_id, 'manage-announcements');
    $labels = ['draft' => 'Nháp', 'scheduled' => 'Đã lên lịch', 'sent' => 'Đã gửi', 'withdrawn' => 'Đã thu hồi'];
@endphp
<article class="card flex min-w-0 flex-col p-4 sm:p-5"><div class="flex min-h-[4.5rem] items-start gap-3"><span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-pcrm-50 text-pcrm-700 dark:bg-pcrm-950 dark:text-pcrm-200"><i class="bi bi-megaphone text-lg" aria-hidden="true"></i></span><div class="min-w-0 flex-1"><div class="flex flex-wrap items-center gap-2"><span class="text-xs font-semibold text-pcrm-600 dark:text-pcrm-300">Thông báo nội bộ</span><span class="rounded-full px-2 py-0.5 text-xs font-semibold {{ match($announcement->status) {'sent' => 'bg-emerald-50 text-emerald-700', 'scheduled' => 'bg-amber-50 text-amber-800', 'withdrawn' => 'bg-rose-50 text-rose-700', default => 'bg-slate-100 text-slate-600'} }}">{{ $labels[$announcement->status] ?? $announcement->status }}</span></div><h2 class="mt-1 line-clamp-2 break-words text-sm font-bold leading-5">{{ $announcement->title }}</h2></div></div><p class="mt-3 line-clamp-2 min-h-12 break-words text-sm leading-6 text-slate-600 dark:text-slate-300">{{ \Illuminate\Support\Str::squish($announcement->body) }}</p>
@if($announcement->image_path)<p class="mt-2 text-xs font-medium text-slate-500"><i class="bi bi-image" aria-hidden="true"></i> Có ảnh minh họa</p>@endif
@if($announcement->scheduled_at)<p class="mt-2 text-xs text-slate-500"><i class="bi bi-calendar-event" aria-hidden="true"></i> Lịch gửi {{ $announcement->scheduled_at->timezone(config('app.timezone'))->format('d/m/Y H:i') }}</p>@endif
@if($manager)<div class="mt-4 grid grid-cols-3 gap-2 text-xs"><div class="rounded-lg bg-pcrm-50 px-2.5 py-2 dark:bg-pcrm-950"><span class="block text-slate-500 dark:text-slate-400">Người nhận</span><strong class="mt-1 block text-base tabular-nums text-pcrm-800 dark:text-pcrm-200">{{ $announcement->recipients_count }}</strong></div><div class="rounded-lg bg-slate-100 px-2.5 py-2 dark:bg-slate-700"><span class="block text-slate-500 dark:text-slate-400">Đã mở</span><strong class="mt-1 block text-base tabular-nums text-slate-800 dark:text-slate-100">{{ $announcement->opened_count }}</strong></div><div class="rounded-lg bg-emerald-50 px-2.5 py-2 dark:bg-emerald-950"><span class="block text-slate-500 dark:text-slate-400">Xác nhận</span><strong class="mt-1 block text-base tabular-nums text-emerald-800 dark:text-emerald-200">{{ $announcement->acknowledged_count }}</strong></div></div>@endif
<div class="announcement-card-actions mt-auto grid grid-cols-2 content-start gap-2 border-t border-slate-100 pt-3 dark:border-slate-700"><button type="button" class="btn-primary" data-announcement-view="{{ route('hr-announcements.show', ['announcement' => $announcement, 'embed' => 1]) }}" @if($manager && $announcement->status === 'draft') data-edit-modal="announcement-{{ $announcement->id }}" @elseif($manager) data-copy-url="{{ route('hr-announcements.duplicate', $announcement) }}" @endif><i class="bi bi-eye" aria-hidden="true"></i> {{ $manager ? 'Xem & theo dõi' : 'Đọc thông báo' }}</button>
@if($manager && $announcement->status === 'draft')<button type="button" class="btn-primary" onclick="openModal('announcement-{{ $announcement->id }}')"><i class="bi bi-pencil-square" aria-hidden="true"></i> Sửa nháp</button>@endif
@can('send-announcements')
@if($access->manages(auth()->user(), $announcement->branch_id, 'send-announcements'))
@if($announcement->status === 'draft')<button type="button" class="btn-primary" onclick="openModal('send-announcement-{{ $announcement->id }}')"><i class="bi bi-send" aria-hidden="true"></i> Gửi / lên lịch</button>@endif
@if($announcement->status !== 'withdrawn')<button type="button" class="bg-rose-800 font-semibold text-white hover:bg-rose-900 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-rose-700" onclick="openModal('withdraw-announcement-{{ $announcement->id }}')"><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i> Thu hồi</button>@endif
@endif
@endcan
</div></article>
@empty<div class="card col-span-full p-10 text-center"><span class="mx-auto grid h-12 w-12 place-items-center rounded-xl bg-slate-100 text-slate-500 dark:bg-slate-700"><i class="bi bi-megaphone text-xl" aria-hidden="true"></i></span><p class="mt-3 font-semibold">Chưa có thông báo phù hợp</p><p class="mt-1 text-sm text-slate-500">Thử thay đổi trạng thái hoặc từ khóa tìm kiếm.</p></div>@endforelse
</div><div class="mt-5">{{ $announcements->links() }}</div>
<div id="announcement-viewer" data-pcrm-modal="ready" style="--pcrm-modal-z: 1100" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-950/60 p-3" role="dialog" aria-modal="true" aria-labelledby="announcement-viewer-title"><div class="flex h-[90dvh] w-full max-w-7xl flex-col overflow-hidden rounded-2xl bg-white shadow-xl dark:bg-slate-900"><header class="flex shrink-0 items-center justify-between gap-3 border-b border-slate-200 px-5 py-3 dark:border-slate-700"><h2 id="announcement-viewer-title" class="font-bold">Chi tiết thông báo</h2><div class="flex items-center gap-2"><form method="POST" class="hidden" data-announcement-copy>@csrf<button type="submit" class="btn-primary btn-sm"><i class="bi bi-copy" aria-hidden="true"></i> Sửa và tạo bản mới</button></form><button type="button" class="btn-primary btn-sm hidden" data-announcement-edit><i class="bi bi-pencil-square" aria-hidden="true"></i> Sửa bản nháp</button><button type="button" class="btn-secondary btn-sm" data-announcement-close><i class="bi bi-x-lg" aria-hidden="true"></i> Đóng</button></div></header><iframe class="block min-h-0 w-full flex-1 border-0" title="Nội dung và theo dõi thông báo" data-announcement-frame></iframe></div></div>
@can('manage-announcements')
@include('hr-announcements.partials.form-modal', ['announcement' => null, 'modalId' => 'create-announcement', 'modalTitle' => 'Soạn thông báo nội bộ'])
@foreach($announcements as $announcement)
@if($access->manages(auth()->user(), $announcement->branch_id, 'manage-announcements') && $announcement->status === 'draft')
@include('hr-announcements.partials.form-modal', ['modalId' => 'announcement-'.$announcement->id, 'modalTitle' => 'Sửa thông báo nháp'])
@endif
@endforeach
@endcan
@can('send-announcements')
@foreach($announcements as $announcement)
@if($access->manages(auth()->user(), $announcement->branch_id, 'send-announcements'))
@foreach(['send' => 'Xác nhận gửi / lên lịch', 'withdraw' => 'Xác nhận thu hồi'] as $action => $label)
@include('hr.partials.modal-start', ['modalId' => $action.'-announcement-'.$announcement->id, 'modalTitle' => $label])
<form method="POST" class="space-y-4 p-5" action="{{ route('hr-announcements.'.$action, $announcement) }}">@csrf<p>{{ $action === 'send' ? 'Chốt nội dung và danh sách người nhận. Sau đó nội dung không thể sửa.' : 'Ngừng hiển thị thông báo cho nhân viên. Giữ lịch sử gửi và xác nhận.' }}</p><button class="btn-primary" type="submit">{{ $label }}</button></form>
@include('hr.partials.modal-end')
@endforeach
@endif
@endforeach
@endcan
@include('hr.partials.modal-script')
@endsection
@push('scripts')
@foreach(['doc-zoom', 'contract-editor-history', 'contract-editor-blocks', 'contract-editor-table', 'contract-editor-paste', 'contract-doc-editor'] as $script)
<script src="{{ asset('js/'.$script.'.js') }}?v={{ filemtime(public_path('js/'.$script.'.js')) }}"></script>
@endforeach
<script>
document.addEventListener('DOMContentLoaded', function () {
    const viewer = document.getElementById('announcement-viewer');
    const frame = viewer.querySelector('[data-announcement-frame]');
    let viewerTrigger = null;
    document.querySelectorAll('[data-announcement-view]').forEach(function (button) { button.addEventListener('click', function () { viewerTrigger = button; frame.src = button.dataset.announcementView; viewer.querySelector('[data-announcement-edit]').classList.toggle('hidden', !button.dataset.editModal); const copy = viewer.querySelector('[data-announcement-copy]'); copy.classList.toggle('hidden', !button.dataset.copyUrl); if (button.dataset.copyUrl) copy.action = button.dataset.copyUrl; viewer.classList.remove('hidden'); viewer.classList.add('flex'); viewer.querySelector('[data-announcement-close]').focus(); }); });
    function closeViewer() { viewer.classList.add('hidden'); viewer.classList.remove('flex'); frame.removeAttribute('src'); viewerTrigger?.focus(); }
    viewer.querySelector('[data-announcement-close]').addEventListener('click', closeViewer);
    viewer.querySelector('[data-announcement-edit]').addEventListener('click', function () { const id = viewerTrigger?.dataset.editModal; closeViewer(); if (id) openModal(id); });
    viewer.addEventListener('click', function (event) { if (event.target === viewer) closeViewer(); });
    document.addEventListener('keydown', function (event) { if (event.key === 'Escape' && !viewer.classList.contains('hidden')) { event.stopPropagation(); closeViewer(); } });
    const editAnnouncement = @json(session('edit_announcement'));
    if (editAnnouncement && document.getElementById('announcement-' + editAnnouncement)) openModal('announcement-' + editAnnouncement);
    document.querySelectorAll('[data-announcement-form]').forEach(function (form) {
        const editor = form.querySelector('[data-announcement-editor]');
        const text = form.querySelector('[data-announcement-text]');
        const html = form.querySelector('[data-announcement-html]');
        const imageInput = form.querySelector('[data-announcement-image]');
        const imagePreview = form.querySelector('[data-live-image]');
        const imageName = form.querySelector('[data-image-name]');
        const imageRemove = form.querySelector('[data-image-remove]');
        let imageUrl = null;
        function resetImage() { if (imageUrl) URL.revokeObjectURL(imageUrl); imageUrl = null; imageInput.value = ''; imagePreview.removeAttribute('src'); imagePreview.classList.add('hidden'); imageRemove.classList.add('hidden'); imageName.textContent = 'JPG, PNG, WebP · tối đa 5 MB'; }
        imageInput.addEventListener('change', function () { const file = imageInput.files[0]; if (imageUrl) URL.revokeObjectURL(imageUrl); imageUrl = null; if (!file) { resetImage(); return; } if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type) || file.size > 5 * 1024 * 1024) { resetImage(); imageName.textContent = 'Chọn ảnh JPG, PNG hoặc WebP tối đa 5 MB.'; return; } imageUrl = URL.createObjectURL(file); imagePreview.src = imageUrl; imagePreview.classList.remove('hidden'); imageRemove.classList.remove('hidden'); imageName.textContent = file.name; });
        imageRemove.addEventListener('click', resetImage);
        form.querySelectorAll('[data-audience-picker]').forEach(function (picker) {
            const select = picker.parentElement.querySelector('[data-audience-select]');
            const input = picker.querySelector('[data-audience-search]');
            const selected = picker.querySelector('[data-audience-selected]');
            const list = picker.querySelector('[data-audience-options]');
            const fold = value => value.normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[đĐ]/g, 'd').toLowerCase();
            function render() {
                selected.replaceChildren(); list.replaceChildren();
                Array.from(select.options).forEach(function (option) {
                    if (option.selected) {
                        const chip = document.createElement('button'); chip.type = 'button'; chip.className = 'rounded-md bg-pcrm-50 px-2 py-1 text-xs text-pcrm-800 dark:bg-pcrm-950 dark:text-pcrm-200'; chip.textContent = option.textContent + ' ×'; chip.setAttribute('aria-label', 'Bỏ chọn ' + option.textContent); chip.addEventListener('click', function () { option.selected = false; render(); }); selected.append(chip);
                    } else if (fold(option.textContent).includes(fold(input.value))) {
                        const button = document.createElement('button'); button.type = 'button'; button.className = 'block w-full rounded-lg px-3 py-2 text-left text-sm hover:bg-pcrm-50 dark:hover:bg-slate-700'; button.textContent = option.textContent; button.addEventListener('click', function () { option.selected = true; input.value = ''; render(); input.focus(); }); list.append(button);
                    }
                });
                if (!list.children.length) { const empty = document.createElement('p'); empty.className = 'p-3 text-xs text-slate-500'; empty.textContent = 'Không có kết quả phù hợp.'; list.append(empty); }
            }
            input.addEventListener('focus', function () { render(); list.classList.remove('hidden'); input.setAttribute('aria-expanded', 'true'); });
            input.addEventListener('input', render);
            input.addEventListener('keydown', function (event) { if (event.key === 'Escape') { event.stopPropagation(); list.classList.add('hidden'); input.setAttribute('aria-expanded', 'false'); } });
            document.addEventListener('click', function (event) { if (!picker.contains(event.target)) { list.classList.add('hidden'); input.setAttribute('aria-expanded', 'false'); } });
            render();
        });
        const toolbar = form.querySelector('[data-editor-toolbar]');
        if (window.ContractDocEditor && toolbar) window.ContractDocEditor.attach({ page: editor, toolbar: toolbar, onChange: function () {} });
        form.addEventListener('submit', function (event) {
            text.value = editor.innerText.trim();
            html.value = editor.innerHTML;
            if (!text.value) { event.preventDefault(); editor.focus(); }
        });
    });
});
</script>
@endpush
