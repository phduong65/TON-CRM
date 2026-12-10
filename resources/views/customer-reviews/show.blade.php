@extends('layouts.admin')

@section('title', 'Đánh giá ' . $review->reference_code)
@section('page-title', 'Đánh giá ' . $review->reference_code)
@section('breadcrumb', 'Kỷ luật / Đánh giá khách / Chi tiết')

@section('page-subtitle')
    {{ $review->occurred_at?->format('d/m/Y H:i') }} · {{ $review->branch?->name ?? ($review->branch_code_raw ?? 'Không rõ chi nhánh') }}
@endsection

@php
    $isVoided = $review->status === 'voided';
    $canManage = auth()->user()->can('manage-customer-reviews');
    $statusBadge = ['scored' => 'badge-success', 'recorded_no_points' => 'badge-neutral', 'unassigned' => 'badge-warning', 'duplicate_session' => 'badge-neutral', 'voided' => 'badge-danger'];
    $flagLabels = [
        'staff_session' => 'Gửi từ phiên đăng nhập của nhân viên',
        'unknown_branch' => 'Chi nhánh không khớp',
        'duplicate_session' => 'Trùng phiên (đã có đánh giá khác)',
        'unknown_employee_code' => 'Mã nhân viên không tồn tại',
        'reward_blocked_integrity' => 'Không thưởng do nghi vấn tự chấm',
        'reward_disabled' => 'Thưởng đang tắt — chỉ ghi nhận',
        'penalty_disabled' => 'Phạt đang tắt — chỉ ghi nhận, không trừ điểm',
        'reward_period_mode' => 'Thưởng theo % cuối kỳ — không thưởng từng đánh giá',
    ];
@endphp

@section('page-actions')
    <a href="{{ route('customer-reviews.index') }}" class="btn-secondary"><i class="bi bi-arrow-left" aria-hidden="true"></i> <span>Danh sách</span></a>
    @if($canManage && $canAssign)
        <button type="button" onclick="openModal('assignReviewModal')" class="btn-primary"><i class="bi bi-person-plus" aria-hidden="true"></i> <span>Gán cá nhân / đội nhóm</span></button>
    @endif
    @if($canManage && ! $isVoided)
        <button type="button" onclick="openModal('voidReviewModal')" class="btn-outline-danger"><i class="bi bi-x-circle" aria-hidden="true"></i> <span>Huỷ đánh giá</span></button>
    @endif
@endsection

@section('content')
<section class="mb-5 grid gap-3 sm:grid-cols-3" aria-label="Tổng quan đánh giá">
    <div class="rounded-2xl bg-pcrm-800 p-5 text-white"><div class="flex items-center justify-between gap-3"><p class="text-sm font-semibold">Đánh giá của khách</p><span class="flex h-10 w-10 items-center justify-center rounded-xl bg-white/15"><i class="bi bi-star" aria-hidden="true"></i></span></div><p class="mt-2 text-2xl font-bold">{{ $review->rating ? $review->rating.' / 5 sao' : 'Không có sao' }}</p><p class="mt-1 text-xs text-white/85">{{ $sentiments[$review->sentiment] ?? $review->sentiment }}</p></div>
    <div class="rounded-2xl bg-amber-800 p-5 text-white"><div class="flex items-center justify-between gap-3"><p class="text-sm font-semibold">Trạng thái xử lý</p><span class="flex h-10 w-10 items-center justify-center rounded-xl bg-white/15"><i class="bi bi-exclamation-circle" aria-hidden="true"></i></span></div><p class="mt-2 text-xl font-bold">{{ $statuses[$review->status] ?? $review->status }}</p><p class="mt-1 text-xs text-white/85">{{ $review->occurred_at?->format('d/m/Y H:i') ?? 'Chưa có thời gian' }}</p></div>
    <div class="rounded-2xl bg-emerald-800 p-5 text-white"><div class="flex items-center justify-between gap-3"><p class="text-sm font-semibold">Tổng điểm</p><span class="flex h-10 w-10 items-center justify-center rounded-xl bg-white/15"><i class="bi bi-people" aria-hidden="true"></i></span></div><p class="mt-2 text-2xl font-bold tabular-nums">{{ $review->points_total > 0 ? '+' : '' }}{{ $review->points_total }}</p><p class="mt-1 text-xs text-white/85">{{ $review->effects->where('points', '!=', 0)->count() }} lượt tính điểm @if($review->capped) · Đã áp dụng trần ngày @endif</p></div>
