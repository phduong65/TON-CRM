@extends('layouts.admin')

@section('title', 'Xem trước Import Chấm Công')
@section('page-title', 'Xem trước Import')
@section('breadcrumb', 'Kỷ luật / Import Đi Trễ Về Sớm / Xem trước')

@section('page-subtitle')
    Kiểm tra kết quả khớp ngưỡng và chọn dòng cần tạo phiếu phạt
@endsection

@section('page-actions')
    <a href="{{ route('attendance-import.upload') }}" class="btn-ghost">
        <i class="bi bi-arrow-left"></i> Quay lại
    </a>
@endsection

@section('content')
@if ($errors->any())
    <div class="alert alert-danger mb-4 flex gap-2 items-start" role="alert">
        <i class="bi bi-exclamation-triangle-fill mt-0.5 shrink-0" aria-hidden="true"></i>
        <ul class="text-sm space-y-1">
            @foreach ($errors->all() as $e) <li>{{ $e }}</li> @endforeach
        </ul>
    </div>
@endif

{{-- Stats bar --}}
@php
    $totalRows    = count($results);
    $matchedRows  = collect($results)->filter(fn($r) => $r['employee'] !== null)->count();
    $noMatchRows  = $totalRows - $matchedRows;
    $lateRows     = collect($results)->filter(fn($r) => $r['matched_late_rule'] !== null)->count();
    $earlyRows    = collect($results)->filter(fn($r) => $r['matched_early_rule'] !== null)->count();
    $noRuleRows   = collect($results)->filter(fn($r) => !$r['matched_late_rule'] && !$r['matched_early_rule'])->count();
    $totalPenalties = collect($results)->sum(fn($r) =>
        ($r['employee'] && $r['matched_late_rule']  ? 1 : 0) +
        ($r['employee'] && $r['matched_early_rule'] ? 1 : 0)
    );
    $stats = [
        ['Tổng dòng', $totalRows, 'icon-chip-neutral', 'bi-list-ul'],
        ['Khớp nhân viên', $matchedRows, 'icon-chip-success', 'bi-person-check'],
        ['Dòng đi trễ', $lateRows, 'icon-chip-warning', 'bi-clock-history'],
        ['Dòng về sớm', $earlyRows, 'icon-chip-warning', 'bi-box-arrow-right'],
        ['Phiếu sẽ tạo', $totalPenalties, 'icon-chip-primary', 'bi-file-earmark-text'],
    ];
@endphp

<div class="grid grid-cols-2 sm:grid-cols-5 gap-3 mb-5">
    @foreach ($stats as [$statLabel, $statValue, $statChip, $statIcon])
        <div class="card p-4 flex items-center gap-3 {{ $loop->last ? 'col-span-2 sm:col-span-1' : '' }}">
            <span class="icon-chip {{ $statChip }}" aria-hidden="true"><i class="bi {{ $statIcon }}"></i></span>
            <div class="min-w-0">
                <p class="text-xl font-semibold text-slate-900 dark:text-white tabular-nums leading-tight">{{ $statValue }}</p>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5 truncate">{{ $statLabel }}</p>
            </div>
        </div>
    @endforeach
</div>

@if(count($results) === 0)
    <div class="card">
        <x-empty-state icon="bi-inbox" title="Không có dòng nào khớp với ngưỡng phạt đang hoạt động.">
            <a href="{{ route('attendance-import.rules.index') }}" class="btn-secondary">Điều chỉnh ngưỡng</a>
        </x-empty-state>
    </div>
