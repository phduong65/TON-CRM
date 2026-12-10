{{-- Trường dùng chung cho modal thêm / sửa loại giấy tờ. $p = tiền tố id; $old = có dùng old() hay không --}}
@php
    $isOld = old('_modal') === $modalId;
    $employmentLabels = ['full_time' => 'Toàn thời gian', 'part_time' => 'Bán thời gian', 'probation' => 'Thử việc', 'intern' => 'Thực tập'];
    $oldTypes = $isOld ? (array) old('applies_to.employment_types', []) : [];
    $oldPositions = $isOld ? array_map('intval', (array) old('applies_to.position_ids', [])) : [];
@endphp
<div class="grid gap-4 sm:grid-cols-2">
    <div><label class="form-label" for="{{ $modalId }}-code">Mã</label><input class="form-input" id="{{ $modalId }}-code" name="code" required maxlength="50" value="{{ $isOld ? old('code') : '' }}"></div>
    <div><label class="form-label" for="{{ $modalId }}-name">Tên giấy tờ</label><input class="form-input" id="{{ $modalId }}-name" name="name" required maxlength="150" value="{{ $isOld ? old('name') : '' }}"></div>
    <div class="sm:col-span-2"><label class="form-label" for="{{ $modalId }}-description">Mô tả</label><textarea class="form-input" id="{{ $modalId }}-description" name="description" rows="2" maxlength="1000">{{ $isOld ? old('description') : '' }}</textarea></div>
    <div><label class="form-label" for="{{ $modalId }}-branch">Chi nhánh áp dụng</label>
        <select class="form-input" id="{{ $modalId }}-branch" name="branch_id"><option value="">Mọi chi nhánh</option>@foreach($branches as $b)<option value="{{ $b->id }}" @selected($isOld && (string) old('branch_id') === (string) $b->id)>{{ $b->name }}</option>@endforeach</select></div>
    <div><label class="form-label" for="{{ $modalId }}-sort">Thứ tự hiển thị</label><input class="form-input" id="{{ $modalId }}-sort" type="number" min="0" name="sort_order" value="{{ $isOld ? old('sort_order') : 0 }}"></div>
    <fieldset><legend class="form-label">Loại hình nhân sự áp dụng</legend>
        <div class="flex flex-wrap gap-3 text-sm">@foreach($employmentLabels as $value => $label)<label class="inline-flex items-center gap-1.5"><input type="checkbox" name="applies_to[employment_types][]" value="{{ $value }}" @checked(in_array($value, $oldTypes, true))>{{ $label }}</label>@endforeach</div>
        <p class="mt-1 text-xs text-slate-500">Không chọn = áp dụng mọi loại hình.</p></fieldset>
    <div><label class="form-label" for="{{ $modalId }}-office">Khối làm việc</label>
        <select class="form-input" id="{{ $modalId }}-office" name="applies_to[is_office]"><option value="">Mọi khối</option><option value="1" @selected($isOld && (string) old('applies_to.is_office') === '1')>Văn phòng</option><option value="0" @selected($isOld && (string) old('applies_to.is_office') === '0')>Không phải văn phòng</option></select></div>
    <div class="sm:col-span-2"><label class="form-label" for="{{ $modalId }}-positions">Chức danh áp dụng</label>
        <select class="form-input" id="{{ $modalId }}-positions" name="applies_to[position_ids][]" multiple size="4">@foreach($positions as $pos)<option value="{{ $pos->id }}" @selected(in_array($pos->id, $oldPositions, true))>{{ $pos->name }}</option>@endforeach</select>
        <p class="mt-1 text-xs text-slate-500">Không chọn = áp dụng mọi chức danh. Giữ Ctrl để chọn nhiều.</p></div>
    <div class="flex flex-wrap gap-5 text-sm sm:col-span-2">
        <label class="inline-flex items-center gap-1.5"><input type="hidden" name="is_required" value="0"><input type="checkbox" name="is_required" value="1" id="{{ $modalId }}-required" @checked($isOld ? old('is_required') : true)>Bắt buộc (tính vào % đủ hồ sơ)</label>
        <label class="inline-flex items-center gap-1.5"><input type="hidden" name="has_expiry" value="0"><input type="checkbox" name="has_expiry" value="1" id="{{ $modalId }}-expiry" @checked($isOld && old('has_expiry'))>Có thời hạn</label>
        <label class="inline-flex items-center gap-1.5"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" id="{{ $modalId }}-active" @checked($isOld ? old('is_active') : true)>Đang sử dụng</label>
    </div>
</div>