</section>
<div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
    <section class="card lg:col-span-2" aria-labelledby="reviewInfoTitle">
        <div class="card-header flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-3"><span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-pcrm-50 text-pcrm-700 dark:bg-slate-800 dark:text-pcrm-200"><i class="bi bi-chat-left-text" aria-hidden="true"></i></span><div><h2 id="reviewInfoTitle">Thông tin đánh giá</h2><p class="mt-1 text-xs font-normal text-slate-500 dark:text-slate-400">Chi tiết lượt đánh giá và phản hồi của khách.</p></div></div>
            <span class="{{ $statusBadge[$review->status] ?? 'badge-neutral' }}">{{ $statuses[$review->status] ?? $review->status }}</span>
        </div>
        <div class="card-body">
            <dl class="grid grid-cols-1 gap-x-6 gap-y-5 text-sm sm:grid-cols-2">
                <div><dt class="text-xs text-slate-500 dark:text-slate-400">Chi nhánh</dt><dd class="font-medium">{{ $review->branch?->name ?? '—' }}@if($review->branch_code_raw) <span class="text-xs text-slate-400">({{ $review->branch_code_raw }})</span>@endif</dd></div>
                <div><dt class="text-xs text-slate-500 dark:text-slate-400">Bàn</dt><dd class="font-medium">{{ $review->table_label ?: '—' }}</dd></div>
                <div><dt class="text-xs text-slate-500 dark:text-slate-400">Nguồn</dt><dd class="font-medium">{{ $review->source_system }} · {{ $review->source }}</dd></div>
                <div><dt class="text-xs text-slate-500 dark:text-slate-400">Số sao</dt><dd class="font-medium">{{ $review->rating ? $review->rating . '★' : '—' }} <span class="text-xs text-slate-400">({{ $sentiments[$review->sentiment] ?? $review->sentiment }})</span></dd></div>
                <div><dt class="text-xs text-slate-500 dark:text-slate-400">Lý do</dt><dd class="font-medium">{{ $review->reason_category ? ($reasons[$review->reason_category] ?? $review->reason_category) : '—' }}</dd></div>
                <div><dt class="text-xs text-slate-500 dark:text-slate-400">Ngày kinh doanh</dt><dd class="font-medium">{{ $review->business_date?->format('d/m/Y') }}</dd></div>
                <div><dt class="text-xs text-slate-500 dark:text-slate-400">Tổng điểm</dt><dd class="font-semibold">{{ $review->points_total > 0 ? '+' : '' }}{{ $review->points_total }}@if($review->capped) <span class="badge-warning ml-1">Đã bị cắt theo trần/ngày</span>@endif</dd></div>
                <div><dt class="text-xs text-slate-500 dark:text-slate-400">Mã phiên ngoài</dt><dd class="font-mono text-xs">{{ $review->external_session_id }}</dd></div>
                @if(! empty($review->issue_tags))
                <div class="sm:col-span-2"><dt class="text-xs text-slate-500 dark:text-slate-400">Vấn đề khách chọn</dt>
                    <dd class="flex flex-wrap gap-1 mt-0.5">@foreach($review->issue_tags as $tag)<span class="badge-neutral">{{ $tag }}</span>@endforeach</dd></div>
                @endif
                <div class="sm:col-span-2 rounded-xl bg-slate-50 p-4 dark:bg-slate-800/60"><dt class="text-xs font-semibold text-slate-500 dark:text-slate-400">Nhận xét của khách</dt>
                    <dd class="mt-2 whitespace-pre-line leading-relaxed text-slate-800 dark:text-slate-100">{{ $review->comment ?: 'Chưa có nhận xét.' }}</dd>
                    @if($review->comment)<p class="text-xs text-amber-600 dark:text-amber-400 mt-0.5">Nhận xét có thể chứa thông tin cá nhân do khách tự nhập — không công khai.</p>@endif
                </div>
                <div class="sm:col-span-2"><dt class="text-xs text-slate-500 dark:text-slate-400">Cờ kiểm tra</dt>
                    <dd class="flex flex-wrap gap-1 mt-0.5">
                        @forelse($review->integrity_flags ?? [] as $flag)<span class="badge-warning">{{ $flagLabels[$flag] ?? $flag }}</span>@empty<span class="text-slate-400">Không có</span>@endforelse
                    </dd></div>
                <div class="sm:col-span-2"><dt class="text-xs text-slate-500 dark:text-slate-400">Người phục vụ do PSS gửi (thô)</dt>
                    <dd class="text-sm">
                        @forelse($review->served_by_raw ?? [] as $sb)
                            <span class="inline-block mr-3"><span class="font-mono text-xs">{{ $sb['employee_code'] ?? '?' }}</span> <span class="text-xs text-slate-400">({{ $sb['role'] ?? '—' }})</span></span>
                        @empty<span class="text-slate-400">Không có</span>@endforelse
                    </dd></div>
            </dl>
        </div>
    </section>

    <section class="card self-start" aria-labelledby="reviewStateTitle">
        <div class="card-header"><h2 id="reviewStateTitle">Trạng thái xử lý</h2><p class="mt-1 text-xs font-normal text-slate-500 dark:text-slate-400">Thông tin xử lý của lượt đánh giá này.</p></div>
        <div class="card-body space-y-3 text-sm">
            <span class="{{ $statusBadge[$review->status] ?? 'badge-neutral' }}">{{ $statuses[$review->status] ?? $review->status }}</span>
            @if($isVoided)
                <div class="rounded-lg border border-red-200 dark:border-red-800/50 bg-red-50 dark:bg-red-900/10 p-3">
                    <p class="font-medium text-red-700 dark:text-red-300">Đã huỷ {{ $review->voided_at?->format('d/m/Y H:i') }} bởi {{ $review->voidedBy?->name ?? '—' }}</p>
                    <p class="mt-1 text-slate-700 dark:text-slate-300">Lý do: {{ $review->void_reason }}</p>
                </div>
            @elseif($review->status === 'unassigned')
                <p class="text-amber-700 dark:text-amber-300">Chưa xác định được người chịu điểm. {{ $canAssign ? 'Dùng nút "Gán cá nhân / đội nhóm" để quy lỗi.' : '' }}</p>
            @elseif($review->status === 'scored')
                <p class="text-emerald-700 dark:text-emerald-300">Điểm đã được áp dụng tự động.</p>
            @else
                <p class="text-slate-600 dark:text-slate-300">Đã ghi nhận, không có điểm được áp dụng.</p>
            @endif
        </div>
    </section>