@else
<form action="{{ route('attendance-import.confirm') }}" method="POST" id="confirmForm">
    @csrf
    <input type="hidden" name="token" value="{{ $token }}">

    <div class="card">
        {{-- Toolbar --}}
        <div class="px-4 py-3 border-b border-slate-100 dark:border-slate-700 flex items-center justify-between gap-3 flex-wrap">
            <div class="flex items-center gap-3">
                <label for="selectAll" class="flex items-center gap-2 cursor-pointer text-sm text-slate-700 dark:text-slate-300">
                    <input type="checkbox" id="selectAll" class="rounded border-slate-300 dark:border-slate-600" onchange="toggleSelectAll(this)" checked>
                    Chọn tất cả
                </label>
                <span id="selectedCount" class="text-xs text-slate-500 dark:text-slate-400 tabular-nums">({{ $totalPenalties }} đã chọn)</span>
            </div>
            <div class="flex gap-2 flex-wrap" role="group" aria-label="Lọc dòng">
                <button type="button" onclick="filterRows('all', this)" aria-pressed="true"
                        class="filter-btn btn-secondary btn-sm aria-pressed:border-pcrm-500 aria-pressed:bg-pcrm-50 aria-pressed:text-pcrm-700 dark:aria-pressed:bg-pcrm-900/30 dark:aria-pressed:text-pcrm-300">
                    Tất cả ({{ $totalRows }})
                </button>
                @if($lateRows)
                <button type="button" onclick="filterRows('late', this)" aria-pressed="false"
                        class="filter-btn btn-secondary btn-sm aria-pressed:border-pcrm-500 aria-pressed:bg-pcrm-50 aria-pressed:text-pcrm-700 dark:aria-pressed:bg-pcrm-900/30 dark:aria-pressed:text-pcrm-300">
                    Đi trễ ({{ $lateRows }})
                </button>
                @endif
                @if($earlyRows)
                <button type="button" onclick="filterRows('early', this)" aria-pressed="false"
                        class="filter-btn btn-secondary btn-sm aria-pressed:border-pcrm-500 aria-pressed:bg-pcrm-50 aria-pressed:text-pcrm-700 dark:aria-pressed:bg-pcrm-900/30 dark:aria-pressed:text-pcrm-300">
                    Về sớm ({{ $earlyRows }})
                </button>
                @endif
                @if($noMatchRows)
                <button type="button" onclick="filterRows('nomatch', this)" aria-pressed="false"
                        class="filter-btn btn-secondary btn-sm text-red-600 dark:text-red-400 aria-pressed:border-pcrm-500 aria-pressed:bg-pcrm-50 dark:aria-pressed:bg-pcrm-900/30">
                    Không khớp NV ({{ $noMatchRows }})
                </button>
                @endif
            </div>
        </div>

        <div class="card-body p-0">
            <div class="table-container border-0 rounded-none">
                <table class="table-base">
                    <thead>
                        <tr>
                            <th class="table-th w-10"><span class="sr-only">Chọn</span></th>
                            <th class="table-th" data-mcard-title>Nhân viên</th>
                            <th class="table-th">Ngày / Ca</th>
                            <th class="table-th text-center">Phút</th>
                            <th class="table-th">Ngưỡng khớp</th>
                            <th class="table-th">Vi phạm áp dụng</th>
                            <th class="table-th text-center">Điểm</th>
                            <th class="table-th text-center">Trạng thái</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($results as $i => $row)
                        @php
                            $hasEmployee = $row['employee'] !== null;
                            $kinds = [];
                            if ($row['matched_late_rule'])  $kinds[] = ['late', $row['matched_late_rule'], $row['late_minutes'], 'badge-warning', 'bi-clock-history'];
                            if ($row['matched_early_rule']) $kinds[] = ['early', $row['matched_early_rule'], $row['early_minutes'], 'badge-info', 'bi-box-arrow-right'];
                        @endphp

                        @foreach ($kinds as [$kind, $rule, $minutes, $minBadge, $minIcon])
                        <tr class="table-tr-hover row-item {{ !$hasEmployee ? 'opacity-60' : '' }}"
                            data-types="all {{ $kind }} {{ !$hasEmployee ? 'nomatch' : '' }}">
                            <td class="table-td text-center">
                                @if($hasEmployee)
                                    <input type="checkbox" name="selected_rows[]" value="{{ $i }}_{{ $kind }}"
                                           class="row-check rounded border-slate-300 dark:border-slate-600" checked onchange="updateCount()"
                                           aria-label="Chọn dòng {{ $row['employee_code'] }} {{ $row['date'] }}">
                                @else
                                    <span class="text-slate-400" title="Không tìm thấy NV">—</span>
                                @endif
                            </td>
                            <td class="table-td">
                                <div class="font-medium text-slate-900 dark:text-slate-100">
                                    {{ $hasEmployee ? $row['employee']->name : $row['employee_name'] }}
                                </div>
                                <div class="text-xs font-mono text-slate-500 dark:text-slate-400">{{ $row['employee_code'] }}</div>
                            </td>
                            <td class="table-td text-xs text-slate-600 dark:text-slate-300">
                                {{ $row['date'] }}<br>
                                <span class="text-slate-500 dark:text-slate-400">{{ $row['shift'] }}</span>
                            </td>
                            <td class="table-td text-center">
                                <span class="badge {{ $minBadge }} tabular-nums">
                                    <i class="bi {{ $minIcon }}" aria-hidden="true"></i>
                                    {{ $minutes }}'
                                </span>
                            </td>
                            <td class="table-td text-xs text-slate-600 dark:text-slate-300">
                                {{ $rule->label ?: $rule->getRangeLabel() }}
                            </td>
                            <td class="table-td text-xs text-slate-900 dark:text-slate-100">
                                {{ $rule->violation->name ?? '—' }}
                            </td>
                            <td class="table-td text-center tabular-nums">
                                @if($rule->violation?->points_deducted)
                                    <span class="text-xs font-semibold text-red-600 dark:text-red-400">
                                        −{{ $rule->violation->points_deducted }}
                                    </span>
                                @else
                                    <span class="text-xs text-slate-400">—</span>
                                @endif
                            </td>
                            <td class="table-td text-center">
                                @if($hasEmployee)
                                    <span class="badge badge-warning">Sẵn sàng</span>
                                @else
                                    <span class="badge badge-danger">Không tìm thấy NV</span>
                                @endif
                            </td>
                        </tr>
                        @endforeach

                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Footer --}}
        <div class="card-footer flex items-center justify-between gap-4 flex-wrap">
            <p class="text-sm text-slate-600 dark:text-slate-300">
                Đã chọn <strong id="confirmCount" class="text-slate-900 dark:text-white tabular-nums">{{ $totalPenalties }}</strong> phiếu phạt
                — trạng thái <span class="badge badge-warning">Chờ duyệt</span>
            </p>
            <div class="flex gap-3">
                <a href="{{ route('attendance-import.upload') }}" class="btn-ghost">
                    <i class="bi bi-x-lg"></i> Huỷ
                </a>
                <button type="submit" id="submitBtn" class="btn-primary">
                    <i class="bi bi-check2-circle"></i>
                    <span>Tạo phiếu phạt</span>
                </button>
            </div>
        </div>
    </div>
