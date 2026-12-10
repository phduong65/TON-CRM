@extends('layouts.admin')
@section('title', 'Ngưỡng phạt tự động')
@section('page-title', 'Ngưỡng phạt tự động')
@section('breadcrumb', 'Thưởng phạt / Ngưỡng phạt')
@section('page-subtitle', 'Thiết lập quy tắc xử lý đi trễ và về sớm')
@section('page-actions')
    <button type="button" onclick="openModal('createRuleModal')" class="btn-primary"><i class="bi bi-plus-lg" aria-hidden="true"></i> Thêm ngưỡng</button>
@endsection
@section('content')
@if ($errors->any())
    <div class="alert alert-danger mb-4 flex gap-2.5 items-start" role="alert">
        <i class="bi bi-exclamation-triangle-fill mt-0.5 shrink-0" aria-hidden="true"></i>
        <ul class="text-sm space-y-1">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

@php
    $allRules = $lateRules->concat($earlyRules);
    $activeCount = $allRules->where('is_active', true)->count();
@endphp
<div class="mb-5 grid grid-cols-1 gap-3 sm:grid-cols-3">
    @foreach([
        ['Tổng ngưỡng', $allRules->count(), 'bi-sliders', 'bg-blue-800', 'Tất cả quy tắc đã thiết lập'],
        ['Đang hoạt động', $activeCount, 'bi-check-circle', 'bg-emerald-800', 'Được áp dụng khi khớp'],
        ['Tạm dừng', $allRules->count() - $activeCount, 'bi-pause-circle', 'bg-slate-700', 'Chưa áp dụng'],
    ] as [$label, $value, $icon, $color, $description])
        <div class="{{ $color }} rounded-xl p-4 text-white shadow-sm">
            <div class="flex items-center gap-2 text-xs font-semibold"><span class="flex h-8 w-8 items-center justify-center rounded-lg bg-white/15"><i class="bi {{ $icon }}" aria-hidden="true"></i></span>{{ $label }}</div>
            <p class="mt-2 text-2xl font-bold tabular-nums">{{ $value }}</p><p class="mt-1 text-xs text-white/80">{{ $description }}</p>
        </div>
    @endforeach
</div>

<div class="grid grid-cols-1 items-start gap-4 xl:grid-cols-2">
    @foreach([
        ['Đi trễ', $lateRules, 'bi-clock-history', 'bg-amber-800', 'Chưa có ngưỡng đi trễ'],
        ['Về sớm', $earlyRules, 'bi-box-arrow-right', 'bg-blue-800', 'Chưa có ngưỡng về sớm'],
    ] as [$ruleTitle, $ruleList, $ruleIcon, $headerColor, $ruleEmpty])
        <section class="card overflow-hidden">
            <div class="{{ $headerColor }} flex items-center gap-3 px-5 py-4 text-white">
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-white/15 text-lg"><i class="bi {{ $ruleIcon }}" aria-hidden="true"></i></span>
                <div class="min-w-0 flex-1"><h2 class="font-bold">{{ $ruleTitle }}</h2><p class="mt-1 text-xs text-white/80">{{ $ruleList->where('is_active', true)->count() }} đang hoạt động</p></div>
                <span class="rounded-full bg-white/15 px-3 py-1 text-xs font-semibold tabular-nums">{{ $ruleList->count() }} ngưỡng</span>
            </div>
            @if($ruleList->isEmpty())
                <div class="flex min-h-44 flex-col items-center justify-center px-5 py-7 text-center">
                    <span class="flex h-11 w-11 items-center justify-center rounded-xl bg-slate-100 text-slate-400 dark:bg-slate-700"><i class="bi {{ $ruleIcon }} text-lg" aria-hidden="true"></i></span>
                    <p class="mt-3 text-sm font-semibold text-slate-700 dark:text-slate-200">{{ $ruleEmpty }}</p>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Thêm quy tắc để áp dụng cho nhóm này.</p>
                    <button type="button" onclick="openModal('createRuleModal')" class="btn-secondary btn-sm mt-4"><i class="bi bi-plus-lg" aria-hidden="true"></i> Thêm ngưỡng</button>
                </div>
            @else
                <div class="space-y-3 p-4">
                    @foreach($ruleList as $rule)
                        <article class="rounded-xl border border-slate-200 bg-slate-50/60 p-4 dark:border-slate-700 dark:bg-slate-900/30">
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div class="min-w-0 flex-1">
                                    <div class="flex flex-wrap items-center gap-2"><h3 class="text-sm font-bold text-slate-900 dark:text-slate-100">{{ $rule->label ?: $rule->getRangeLabel() }}</h3><span class="badge {{ $rule->is_active ? 'badge-success' : 'badge-neutral' }}">{{ $rule->is_active ? 'Đang hoạt động' : 'Tạm dừng' }}</span></div>
                                    <p class="mt-1.5 text-xs text-slate-500 dark:text-slate-400"><i class="bi bi-clock mr-1" aria-hidden="true"></i>{{ $rule->getRangeLabel() }}</p>
                                </div>
                                @if($rule->violation?->points_deducted)<span class="badge badge-danger shrink-0 tabular-nums">-{{ $rule->violation->points_deducted }} điểm</span>@endif
                            </div>
                            <div class="mt-3 flex flex-wrap items-center justify-between gap-2 border-t border-slate-200 pt-3 dark:border-slate-700">
                                <p class="min-w-0 text-xs text-slate-600 dark:text-slate-300"><span class="text-slate-400">Vi phạm áp dụng:</span> {{ $rule->violation->name ?? '—' }}</p>
                                <div class="flex shrink-0 items-center gap-1">
                                    <button type="button" onclick="openEditRuleModal({{ $rule->id }}, {{ $rule->toJson() }})" class="btn-ghost btn-sm" title="Chỉnh sửa" aria-label="Chỉnh sửa ngưỡng"><i class="bi bi-pencil" aria-hidden="true"></i></button>
                                    <form action="{{ route('attendance-import.rules.toggle', $rule) }}" method="POST" class="inline">@csrf @method('PATCH')<button type="submit" class="btn-ghost btn-sm" title="{{ $rule->is_active ? 'Tắt' : 'Bật' }}" aria-label="{{ $rule->is_active ? 'Tắt ngưỡng' : 'Bật ngưỡng' }}"><i class="bi bi-{{ $rule->is_active ? 'toggle-on text-emerald-600 dark:text-emerald-400' : 'toggle-off text-slate-400' }} text-lg" aria-hidden="true"></i></button></form>
                                    <button type="button" onclick="confirmDeleteRule({{ $rule->id }}, '{{ route('attendance-import.rules.destroy', $rule) }}')" class="btn-ghost btn-sm text-red-600 dark:text-red-400" title="Xoá" aria-label="Xoá ngưỡng"><i class="bi bi-trash3" aria-hidden="true"></i></button>
                                </div>
                            </div>
                        </article>
                    @endforeach
                </div>
            @endif
        </section>
    @endforeach