</div>

<section class="card mt-5" aria-labelledby="reviewEffectsTitle">
    <div class="card-header flex flex-wrap items-center justify-between gap-3"><div><h2 id="reviewEffectsTitle">Điểm đã áp dụng ({{ $review->effects->where('points', '!=', 0)->count() }})</h2><p class="mt-1 text-xs font-normal text-slate-500 dark:text-slate-400">Nhân viên liên quan và phiếu thưởng, phạt tương ứng.</p></div><span class="rounded-lg bg-pcrm-50 px-3 py-1.5 text-xs font-semibold text-pcrm-700 dark:bg-slate-800 dark:text-pcrm-200">{{ $review->effects->count() }} bản ghi</span></div>
    <div class="card-body p-0">
        <div class="table-container border-0 rounded-none">
            <table class="table-base">
                <thead><tr>
                    <th class="table-th">Nhân viên</th>
                    <th class="table-th">Team</th>
                    <th class="table-th">Loại</th>
                    <th class="table-th text-right">Điểm</th>
                    <th class="table-th">Phiếu</th>
                </tr></thead>
                <tbody>
                @forelse($review->effects as $e)
                    <tr class="table-tr-hover">
                        <td class="table-td font-medium">{{ $e->employee?->name ?? '—' }} <span class="text-xs text-slate-400">({{ $e->employee?->code }})</span></td>
                        <td class="table-td text-sm">{{ $e->team?->name ?? '—' }}</td>
                        <td class="table-td">@if($e->points === 0)
                                <span class="badge-neutral">Ghi nhận</span>
                            @else
                                <span class="{{ $e->kind === 'penalty' ? 'badge-danger' : 'badge-success' }}">{{ $e->kind === 'penalty' ? 'Phạt' : 'Thưởng' }}</span>
                            @endif</td>
                        <td class="table-td text-right font-semibold {{ $e->points < 0 ? 'text-red-600 dark:text-red-400' : 'text-emerald-600 dark:text-emerald-400' }}">{{ $e->points > 0 ? '+' : '' }}{{ $e->points }}</td>
                        <td class="table-td text-sm">
                            @if($e->penalty)
                                @can('view-penalties')
                                    <a class="text-pcrm-600 dark:text-pcrm-400 hover:underline" href="{{ route('penalties.show', $e->penalty) }}">{{ $e->penalty->code }}</a>
                                @else
                                    {{ $e->penalty->code }}
                                @endcan
                                <span class="text-xs text-slate-400">({{ $e->penalty->status }})</span>
                            @elseif($e->reward)
                                @can('view-rewards')
                                    <a class="text-pcrm-600 dark:text-pcrm-400 hover:underline" href="{{ route('rewards.show', $e->reward) }}">{{ $e->reward->code }}</a>
                                @else
                                    {{ $e->reward->code }}
                                @endcan
                                <span class="text-xs text-slate-400">({{ $e->reward->status }})</span>
                            @else
                                <span class="text-slate-400">—</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="table-td text-center py-6 text-slate-400">Chưa có điểm nào được áp dụng</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</section>
@endsection

@push('modals')
    @if($canManage)
        @if(! $isVoided)
            @include('customer-reviews.partials.void-modal')
        @endif
        @if($canAssign)
            @include('customer-reviews.partials.assign-modal')
        @endif
    @endif
@endpush

@push('scripts')
@if($errors->any() && old('_modal'))
<script>
document.addEventListener('DOMContentLoaded', function () {
    openModal(@json(old('_modal')));
});
</script>
@endif
@endpush
