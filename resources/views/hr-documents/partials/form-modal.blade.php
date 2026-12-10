@php
    $values = $version?->toArray() ?? [];
    $values['code'] = $document?->code;
    $values['category_id'] = $document?->category_id;
    $values['effective_from'] = $version?->effective_from?->format('Y-m-d') ?? today()->toDateString();
    $values['effective_to'] = $version?->effective_to?->format('Y-m-d');
    $values['due_on'] = $version?->due_on?->format('Y-m-d');
    $values = array_merge($values, $version?->audience ?? []);
    if(old('_modal') === $modalId) $values = array_merge($values, old());
@endphp
@include('hr.partials.modal-start')
<form method="POST" action="{{ $document ? route('hr-documents.update', $document) : route('hr-documents.store') }}" enctype="multipart/form-data" class="space-y-4 p-5">
@csrf @if($document) @method('PUT') @endif<input type="hidden" name="_modal" value="{{ $modalId }}">@include('hr.partials.errors')
<div class="grid grid-cols-1 gap-4 sm:grid-cols-2"><div><label class="form-label" for="{{ $modalId }}-code">Mã tài liệu *</label><input id="{{ $modalId }}-code" name="code" value="{{ $values['code'] ?? '' }}" class="form-input" maxlength="100" required></div><div><label class="form-label" for="{{ $modalId }}-category">Nhóm tài liệu</label><select class="form-input" id="{{ $modalId }}-category" name="category_id"><option value="">Chưa phân nhóm</option>@foreach($categories as $category)<option value="{{ $category->id }}" {{ (string)($values['category_id'] ?? '') === (string)$category->id ? 'selected' : '' }}>{{ $category->name }}</option>@endforeach</select></div></div>
<div><label class="form-label" for="{{ $modalId }}-title">Tiêu đề *</label><input id="{{ $modalId }}-title" name="title" value="{{ $values['title'] ?? '' }}" class="form-input" maxlength="255" required></div>
<div><label class="form-label" for="{{ $modalId }}-content">Nội dung (văn bản thuần)</label><textarea id="{{ $modalId }}-content" name="content" class="form-input" rows="6" maxlength="30000">{{ $values['content'] ?? '' }}</textarea></div>
<div><label class="form-label" for="{{ $modalId }}-file">File PDF, ảnh, DOCX hoặc XLSX · tối đa 10 MB</label><input id="{{ $modalId }}-file" name="file" type="file" accept=".pdf,.jpg,.jpeg,.png,.docx,.xlsx" class="form-input">@if($version?->file_name)<p class="mt-1 text-xs text-slate-500">Đang lưu: {{ $version->file_name }}. Không chọn file mới để giữ lại.</p>@endif</div>
<div class="grid grid-cols-1 gap-4 sm:grid-cols-3">@foreach(['effective_from' => 'Hiệu lực từ *', 'effective_to' => 'Hiệu lực đến', 'due_on' => 'Hạn xác nhận'] as $field => $label)<div><label class="form-label" for="{{ $modalId }}-{{ $field }}">{{ $label }}</label><input id="{{ $modalId }}-{{ $field }}" name="{{ $field }}" type="date" value="{{ $values[$field] ?? '' }}" class="form-input" {{ $field === 'effective_from' ? 'required' : '' }}></div>@endforeach</div>
<input type="hidden" name="requires_acknowledgement" value="0"><label class="flex items-center gap-2"><input type="checkbox" name="requires_acknowledgement" value="1" {{ ($values['requires_acknowledgement'] ?? false) ? 'checked' : '' }}> Yêu cầu nhân viên xác nhận đã đọc</label>
@include('hr.partials.audience')
<button class="btn-primary" type="submit">Lưu bản nháp</button>
</form>
@include('hr.partials.modal-end')
