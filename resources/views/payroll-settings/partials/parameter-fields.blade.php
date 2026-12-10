@php
    $isOld = old('_modal') === $modalId;
    $v = fn (string $key, $default = '') => $isOld ? old($key, $default) : $default;
    // Trang Bảo hiểm xã hội (M7) chỉ cho chọn tham số nhóm insurance.* và nhận cả quyền edit-insurance-settings.
    $onlyGroup = $onlyGroup ?? null;
    $editPerms = $onlyGroup === 'insurance' ? ['edit-payroll-settings', 'edit-insurance-settings'] : ['edit-payroll-settings'];
    $canScope = fn ($branch) => collect($editPerms)->contains(fn ($perm) => $manages($branch, $perm));
@endphp
<div class="grid gap-4 sm:grid-cols-2">
    @if($mode === 'create')
    <div class="sm:col-span-2"><label class="form-label" for="{{ $modalId }}-key">Tham số</label>
        <select class="form-input" id="{{ $modalId }}-key" name="key" required data-param-key>
            <option value="">— Chọn tham số —</option>
            @foreach($schema->groups() as $groupKey => $groupLabel)
            @continue($onlyGroup !== null && $groupKey !== $onlyGroup)
            <optgroup label="{{ $groupLabel }}">
                @foreach($schema->all() as $key => $def)@if($def['group'] === $groupKey)<option value="{{ $key }}" @selected((string) $v('key') === $key)>{{ $def['label'] }} ({{ $key }})</option>@endif @endforeach
            </optgroup>
            @endforeach
        </select></div>
    <div><label class="form-label" for="{{ $modalId }}-branch">Phạm vi</label>
        <select class="form-input" id="{{ $modalId }}-branch" name="branch_id">
            @if($canScope(null))<option value="">Toàn hệ thống</option>@endif
            @foreach($branches as $b)@if($canScope($b->id))<option value="{{ $b->id }}" @selected((string) $v('branch_id') === (string) $b->id)>{{ $b->name }}</option>@endif @endforeach
        </select></div>
    @else
    <p class="text-sm sm:col-span-2"><strong id="{{ $modalId }}-label"></strong> · <span id="{{ $modalId }}-scope"></span></p>
    <input type="hidden" id="{{ $modalId }}-key-hidden" name="_parameter_key" value="{{ old('_parameter_key') }}" data-param-key>
    @endif
    <div><label class="form-label" for="{{ $modalId }}-from">Hiệu lực từ ngày</label><input class="form-input" type="date" id="{{ $modalId }}-from" name="effective_from" required value="{{ $v('effective_from', $mode === 'create' ? today()->toDateString() : '') }}"></div>

    <div class="sm:col-span-2" data-kind-group="scalar" hidden>
        <label class="form-label" for="{{ $modalId }}-value">Giá trị <span class="font-normal text-slate-500" data-unit></span></label>
        <input class="form-input" id="{{ $modalId }}-value" name="value" inputmode="decimal" autocomplete="off" disabled value="{{ $v('value') }}">
    </div>
    <div class="sm:col-span-2" data-kind-group="bool" hidden>
        <label class="form-label" for="{{ $modalId }}-bool">Giá trị</label>
        <select class="form-input" id="{{ $modalId }}-bool" name="value" disabled><option value="1" @selected((string) $v('value') === '1')>Có</option><option value="0" @selected((string) $v('value') === '0')>Không</option></select>
    </div>
    <div class="grid gap-3 sm:col-span-2 sm:grid-cols-2" data-kind-group="map" hidden>
        <p class="text-xs text-slate-500 sm:col-span-2" data-map-help></p>
        <div class="grid gap-3 sm:col-span-2 sm:grid-cols-2" data-map-container></div>
    </div>
    <div class="sm:col-span-2" data-kind-group="text" hidden>
        <label class="form-label" for="{{ $modalId }}-text">Giá trị</label>
        <textarea class="form-input font-mono" rows="6" id="{{ $modalId }}-text" name="value_text" disabled>{{ $v('value_text') }}</textarea>
        <p class="mt-1 text-xs text-slate-500" data-text-help></p>
    </div>

    <div class="sm:col-span-2"><label class="form-label" for="{{ $modalId }}-basis">Căn cứ pháp lý (số văn bản, điều khoản)</label>
        <input class="form-input" id="{{ $modalId }}-basis" name="legal_basis" required maxlength="500" value="{{ $v('legal_basis') }}"></div>
    <div class="sm:col-span-2"><label class="form-label" for="{{ $modalId }}-note">Ghi chú</label><textarea class="form-input" rows="2" maxlength="2000" id="{{ $modalId }}-note" name="note">{{ $v('note') }}</textarea></div>
</div>