</form>
@endif

<script>
function filterRows(type, btn) {
    document.querySelectorAll('.row-item').forEach(row => {
        const types = (row.getAttribute('data-types') || '').split(' ');
        row.style.display = (type === 'all' || types.includes(type)) ? '' : 'none';
    });
    document.querySelectorAll('.filter-btn').forEach(b => b.setAttribute('aria-pressed', 'false'));
    btn.setAttribute('aria-pressed', 'true');
}

function toggleSelectAll(cb) {
    document.querySelectorAll('.row-check').forEach(c => {
        if (c.closest('tr').style.display !== 'none') c.checked = cb.checked;
    });
    updateCount();
}

function updateCount() {
    const checked = document.querySelectorAll('.row-check:checked').length;
    document.getElementById('selectedCount').textContent = `(${checked} đã chọn)`;
    document.getElementById('confirmCount').textContent = checked;
    const all = [...document.querySelectorAll('.row-check')];
    const allChecked = all.every(c => c.checked);
    document.getElementById('selectAll').indeterminate = !allChecked && all.some(c => c.checked);
    document.getElementById('selectAll').checked = allChecked;
    document.getElementById('submitBtn').disabled = checked === 0;
}

document.addEventListener('DOMContentLoaded', updateCount);
</script>
@endsection
