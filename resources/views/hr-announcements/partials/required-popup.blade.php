@can('acknowledge-announcements')
@php
    $hrPopup = auth()->user()->employee ? \App\Models\AnnouncementRecipient::with('announcement')
        ->where('employee_id', auth()->user()->employee->id)->whereNull('acknowledged_at')
        ->where(fn($q) => $q->whereNull('snoozed_until')->orWhere('snoozed_until', '<=', now()->utc()))
        ->whereHas('announcement', fn($q) => $q->where('status', 'sent')->where('requires_acknowledgement', true))
        ->orderBy('id')->first() : null;
@endphp
@if($hrPopup && !request()->routeIs('hr-announcements.*'))
<div id="hr-required-notice" class="hidden fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4" role="dialog" aria-modal="true" aria-labelledby="hr-notice-title">
    <div class="max-h-[95dvh] w-full max-w-2xl overflow-y-auto rounded-2xl bg-white p-6 text-slate-800 shadow-xl dark:bg-slate-800 dark:text-slate-100">
        <p class="mb-2 text-xs font-bold uppercase tracking-wide text-amber-700 dark:text-amber-300">Thông báo cần xác nhận</p>
        <h2 id="hr-notice-title" class="text-lg font-bold">{{ $hrPopup->announcement->title }}</h2>
        @if($hrPopup->announcement->image_path)<img src="{{ route('hr-announcements.image', $hrPopup->announcement) }}" alt="Ảnh kèm thông báo {{ $hrPopup->announcement->title }}" class="mt-4 max-h-48 w-full rounded-lg object-contain">@endif
        <div class="my-4"><div id="hr-required-notice-doc" class="flex h-[50vh] min-h-[16rem] flex-col gap-2" data-doczoom>
<x-doc.toolbar mode="view" />
<x-doc.stage class="announcement-paper">@if($hrPopup->announcement->body_html){!! \App\Support\AnnouncementHtml::clean($hrPopup->announcement->body_html) !!}@else @foreach(preg_split('/\R/u', (string) $hrPopup->announcement->body) as $line)<p>@if(trim($line) === '')<br>@else{{ $line }}@endif</p>@endforeach @endif</x-doc.stage>
</div></div>
        <div class="flex flex-wrap gap-3"><form action="{{ route('hr-announcements.snooze', $hrPopup->announcement) }}" method="POST">@csrf<button class="btn-secondary" type="submit">Để sau</button></form><a href="{{ route('hr-announcements.show', $hrPopup->announcement) }}" class="btn-primary">Đọc & xác nhận</a></div>
    </div>
</div>
<script src="{{ asset('js/doc-zoom.js') }}?v={{ filemtime(public_path('js/doc-zoom.js')) }}"></script>
<script>document.addEventListener('DOMContentLoaded', function () { if (typeof openModal === 'function') openModal('hr-required-notice'); });</script>
@endif
@endcan
