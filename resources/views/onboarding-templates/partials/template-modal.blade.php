@php
    $isOld = old('_modal') === $modalId;
    $scope = $template?->scope ?? [];
    $v = fn (string $key, $default = '') => $isOld ? old($key, $default) : $default;
    $pickedTeams = array_map('strval', $isOld ? (array) old('scope.team_ids', []) : ($scope['team_ids'] ?? []));
    $pickedPositions = array_map('strval', $isOld ? (array) old('scope.position_ids', []) : ($scope['position_ids'] ?? []));
    $pickedTypes = $isOld ? (array) old('scope.employment_types', []) : ($scope['employment_types'] ?? []);
    $action = $template ? route('onboarding-templates.update', $template) : route('onboarding-templates.store');
@endphp
@include('hr.partials.modal-start', ['modalId' => $modalId, 'modalTitle' => $modalTitle])
<div class="pcrm-modal-body" data-modal-body>
    <form id="{{ $modalId }}-form" method="POST" action="{{ $action }}" class="space-y-4">
        @csrf @if($template) @method('PUT') @endif<input type="hidden" name="_modal" value="{{ $modalId }}">
        @include('hr.partials.errors', ['modalId' => $modalId])
        <div class="grid gap-4 sm:grid-cols-2">
            <div><label class="form-label" for="{{ $modalId }}-code">Mã mẫu</label><input class="form-input font-mono" id="{{ $modalId }}-code" name="code" required maxlength="50" value="{{ $v('code', $template?->code) }}"></div>
            <div><label class="form-label" for="{{ $modalId }}-name">Tên mẫu</label><input class="form-input" id="{{ $modalId }}-name" name="name" required maxlength="150" value="{{ $v('name', $template?->name) }}"></div>
            <div><label class="form-label" for="{{ $modalId }}-branch">Chi nhánh áp dụng</label>
                <select class="form-input" id="{{ $modalId }}-branch" name="branch_id"><option value="">Mọi chi nhánh</option>@foreach($branches as $b)<option value="{{ $b->id }}" @selected((string) $v('branch_id', $template?->branch_id) === (string) $b->id)>{{ $b->name }}</option>@endforeach</select></div>
            <div><label class="form-label" for="{{ $modalId }}-sort">Thứ tự ưu tiên (nhỏ trước)</label><input class="form-input" type="number" min="0" id="{{ $modalId }}-sort" name="sort_order" value="{{ $v('sort_order', $template?->sort_order ?? 0) }}"></div>
        </div>
        <fieldset class="rounded-xl border border-slate-200 p-3 dark:border-slate-700">
            <legend class="px-1 text-sm font-medium">Phạm vi áp dụng (để trống = áp dụng chung)</legend>
            <p class="mb-2 text-xs text-slate-500">Khi nhiều mẫu cùng khớp, hệ thống chọn mẫu cụ thể nhất: chức danh, rồi phòng ban, rồi loại lao động, rồi chung.</p>
            <div class="grid gap-3 sm:grid-cols-3">
                <div><label class="form-label" for="{{ $modalId }}-positions">Chức danh</label><select class="form-input" multiple size="5" id="{{ $modalId }}-positions" name="scope[position_ids][]">@foreach($positions as $p)<option value="{{ $p->id }}" @selected(in_array((string) $p->id, $pickedPositions, true))>{{ $p->name }}</option>@endforeach</select></div>
                <div><label class="form-label" for="{{ $modalId }}-teams">Phòng ban</label><select class="form-input" multiple size="5" id="{{ $modalId }}-teams" name="scope[team_ids][]">@foreach($teams as $t)<option value="{{ $t->id }}" @selected(in_array((string) $t->id, $pickedTeams, true))>{{ $t->name }}</option>@endforeach</select></div>
                <div><label class="form-label" for="{{ $modalId }}-types">Loại lao động</label><select class="form-input" multiple size="5" id="{{ $modalId }}-types" name="scope[employment_types][]">@foreach(\App\Http\Requests\OnboardingTemplateRequest::EMPLOYMENT_TYPES as $key => $label)<option value="{{ $key }}" @selected(in_array($key, $pickedTypes, true))>{{ $label }}</option>@endforeach</select></div>
            </div>
        </fieldset>
        <div class="space-y-2 text-sm">
            <label class="flex items-center gap-2"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked($isOld ? old('is_active') : ($template?->is_active ?? true))>Đang bật (được chọn khi bắt đầu hội nhập)</label>
            <label class="flex items-center gap-2"><input type="hidden" name="auto_start" value="0"><input type="checkbox" name="auto_start" value="1" @checked($isOld ? old('auto_start') : ($template?->auto_start ?? false))>Tự bắt đầu khi tạo nhân viên mới có phạm vi khớp</label>
        </div>
    </form>
</div>
<footer class="pcrm-modal-footer" data-modal-footer><button type="button" class="btn-secondary" onclick="closeModal('{{ $modalId }}')">Huỷ</button><button class="btn-primary" type="submit" form="{{ $modalId }}-form">{{ $template ? 'Lưu thay đổi' : 'Tạo mẫu' }}</button></footer>
@include('hr.partials.modal-end')
