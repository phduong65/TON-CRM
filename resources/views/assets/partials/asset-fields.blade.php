{{-- Trường dùng chung cho modal thêm / sửa tài sản. $modalId = tiền tố id; $statusOptions = trạng thái được chọn --}}
@php
    $isOld = old('_modal') === $modalId;
    $v = fn (string $key, $default = '') => $isOld ? old($key, $default) : $default;
    $oldCategory = $isOld ? old('asset_category_id') : null;
    $oldType = $categories->firstWhere('id', (int) $oldCategory)?->type;
@endphp
<div class="grid gap-4 sm:grid-cols-2" data-asset-form>
    <input type="hidden" name="type" value="{{ $oldType }}" data-asset-type>
    <div><label class="form-label" for="{{ $modalId }}-code">Mã tài sản</label><input class="form-input" id="{{ $modalId }}-code" name="code" required maxlength="50" value="{{ $v('code') }}" placeholder="VD: LT-0001"></div>
    <div><label class="form-label" for="{{ $modalId }}-name">Tên tài sản</label><input class="form-input" id="{{ $modalId }}-name" name="name" required maxlength="150" value="{{ $v('name') }}"></div>
    <div><label class="form-label" for="{{ $modalId }}-category">Nhóm</label>
        <select class="form-input" id="{{ $modalId }}-category" name="asset_category_id" required data-asset-category>
            <option value="">Chọn nhóm</option>
            @foreach($categories->where('is_active', true) as $c)<option value="{{ $c->id }}" data-type="{{ $c->type }}" data-life="{{ $c->default_useful_life_months }}" data-branch="{{ $c->branch_id }}" @selected((string) $oldCategory === (string) $c->id)>{{ $c->name }} · {{ $c->type === 'digital' ? 'Phần mềm' : 'Thiết bị' }}</option>@endforeach
        </select></div>
    <div><label class="form-label" for="{{ $modalId }}-branch">Chi nhánh</label>
        <select class="form-input" id="{{ $modalId }}-branch" name="branch_id" required><option value="">Chọn chi nhánh</option>@foreach($branches as $b)<option value="{{ $b->id }}" @selected((string) $v('branch_id') === (string) $b->id)>{{ $b->name }}</option>@endforeach</select></div>
    <div><label class="form-label" for="{{ $modalId }}-purchase">Ngày mua</label><input class="form-input" type="date" id="{{ $modalId }}-purchase" name="purchase_date" value="{{ $v('purchase_date') }}"></div>
    <div><label class="form-label" for="{{ $modalId }}-value">Nguyên giá (đồng)</label><input class="form-input" inputmode="numeric" id="{{ $modalId }}-value" name="original_value" value="{{ $v('original_value') }}" placeholder="0"></div>
    <div><label class="form-label" for="{{ $modalId }}-life">Thời gian sử dụng (tháng)</label><input class="form-input" type="number" min="1" max="600" id="{{ $modalId }}-life" name="useful_life_months" value="{{ $v('useful_life_months') }}" data-asset-life>
        <p class="mt-1 text-xs text-slate-500">Để trống nếu không khấu hao; giá trị còn lại = nguyên giá.</p></div>
    <div><label class="form-label" for="{{ $modalId }}-status">Trạng thái</label>
        <select class="form-input" id="{{ $modalId }}-status" name="status">@foreach($statusOptions as $key => $label)<option value="{{ $key }}" @selected((string) $v('status', 'stock') === (string) $key)>{{ $label }}</option>@endforeach</select>
        @if(isset($statusOptions['in_use']))<p class="mt-1 text-xs text-slate-500">“Đang sử dụng” do phiếu bàn giao quyết định.</p>@endif</div>
    <div><label class="form-label" for="{{ $modalId }}-disposed">Ngày thanh lý</label><input class="form-input" type="date" id="{{ $modalId }}-disposed" name="disposed_on" value="{{ $v('disposed_on') }}"></div>
    <div><label class="form-label" for="{{ $modalId }}-condition">Tình trạng</label><input class="form-input" list="{{ $modalId }}-conditions" id="{{ $modalId }}-condition" name="condition" maxlength="50" value="{{ $v('condition') }}"><datalist id="{{ $modalId }}-conditions">@foreach(\App\Models\Asset::CONDITIONS as $c)<option value="{{ $c }}">@endforeach</datalist></div>
    <div><label class="form-label" for="{{ $modalId }}-serial">Số serial</label><input class="form-input" id="{{ $modalId }}-serial" name="serial_no" maxlength="100" value="{{ $v('serial_no') }}"></div>
    <div class="sm:col-span-2"><label class="form-label" for="{{ $modalId }}-vendor">Nhà cung cấp</label><input class="form-input" id="{{ $modalId }}-vendor" name="vendor" maxlength="150" value="{{ $v('vendor') }}"></div>

    <fieldset class="grid gap-4 rounded-xl border border-slate-200 p-4 sm:col-span-2 sm:grid-cols-2 dark:border-slate-700 {{ $oldType === 'digital' ? '' : 'hidden' }}" data-asset-digital>
        <legend class="px-2 text-sm font-semibold">Phần mềm / tài khoản</legend>
        <div><label class="form-label" for="{{ $modalId }}-plan">Gói dịch vụ</label><input class="form-input" id="{{ $modalId }}-plan" name="plan_name" maxlength="150" value="{{ $v('plan_name') }}"></div>
        <div><label class="form-label" for="{{ $modalId }}-seats">Số lượt cấp</label><input class="form-input" type="number" min="1" max="65535" id="{{ $modalId }}-seats" name="seats" value="{{ $v('seats', 1) }}"></div>
        <div><label class="form-label" for="{{ $modalId }}-renewal">Ngày gia hạn kế tiếp</label><input class="form-input" type="date" id="{{ $modalId }}-renewal" name="renewal_date" value="{{ $v('renewal_date') }}"></div>
        <div><label class="form-label" for="{{ $modalId }}-cycle">Chu kỳ gia hạn (tháng)</label><input class="form-input" type="number" min="1" max="120" id="{{ $modalId }}-cycle" name="renewal_cycle_months" value="{{ $v('renewal_cycle_months') }}"></div>
        <div><label class="form-label" for="{{ $modalId }}-cost">Chi phí mỗi kỳ (đồng)</label><input class="form-input" inputmode="numeric" id="{{ $modalId }}-cost" name="renewal_cost" value="{{ $v('renewal_cost') }}"></div>
        <div><label class="form-label" for="{{ $modalId }}-account">Tài khoản đăng nhập</label><input class="form-input" id="{{ $modalId }}-account" name="account_ref" maxlength="255" value="{{ $v('account_ref') }}" autocomplete="off"><p class="mt-1 text-xs text-red-600 dark:text-red-400">Chỉ ghi email/tên đăng nhập. Không nhập mật khẩu vào hệ thống.</p></div>
    </fieldset>
    <div class="sm:col-span-2"><label class="form-label" for="{{ $modalId }}-note">Ghi chú</label><textarea class="form-input" id="{{ $modalId }}-note" name="note" rows="2" maxlength="2000">{{ $v('note') }}</textarea></div>
</div>