</div>
<div class="mt-4 flex items-start gap-2 rounded-xl border border-slate-200 bg-white px-4 py-3 text-xs leading-relaxed text-slate-500 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-400">
    <i class="bi bi-info-circle mt-0.5 shrink-0 text-pcrm-600" aria-hidden="true"></i>
    <p>Mỗi dòng khớp ngưỡng có <strong>min ≤ thực tế ≤ max</strong> phút. Khi nhiều ngưỡng khớp, ngưỡng đặc thù hơn (min lớn hơn) được ưu tiên.</p>
</div>

{{-- Create Rule Modal --}}
<x-modal id="createRuleModal" title="Thêm ngưỡng phạt" icon="bi-plus-lg"
         :action="route('attendance-import.rules.store')" submit="Thêm ngưỡng">
    <input type="hidden" name="_modal" value="createRuleModal">
    <div>
        <span class="form-label">Loại vi phạm <span class="text-red-600 dark:text-red-400">*</span></span>
        <div class="grid grid-cols-2 gap-2 mt-1" role="radiogroup" aria-label="Loại vi phạm">
            <label class="flex items-center gap-2 px-3 py-2.5 border rounded-lg cursor-pointer text-sm border-slate-200 dark:border-slate-700 has-[:checked]:border-pcrm-500 has-[:checked]:bg-pcrm-50 dark:has-[:checked]:bg-pcrm-900/20 has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-pcrm-600">
                <input type="radio" name="type" value="late" class="accent-pcrm-600" checked>
                <i class="bi bi-clock-history text-slate-500 dark:text-slate-400" aria-hidden="true"></i>
                <span>Đi trễ</span>
            </label>
            <label class="flex items-center gap-2 px-3 py-2.5 border rounded-lg cursor-pointer text-sm border-slate-200 dark:border-slate-700 has-[:checked]:border-pcrm-500 has-[:checked]:bg-pcrm-50 dark:has-[:checked]:bg-pcrm-900/20 has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-pcrm-600">
                <input type="radio" name="type" value="early" class="accent-pcrm-600">
                <i class="bi bi-box-arrow-right text-slate-500 dark:text-slate-400" aria-hidden="true"></i>
                <span>Về sớm</span>
            </label>
        </div>
    </div>

    <div class="grid grid-cols-2 gap-3">
        <div>
            <label for="createRuleMin" class="form-label">Từ <span class="text-slate-500 font-normal">(phút, bao gồm)</span> <span class="text-red-600 dark:text-red-400">*</span></label>
            <input type="number" id="createRuleMin" name="min_minutes" min="1" value="{{ old('min_minutes', 1) }}"
                   class="form-input" placeholder="VD: 1">
            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Tối thiểu bao nhiêu phút</p>
        </div>
        <div>
            <label for="createRuleMax" class="form-label">Đến <span class="text-slate-500 font-normal">(phút, bao gồm)</span></label>
            <input type="number" id="createRuleMax" name="max_minutes" min="1" value="{{ old('max_minutes') }}"
                   class="form-input" placeholder="Trống = không giới hạn">
        </div>
    </div>

    <div>
        <label for="createRuleViolation" class="form-label">Vi phạm áp dụng <span class="text-red-600 dark:text-red-400">*</span></label>
        <select id="createRuleViolation" name="violation_id" class="form-input">
            <option value="">Chọn vi phạm...</option>
            @foreach($violations as $v)
                <option value="{{ $v->id }}" {{ old('violation_id') == $v->id ? 'selected' : '' }}>
                    {{ $v->name }}
                    @if($v->points_deducted) (-{{ $v->points_deducted }} điểm) @endif
                    @if($v->money_deducted > 0) +{{ number_format($v->money_deducted) }}đ @endif
                </option>
            @endforeach
        </select>
    </div>

    <div>
        <label for="createRuleLabel" class="form-label">Nhãn hiển thị <span class="text-slate-500 font-normal">(tuỳ chọn)</span></label>
        <input type="text" id="createRuleLabel" name="label" value="{{ old('label') }}"
               class="form-input" placeholder="VD: Đi trễ dưới 15 phút">
    </div>
