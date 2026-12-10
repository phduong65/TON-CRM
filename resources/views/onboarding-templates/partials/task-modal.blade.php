@php
    $edit = $edit ?? false;
    $isOld = old('_modal') === $modalId;
    $v = fn (string $key, $default = '') => $isOld ? old($key, $default) : $default;
@endphp
@include('hr.partials.modal-start', ['modalId' => $modalId, 'modalTitle' => $modalTitle])
<div class="pcrm-modal-body" data-modal-body>
    @php($formAction = $isOld ? ($edit ? (old('_task_id') ? route('onboarding-template-tasks.update', (int) old('_task_id')) : '#') : (old('_template_id') ? route('onboarding-template-tasks.store', (int) old('_template_id')) : '#')) : '#')
    <form id="{{ $modalId }}-form" method="POST" action="{{ $formAction }}" class="space-y-4">
        @csrf @if($edit) @method('PUT') @endif<input type="hidden" name="_modal" value="{{ $modalId }}">
        <input type="hidden" name="{{ $edit ? '_task_id' : '_template_id' }}" id="{{ $modalId }}-ref" value="{{ $isOld ? old($edit ? '_task_id' : '_template_id') : '' }}">
        @include('hr.partials.errors', ['modalId' => $modalId])
        @unless($edit)<p class="text-sm text-slate-500">Mẫu: <strong id="{{ $modalId }}-template"></strong></p>@endunless
        <div class="grid gap-4 sm:grid-cols-2">
            <div class="sm:col-span-2"><label class="form-label" for="{{ $modalId }}-title">Tên việc</label><input class="form-input" id="{{ $modalId }}-title" name="title" required maxlength="200" value="{{ $v('title') }}"></div>
            <div class="sm:col-span-2"><label class="form-label" for="{{ $modalId }}-description">Mô tả</label><textarea class="form-input" id="{{ $modalId }}-description" name="description" rows="2" maxlength="2000">{{ $v('description') }}</textarea></div>
            <div><label class="form-label" for="{{ $modalId }}-phase">Giai đoạn</label><select class="form-input" id="{{ $modalId }}-phase" name="phase" required>@foreach($phases as $key => $label)<option value="{{ $key }}" @selected((string) $v('phase', 'day_one') === $key)>{{ $label }}</option>@endforeach</select></div>
            <div><label class="form-label" for="{{ $modalId }}-role">Người phụ trách</label><select class="form-input" id="{{ $modalId }}-role" name="assignee_role" required>@foreach($roles as $key => $label)<option value="{{ $key }}" @selected((string) $v('assignee_role', 'hr') === $key)>{{ $label }}</option>@endforeach</select></div>
            <div><label class="form-label" for="{{ $modalId }}-anchor">Mốc tính hạn</label><select class="form-input" id="{{ $modalId }}-anchor" name="due_anchor" required>@foreach($anchors as $key => $label)<option value="{{ $key }}" @selected((string) $v('due_anchor', 'start') === $key)>{{ $label }}</option>@endforeach</select></div>
            <div><label class="form-label" for="{{ $modalId }}-offset">Số ngày so với mốc (âm = trước mốc)</label><input class="form-input" type="number" min="-60" max="365" id="{{ $modalId }}-offset" name="due_offset_days" required value="{{ $v('due_offset_days', 0) }}"></div>
            <div><label class="form-label" for="{{ $modalId }}-route">Nút hành động</label><select class="form-input" id="{{ $modalId }}-route" name="action_route"><option value="">Không có</option>@foreach($actionRoutes as $route => $conf)<option value="{{ $route }}" @selected((string) $v('action_route') === $route)>{{ $conf['label'] }}</option>@endforeach</select></div>
            <div><label class="form-label" for="{{ $modalId }}-sort">Thứ tự (để trống = cuối)</label><input class="form-input" type="number" min="0" id="{{ $modalId }}-sort" name="sort_order" value="{{ $v('sort_order') }}"></div>
            <label class="flex items-center gap-2 text-sm sm:col-span-2"><input type="hidden" name="is_required" value="0"><input type="checkbox" name="is_required" value="1" @checked($isOld ? old('is_required') : true)>Bắt buộc (cần xong để hoàn tất hành trình)</label>
        </div>
    </form>
</div>
<footer class="pcrm-modal-footer" data-modal-footer><button type="button" class="btn-secondary" onclick="closeModal('{{ $modalId }}')">Huỷ</button><button class="btn-primary" type="submit" form="{{ $modalId }}-form">Lưu việc</button></footer>
@include('hr.partials.modal-end')
