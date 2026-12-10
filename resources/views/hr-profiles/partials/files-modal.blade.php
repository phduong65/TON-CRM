@include('hr.partials.modal-start')
@php($documentTypes = \App\Models\EmployeeDocumentType::where('is_active', true)->orderBy('sort_order')->orderBy('id')->get(['id', 'name', 'has_expiry']))
<div class="pcrm-modal-body space-y-5" data-modal-body>
    <form id="{{ $modalId }}-upload" method="POST" action="{{ route('hr-files.store', $employee) }}" enctype="multipart/form-data" class="space-y-4">
        @csrf<input type="hidden" name="_modal" value="{{ $modalId }}">@include('hr.partials.errors')
        <div><label class="form-label" for="{{ $modalId }}-label">Tên hồ sơ</label><input class="form-input" id="{{ $modalId }}-label" name="label" required maxlength="255" value="{{ old('_modal') === $modalId ? old('label') : '' }}"></div>
        <div class="grid gap-4 sm:grid-cols-2">
            <div><label class="form-label" for="{{ $modalId }}-type">Loại giấy tờ</label>
                <select class="form-input" id="{{ $modalId }}-type" name="document_type_id"><option value="">Không phân loại</option>@foreach($documentTypes as $dt)<option value="{{ $dt->id }}" @selected(old('_modal') === $modalId && (string) old('document_type_id') === (string) $dt->id)>{{ $dt->name }}{{ $dt->has_expiry ? ' (có hạn)' : '' }}</option>@endforeach</select></div>
            <div><label class="form-label" for="{{ $modalId }}-expires">Ngày hết hạn</label><input class="form-input" id="{{ $modalId }}-expires" type="date" name="expires_on" value="{{ old('_modal') === $modalId ? old('expires_on') : '' }}"></div>
        </div>
        <div><label class="form-label" for="{{ $modalId }}-file">PDF, ảnh hoặc DOCX · tối đa 10 MB</label><input class="form-input" id="{{ $modalId }}-file" type="file" name="file" required accept=".pdf,.jpg,.jpeg,.png,.docx"></div>

    </form>
    <ul class="space-y-3">@foreach($employee->hrFiles as $file)<li class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-slate-200 p-3 dark:border-slate-700"><a class="text-pcrm-600 underline dark:text-pcrm-300" href="{{ route('hr-files.download', $file) }}">{{ $file->label }}</a><form method="POST" action="{{ route('hr-files.destroy', $file) }}">@csrf @method('DELETE')<button class="btn-ghost" type="submit">Lưu trữ</button></form></li>@endforeach</ul>
</div>
<footer class="pcrm-modal-footer" data-modal-footer><button type="button" class="btn-secondary" onclick="closeModal('{{ $modalId }}')">Đóng</button><button class="btn-primary" type="submit" form="{{ $modalId }}-upload">Lưu tài liệu</button></footer>
@include('hr.partials.modal-end')
