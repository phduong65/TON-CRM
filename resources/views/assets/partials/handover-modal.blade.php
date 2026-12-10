@php
    $modalId = 'handover-asset';
    $isOld = old('_modal') === $modalId;
    $oldIds = $isOld ? array_map('intval', (array) old('asset_ids', [])) : [];
    $activeEmployees = $employees->where('is_active', true)->values();
@endphp
@include('hr.partials.modal-start', ['modalId' => $modalId, 'modalTitle' => 'Bàn giao tài sản cho nhân viên'])
<div class="pcrm-modal-body" data-modal-body>
    <form id="{{ $modalId }}-form" method="POST" action="{{ route('asset-handovers.store') }}" class="space-y-4" data-handover-form>
        @csrf<input type="hidden" name="_modal" value="{{ $modalId }}">
        @if($errors->any() && $isOld)
            <div class="rounded-lg bg-red-50 p-3 text-sm text-red-800 dark:bg-red-950 dark:text-red-200" role="alert">@foreach($errors->all() as $message)<p>{{ $message }}</p>@endforeach</div>
        @endif
        <div class="grid gap-4 sm:grid-cols-2">
            <div class="sm:col-span-2"><x-employee-combobox name="employee_id" :employees="$activeEmployees" :selected="$isOld ? old('employee_id') : null" label="Nhân viên nhận" /></div>
            <div><label class="form-label" for="{{ $modalId }}-date">Ngày bàn giao</label><input class="form-input" type="date" id="{{ $modalId }}-date" name="issued_on" required max="{{ today()->toDateString() }}" value="{{ $isOld ? old('issued_on') : today()->toDateString() }}"></div>
            <div><label class="form-label" for="{{ $modalId }}-condition">Tình trạng lúc giao</label>
                <select class="form-input" id="{{ $modalId }}-condition" name="condition_out">@foreach(\App\Models\Asset::CONDITIONS as $c)<option @selected(($isOld ? old('condition_out') : 'Tốt') === $c)>{{ $c }}</option>@endforeach</select></div>
            <div class="sm:col-span-2"><label class="form-label" for="{{ $modalId }}-note">Ghi chú</label><input class="form-input" id="{{ $modalId }}-note" name="note" maxlength="500" value="{{ $isOld ? old('note') : '' }}"></div>
        </div>
        <fieldset>
            <legend class="form-label">Tài sản bàn giao (trong kho hoặc còn lượt cấp)</legend>
            <input class="form-input mb-2" type="search" placeholder="Lọc theo mã hoặc tên..." data-handover-filter aria-label="Lọc tài sản">
            <p class="mb-2 text-xs text-slate-500">Chỉ hiện tài sản cùng chi nhánh với nhân viên đã chọn.</p>
            <div class="max-h-56 space-y-1 overflow-auto rounded-xl border border-slate-200 p-2 dark:border-slate-700">
                @forelse($candidates ?? [] as $asset)
                    <label class="flex items-start gap-2 rounded-lg px-2 py-1.5 text-sm hover:bg-slate-50 dark:hover:bg-slate-700/40" data-asset-option data-branch="{{ $asset->branch_id }}" data-search="{{ mb_strtolower($asset->code.' '.$asset->name) }}">
                        <input type="checkbox" class="mt-1" name="asset_ids[]" value="{{ $asset->id }}" @checked(in_array($asset->id, $oldIds, true))>
                        <span><span class="font-mono text-xs">{{ $asset->code }}</span> · {{ $asset->name }}
                            <span class="block text-xs text-slate-500">{{ $asset->branch?->name }}@if($asset->isDigital()) · còn {{ max(1, $asset->seats) - $asset->open_assignments_count }}/{{ $asset->seats }} lượt cấp @endif</span></span>
                    </label>
                @empty
                    <p class="p-3 text-sm text-slate-500">Không có tài sản sẵn sàng bàn giao.</p>
                @endforelse
            </div>
        </fieldset>
    </form>
</div>
<footer class="pcrm-modal-footer" data-modal-footer><button type="button" class="btn-secondary" onclick="closeModal('{{ $modalId }}')">Huỷ</button><button class="btn-primary" type="submit" form="{{ $modalId }}-form">Lập phiếu bàn giao</button></footer>
@include('hr.partials.modal-end')
