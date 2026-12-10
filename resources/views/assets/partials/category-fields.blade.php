@php
    $isOld = old('_modal') === $modalId;
    $v = fn (string $key, $default = '') => $isOld ? old($key, $default) : $default;
@endphp
<div class="grid gap-4 sm:grid-cols-2">
    <div class="sm:col-span-2"><label class="form-label" for="{{ $modalId }}-name">Tên nhóm</label><input class="form-input" id="{{ $modalId }}-name" name="name" required maxlength="100" value="{{ $v('name') }}"></div>
    <div><label class="form-label" for="{{ $modalId }}-type">Loại</label>
        <select class="form-input" id="{{ $modalId }}-type" name="type" required>@foreach(\App\Models\AssetCategory::TYPES as $key => $label)<option value="{{ $key }}" @selected((string) $v('type', 'physical') === $key)>{{ $label }}</option>@endforeach</select></div>
    <div><label class="form-label" for="{{ $modalId }}-branch">Chi nhánh áp dụng</label>
        <select class="form-input" id="{{ $modalId }}-branch" name="branch_id"><option value="">Mọi chi nhánh</option>@foreach($branches as $b)<option value="{{ $b->id }}" @selected((string) $v('branch_id') === (string) $b->id)>{{ $b->name }}</option>@endforeach</select></div>
    <div><label class="form-label" for="{{ $modalId }}-life">Thời gian sử dụng mặc định (tháng)</label><input class="form-input" type="number" min="1" max="600" id="{{ $modalId }}-life" name="default_useful_life_months" value="{{ $v('default_useful_life_months') }}"></div>
    <div><label class="form-label" for="{{ $modalId }}-sort">Thứ tự hiển thị</label><input class="form-input" type="number" min="0" id="{{ $modalId }}-sort" name="sort_order" value="{{ $v('sort_order', 0) }}"></div>
    <label class="inline-flex items-center gap-1.5 text-sm sm:col-span-2"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" id="{{ $modalId }}-active" @checked($isOld ? old('is_active') : true)>Đang sử dụng</label>
</div>