</x-modal>

{{-- Edit Rule Modal (action gán bằng JS lúc mở) --}}
<div id="editRuleModal" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-2 sm:p-4"
     onclick="if(event.target===this)closeModal('editRuleModal')">
    <div class="pcrm-dialog max-w-lg" role="dialog" aria-modal="true" aria-labelledby="editRuleTitle">
        <div class="pcrm-dialog-head">
            <span class="pcrm-dialog-icon icon-chip-primary" aria-hidden="true"><i class="bi bi-pencil"></i></span>
            <div class="min-w-0 flex-1">
                <h3 id="editRuleTitle" class="pcrm-dialog-title">Chỉnh sửa ngưỡng</h3>
            </div>
            <button type="button" onclick="closeModal('editRuleModal')" class="pcrm-dialog-close" aria-label="Đóng">
                <i class="bi bi-x-lg" aria-hidden="true"></i>
            </button>
        </div>
        <form id="editRuleForm" action="" method="POST" class="pcrm-dialog-form">
            <input type="hidden" name="_modal" value="editRuleModal">
            <input type="hidden" name="_rule_id" id="editRuleId" value="{{ old('_rule_id') }}">
            @csrf @method('PUT')

            <div class="pcrm-dialog-body">
                <div>
                    <span class="form-label">Loại vi phạm <span class="text-red-600 dark:text-red-400">*</span></span>
                    <div class="grid grid-cols-2 gap-2 mt-1" role="radiogroup" aria-label="Loại vi phạm">
                        <label id="editTypeLate" class="flex items-center gap-2 px-3 py-2.5 border rounded-lg cursor-pointer text-sm border-slate-200 dark:border-slate-700 has-[:checked]:border-pcrm-500 has-[:checked]:bg-pcrm-50 dark:has-[:checked]:bg-pcrm-900/20 has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-pcrm-600">
                            <input type="radio" name="type" value="late" id="editTypeLateRadio" class="accent-pcrm-600">
                            <i class="bi bi-clock-history text-slate-500 dark:text-slate-400" aria-hidden="true"></i>
                            <span>Đi trễ</span>
                        </label>
                        <label id="editTypeEarly" class="flex items-center gap-2 px-3 py-2.5 border rounded-lg cursor-pointer text-sm border-slate-200 dark:border-slate-700 has-[:checked]:border-pcrm-500 has-[:checked]:bg-pcrm-50 dark:has-[:checked]:bg-pcrm-900/20 has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-pcrm-600">
                            <input type="radio" name="type" value="early" id="editTypeEarlyRadio" class="accent-pcrm-600">
                            <i class="bi bi-box-arrow-right text-slate-500 dark:text-slate-400" aria-hidden="true"></i>
                            <span>Về sớm</span>
                        </label>
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label for="editMinMinutes" class="form-label">Từ <span class="text-slate-500 font-normal">(phút)</span> <span class="text-red-600 dark:text-red-400">*</span></label>
                        <input type="number" id="editMinMinutes" name="min_minutes" min="1" class="form-input">
                    </div>
                    <div>
                        <label for="editMaxMinutes" class="form-label">Đến <span class="text-slate-500 font-normal">(phút)</span></label>
                        <input type="number" id="editMaxMinutes" name="max_minutes" min="1" class="form-input"
                               placeholder="Trống = không giới hạn">
                    </div>
                </div>

                <div>
                    <label for="editViolationId" class="form-label">Vi phạm áp dụng <span class="text-red-600 dark:text-red-400">*</span></label>
                    <select id="editViolationId" name="violation_id" class="form-input">
                        <option value="">Chọn vi phạm...</option>
                        @foreach($violations as $v)
                            <option value="{{ $v->id }}">
                                {{ $v->name }}
                                @if($v->points_deducted) (-{{ $v->points_deducted }} điểm) @endif
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="editLabel" class="form-label">Nhãn hiển thị <span class="text-slate-500 font-normal">(tuỳ chọn)</span></label>
                    <input type="text" id="editLabel" name="label" class="form-input" placeholder="VD: Đi trễ dưới 15 phút">
                </div>
            </div>

            <div class="pcrm-dialog-foot justify-end">
                <div class="flex items-center gap-2">
                    <button type="button" onclick="closeModal('editRuleModal')" class="btn-secondary">Hủy</button>
                    <button type="submit" class="btn-primary"><i class="bi bi-check2" aria-hidden="true"></i> Lưu thay đổi</button>
                </div>
            </div>
        </form>
    </div>
