@extends('layouts.admin')

@section('title', 'Đánh giá khách')
@section('page-title', 'Đánh giá khách')
@section('breadcrumb', 'Kỷ luật / Đánh giá khách')

@section('page-subtitle')
    Đánh giá của khách từ PSS (qua n8n) và điểm thưởng/phạt tự động theo từng đánh giá
@endsection

@php
    $filterKeys = ['branch_id', 'month', 'date', 'sentiment', 'status', 'employee_id', 'reason'];
    $filterActive = request()->anyFilled($filterKeys);
    $onUnassignedTab = request('status') === 'unassigned';
    $sentimentBadge = ['good' => 'badge-success', 'neutral' => 'badge-neutral', 'bad' => 'badge-danger', 'no_scan' => 'badge-warning'];
    $statusBadge = ['scored' => 'badge-success', 'recorded_no_points' => 'badge-neutral', 'unassigned' => 'badge-warning', 'duplicate_session' => 'badge-neutral', 'voided' => 'badge-danger'];
@endphp

@section('content')
    @if(! empty($filterErrors))
        <div class="rounded-lg border border-amber-200 dark:border-amber-800/50 bg-amber-50 dark:bg-amber-900/10 p-3 mb-4 text-sm text-amber-800 dark:text-amber-300" role="alert" data-filter-errors>
            Một số bộ lọc không hợp lệ nên đã bị bỏ qua:
            <ul class="list-disc pl-5 mt-1">@foreach($filterErrors as $msg)<li>{{ $msg }}</li>@endforeach</ul>
        </div>
    @endif

    <section class="mb-5 grid gap-3 sm:grid-cols-2" aria-label="Tổng quan đánh giá">
        <div class="rounded-2xl bg-pcrm-800 p-5 text-white"><div class="flex items-center justify-between gap-3"><p class="text-sm font-semibold">Đánh giá trong danh sách</p><span class="flex h-10 w-10 items-center justify-center rounded-xl bg-white/15 text-white"><i class="bi bi-chat-left-text" aria-hidden="true"></i></span></div><p class="mt-2 text-3xl font-bold tabular-nums">{{ $reviews->total() }}</p><p class="mt-1 text-xs text-white/85">Kết quả theo bộ lọc hiện tại</p></div>
        <div class="rounded-2xl bg-amber-800 p-5 text-white"><div class="flex items-center justify-between gap-3"><p class="text-sm font-semibold">Chờ quy lỗi</p><span class="flex h-10 w-10 items-center justify-center rounded-xl bg-white/15 text-white"><i class="bi bi-exclamation-circle" aria-hidden="true"></i></span></div><p class="mt-2 text-3xl font-bold tabular-nums">{{ $unassignedCount }}</p><p class="mt-1 text-xs text-white/85">Tổng trong phạm vi được phép xem</p></div>
    </section>

    {{-- Tab nhanh --}}
    <div class="flex flex-wrap items-center gap-2 mb-4" role="tablist" aria-label="Lọc nhanh theo trạng thái">
        <a href="{{ route('customer-reviews.index', request()->except(['status', 'page'])) }}"
           class="{{ $onUnassignedTab ? 'btn-secondary' : 'btn-primary' }} h-9 text-sm" role="tab" aria-selected="{{ $onUnassignedTab ? 'false' : 'true' }}">
            Tất cả
        </a>
        <a href="{{ route('customer-reviews.index', array_merge(request()->except(['page']), ['status' => 'unassigned'])) }}"
           class="{{ $onUnassignedTab ? 'btn-primary' : 'btn-secondary' }} h-9 text-sm" role="tab" aria-selected="{{ $onUnassignedTab ? 'true' : 'false' }}">
            <i class="bi bi-exclamation-circle" aria-hidden="true"></i> Chưa quy lỗi
            <span class="badge-warning ml-1" data-unassigned-count>{{ $unassignedCount }}</span>
        </a>
    </div>

    <div class="card overflow-hidden">
        <div class="flex flex-wrap items-start justify-between gap-3 border-b border-slate-100 px-5 py-4 dark:border-slate-700 sm:px-6"><div><h2 class="text-base font-bold text-slate-900 dark:text-white">Danh sách đánh giá</h2><p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Theo dõi nội dung, trạng thái và điểm từ từng lượt đánh giá.</p></div><span class="rounded-lg bg-pcrm-50 px-3 py-1.5 text-xs font-semibold tabular-nums text-pcrm-700 dark:bg-slate-800 dark:text-pcrm-200">{{ $reviews->total() }} kết quả</span></div>
        <div class="border-b border-slate-100 bg-slate-50/60 px-5 py-4 dark:border-slate-700 dark:bg-slate-800/30 sm:px-6">
            <form action="{{ route('customer-reviews.index') }}" method="GET" class="flex flex-wrap items-end gap-2">
                <div class="w-[calc(50%-0.25rem)] sm:w-44">
                    <label for="crBranch" class="block text-xs font-medium text-slate-500 dark:text-slate-400 mb-1">Chi nhánh</label>
                    <select id="crBranch" name="branch_id" class="form-input h-9 text-sm w-full">
                        <option value="">Tất cả</option>
                        @foreach($branches as $b)
                            <option value="{{ $b->id }}" @selected((string) request('branch_id') === (string) $b->id)>{{ $b->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="w-[calc(50%-0.25rem)] sm:w-36">
                    <label for="crMonth" class="block text-xs font-medium text-slate-500 dark:text-slate-400 mb-1">Tháng</label>
                    <input id="crMonth" type="month" name="month" value="{{ request('month') }}" class="form-input h-9 text-sm w-full">
                </div>
                <div class="w-[calc(50%-0.25rem)] sm:w-40">
                    <label for="crDate" class="block text-xs font-medium text-slate-500 dark:text-slate-400 mb-1">Ngày (kinh doanh)</label>
                    <input id="crDate" type="date" name="date" value="{{ request('date') }}" class="form-input h-9 text-sm w-full">
                </div>
                <div class="w-[calc(50%-0.25rem)] sm:w-36">
                    <label for="crSentiment" class="block text-xs font-medium text-slate-500 dark:text-slate-400 mb-1">Đánh giá</label>
                    <select id="crSentiment" name="sentiment" class="form-input h-9 text-sm w-full">
                        <option value="">Tất cả</option>
                        @foreach($sentiments as $k => $label)
                            <option value="{{ $k }}" @selected(request('sentiment') === $k)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="w-[calc(50%-0.25rem)] sm:w-44">
                    <label for="crStatus" class="block text-xs font-medium text-slate-500 dark:text-slate-400 mb-1">Trạng thái</label>
                    <select id="crStatus" name="status" class="form-input h-9 text-sm w-full">
                        <option value="">Tất cả</option>
                        @foreach($statuses as $k => $label)
                            <option value="{{ $k }}" @selected(request('status') === $k)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="w-[calc(50%-0.25rem)] sm:w-40">
                    <label for="crReason" class="block text-xs font-medium text-slate-500 dark:text-slate-400 mb-1">Lý do</label>
                    <select id="crReason" name="reason" class="form-input h-9 text-sm w-full">
                        <option value="">Tất cả</option>
                        @foreach($reasons as $k => $label)
                            <option value="{{ $k }}" @selected(request('reason') === $k)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="min-w-56 flex-1 sm:flex-none sm:w-64">
                    <x-employee-combobox name="employee_id" :employees="$employees" :selected="request('employee_id')" label="Nhân viên bị tính điểm" :compact="true" />
                </div>
                <div class="flex items-end gap-2">
                    <button type="submit" class="btn-primary h-9 px-4 text-sm gap-1.5"><i class="bi bi-funnel text-xs" aria-hidden="true"></i> Lọc</button>
                    @if($filterActive)
                        <a aria-label="Xóa bộ lọc" href="{{ route('customer-reviews.index') }}" class="btn-secondary h-9 px-3 inline-flex items-center text-sm"><i class="bi bi-x text-sm" aria-hidden="true"></i></a>
                    @endif
                </div>
            </form>
        </div>

        <div class="card-body p-0">
            <div class="table-container border-0 rounded-none">
                <table class="table-base">
                    <thead>
                        <tr>
                            <x-th-sort column="reference_code" label="Mã" />
                            <x-th-sort column="occurred_at" label="Thời điểm" />
                            <x-th-sort column="branch" label="Chi nhánh / Bàn" />
                            <x-th-sort column="rating" label="Sao" class="text-center" />
                            <x-th-sort column="reason" label="Lý do" />
                            <th class="table-th">Nhân viên bị tính điểm</th>
                            <x-th-sort column="points" label="Điểm" class="text-right" />
                            <x-th-sort column="status" label="Trạng thái" class="text-center" />
                            <th class="table-th text-center">Chi tiết</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($reviews as $r)
                        <tr class="table-tr-hover">
                            <td class="table-td font-mono text-xs"><a href="{{ route('customer-reviews.show', $r) }}" class="font-semibold text-pcrm-700 hover:underline dark:text-pcrm-300">{{ $r->reference_code }}</a></td>
                            <td class="table-td text-sm whitespace-nowrap">{{ $r->occurred_at?->format('d/m/Y H:i') }}</td>
                            <td class="table-td text-sm">
                                <div class="font-medium">{{ $r->branch?->name ?? ($r->branch_code_raw ? $r->branch_code_raw . ' (không khớp)' : '—') }}</div>
                                <div class="text-xs text-slate-500 dark:text-slate-400">Bàn {{ $r->table_label ?: '—' }}</div>
                            </td>
                            <td class="table-td text-center">
                                @if($r->rating)
                                    <span class="{{ $sentimentBadge[$r->sentiment] ?? 'badge-neutral' }}">{{ $r->rating }}★</span>
                                @else
                                    <span class="{{ $sentimentBadge[$r->sentiment] ?? 'badge-neutral' }}">{{ $sentiments[$r->sentiment] ?? $r->sentiment }}</span>
                                @endif
                            </td>
                            <td class="table-td text-sm">{{ $r->reason_category ? ($reasons[$r->reason_category] ?? $r->reason_category) : '—' }}</td>
                            <td class="table-td text-sm whitespace-normal min-w-[160px]">
                                @forelse($r->effects->where('points', '!=', 0) as $e)
                                    <div>{{ $e->employee?->name ?? '—' }} <span class="text-xs text-slate-400">({{ $e->employee?->code }})</span></div>
                                @empty
                                    <span class="text-slate-400">—</span>
                                @endforelse
                            </td>
                            <td class="table-td text-right font-semibold">
                                @if($r->points_total < 0)
                                    <span class="text-red-600 dark:text-red-400">{{ $r->points_total }}</span>
                                @elseif($r->points_total > 0)
                                    <span class="text-emerald-600 dark:text-emerald-400">+{{ $r->points_total }}</span>
                                @else
                                    <span class="text-slate-400">0</span>
                                @endif
                                @if($r->capped) <i class="bi bi-hourglass-bottom text-amber-500" title="Đã bị cắt theo trần điểm/ngày" aria-label="Đã bị cắt theo trần điểm/ngày"></i> @endif
                            </td>
                            <td class="table-td text-center"><span class="{{ $statusBadge[$r->status] ?? 'badge-neutral' }}">{{ $statuses[$r->status] ?? $r->status }}</span></td>
                            <td class="table-td text-center">
                                <a href="{{ route('customer-reviews.show', $r) }}" class="btn-ghost btn-sm text-pcrm-600 dark:text-pcrm-400" title="Xem chi tiết" aria-label="Xem chi tiết {{ $r->reference_code }}">
                                    <i class="bi bi-eye" aria-hidden="true"></i>
                                </a>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="9" class="table-td text-center py-8 text-slate-400">
                                <i class="bi bi-chat-left-text text-3xl mb-2 block opacity-40" aria-hidden="true"></i>
                                <p>{{ $onUnassignedTab ? 'Không có đánh giá nào đang chờ quy lỗi' : 'Chưa có đánh giá nào' }}</p>
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @if($reviews->hasPages())
        <div class="card-footer">{{ $reviews->links() }}</div>
        @endif
    </div>
@endsection
