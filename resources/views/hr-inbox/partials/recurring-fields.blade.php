<div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
    <div class="sm:col-span-2"><label for="{{ $modalId }}-name" class="block text-sm font-medium mb-1">Tên việc</label>
        <input id="{{ $modalId }}-name" name="name" required maxlength="150" value="{{ old('_modal') === $modalId ? old('name') : '' }}" class="form-input w-full"></div>
    <div><label for="{{ $modalId }}-day" class="block text-sm font-medium mb-1">Ngày trong tháng (1-31)</label>
        <input id="{{ $modalId }}-day" type="number" name="day_of_month" min="1" max="31" required value="{{ old('_modal') === $modalId ? old('day_of_month') : '' }}" class="form-input w-full"></div>
    <div><label for="{{ $modalId }}-remind" class="block text-sm font-medium mb-1">Nhắc trước (ngày)</label>
        <input id="{{ $modalId }}-remind" type="number" name="remind_before_days" min="0" max="31" required value="{{ old('_modal') === $modalId ? old('remind_before_days', 3) : 3 }}" class="form-input w-full"></div>
    <div><label for="{{ $modalId }}-branch" class="block text-sm font-medium mb-1">Chi nhánh</label>
        <select id="{{ $modalId }}-branch" name="branch_id" class="form-input w-full"><option value="">Tất cả chi nhánh</option>@foreach($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></div>
    <div><label for="{{ $modalId }}-owner" class="block text-sm font-medium mb-1">Người phụ trách</label>
        <select id="{{ $modalId }}-owner" name="owner_user_id" class="form-input w-full"><option value="">Không chỉ định</option>@foreach($owners as $o)<option value="{{ $o->id }}">{{ $o->name }}</option>@endforeach</select></div>
    <div class="sm:col-span-2"><label for="{{ $modalId }}-route" class="block text-sm font-medium mb-1">Trang đích</label>
        <select id="{{ $modalId }}-route" name="target_route" class="form-input w-full"><option value="">Không có</option>@foreach($recurringRoutes as $route => $def)<option value="{{ $route }}">{{ $def['label'] }}</option>@endforeach</select></div>
    <label class="flex items-center gap-2 text-sm cursor-pointer"><input type="checkbox" id="{{ $modalId }}-weekend" name="shift_weekend" value="1" @checked(old('_modal') === $modalId ? old('shift_weekend') : true) class="rounded border-slate-300">Rơi Thứ 7/CN thì dời sang Thứ Hai</label>
    <label class="flex items-center gap-2 text-sm cursor-pointer"><input type="checkbox" id="{{ $modalId }}-active" name="is_active" value="1" @checked(old('_modal') === $modalId ? old('is_active') : true) class="rounded border-slate-300">Đang bật</label>
</div>