</div>

{{-- Delete confirm modal --}}
<div id="deleteRuleModal" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-2 sm:p-4"
     onclick="if(event.target===this)closeModal('deleteRuleModal')">
    <div class="pcrm-dialog max-w-sm" role="dialog" aria-modal="true" aria-labelledby="deleteRuleTitle">
        <div class="pcrm-dialog-head">
            <span class="pcrm-dialog-icon icon-chip-danger" aria-hidden="true"><i class="bi bi-trash3"></i></span>
            <div class="min-w-0 flex-1">
                <h3 id="deleteRuleTitle" class="pcrm-dialog-title">Xoá ngưỡng phạt?</h3>
                <p class="pcrm-dialog-sub">Hành động này không thể hoàn tác.</p>
            </div>
            <button type="button" onclick="closeModal('deleteRuleModal')" class="pcrm-dialog-close" aria-label="Đóng">
                <i class="bi bi-x-lg" aria-hidden="true"></i>
            </button>
        </div>
        <form id="deleteRuleForm" action="" method="POST" class="pcrm-dialog-form">
            @csrf @method('DELETE')
            <div class="pcrm-dialog-foot justify-end">
                <div class="flex items-center gap-2">
                    <button type="button" onclick="closeModal('deleteRuleModal')" class="btn-secondary">Huỷ</button>
                    <button type="submit" class="btn-danger"><i class="bi bi-trash3" aria-hidden="true"></i> Xoá</button>
                </div>
            </div>
        </form>
    </div>
</div>

@if($errors->any() && old('_modal'))
@php $oldRuleValues = ['min_minutes' => old('min_minutes'), 'max_minutes' => old('max_minutes'), 'violation_id' => old('violation_id'), 'label' => old('label'), 'type' => old('type')]; @endphp
<script>
document.addEventListener('DOMContentLoaded', function () {
    const modal = @json(old('_modal'));
    if (modal === 'editRuleModal' && @json(old('_rule_id'))) {
        openEditRuleModal(@json(old('_rule_id')), @json($oldRuleValues));
    } else if (modal === 'createRuleModal') openModal(modal);
});
</script>
@endif

<script>
function openEditRuleModal(id, rule) {
    document.getElementById('editRuleForm').action = '/attendance-import/rules/' + id;
    document.getElementById('editRuleId').value = id;
    document.getElementById('editMinMinutes').value  = rule.min_minutes;
    document.getElementById('editMaxMinutes').value  = rule.max_minutes ?? '';
    document.getElementById('editViolationId').value = rule.violation_id;
    document.getElementById('editLabel').value       = rule.label ?? '';
    document.getElementById('editTypeLateRadio').checked  = rule.type === 'late';
    document.getElementById('editTypeEarlyRadio').checked = rule.type === 'early';
    openModal('editRuleModal');
}

function confirmDeleteRule(id, url) {
    document.getElementById('deleteRuleForm').action = url;
    openModal('deleteRuleModal');
}
</script>
@endsection
