@include('hr.partials.modal-start', ['modalId' => 'contract-document-'.$contract->id, 'modalTitle' => 'Văn bản · '.$contract->number, 'modalWidth' => 'ce-modal-panel'])
<div class="pcrm-modal-body doc-body" data-modal-body data-doczoom data-doc-body data-doc-url="{{ route('hr-contracts.document-html', $contract) }}" data-doc-fields-url="{{ route('hr-contracts.document.fields', $contract) }}" data-doc-save-url="{{ route('hr-contracts.document.update', $contract) }}" data-doc-reset-url="{{ route('hr-contracts.document.reset', $contract) }}" data-doc-templates-url="{{ route('contract-templates.index') }}">
    <div class="flex flex-wrap items-center gap-2 text-xs text-slate-500 dark:text-slate-400">
        <p data-doc-hint role="status">Đang tải văn bản…</p>
        <span class="hidden rounded-full bg-amber-100 px-2 py-0.5 font-semibold text-amber-800 dark:bg-amber-950 dark:text-amber-200" data-doc-custom-badge>Bản riêng của nhân viên này</span>
    </div>
    <p class="hidden rounded-lg bg-blue-50 p-2 text-xs leading-5 text-blue-900 dark:bg-blue-950 dark:text-blue-100" data-doc-mode-note></p>
    <p class="hidden rounded-lg bg-red-50 p-2 text-sm text-red-800 dark:bg-red-950 dark:text-red-200" role="alert" data-doc-error></p>
    <x-doc.toolbar mode="document" :id="'contract-document-'.$contract->id" data-doc-toolbar data-doc-mode="view" />
    <div class="doc-layout" data-doc-layout>
        <x-doc.stage data-contract-paper data-doc-paper aria-live="polite" />
        <aside class="doc-panel hidden" data-doc-fill-panel aria-label="Điền thông tin vào văn bản">
            <h3 class="text-sm font-bold">Điền thông tin</h3>
            <p class="mt-1 text-xs leading-5 text-slate-500 dark:text-slate-400">Chỉ nhập vào các trường có sẵn, nội dung hợp đồng không đổi. Chọn một ô để xem vị trí trên văn bản.</p>
            <div class="mt-2 flex items-center justify-between gap-2 text-xs">
                <span class="font-semibold text-red-600 dark:text-red-400" data-doc-missing-count></span>
                <label class="inline-flex items-center gap-1.5" for="contract-document-{{ $contract->id }}-only-missing"><input type="checkbox" id="contract-document-{{ $contract->id }}-only-missing" data-doc-only-missing> Chỉ trường còn thiếu</label>
            </div>
            <div class="mt-3 space-y-3" data-doc-fill-list></div>
            @can('manage-employee-contracts')
            <p class="mt-3 text-xs leading-5 text-slate-500 dark:text-slate-400">Thông tin công ty điền một lần tại <a class="font-semibold text-pcrm-700 underline dark:text-pcrm-300" href="{{ route('contract-templates.index', ['section' => 'company']) }}">Thiết lập công ty</a> để áp dụng cho mọi hợp đồng.</p>
            @endcan
        </aside>
    </div>
</div>
<footer class="pcrm-modal-footer" data-modal-footer>
    <button type="button" class="btn-secondary" onclick="closeModal('contract-document-{{ $contract->id }}')">Đóng</button>
    <button type="button" class="btn-secondary hidden" data-doc-fill><i class="bi bi-input-cursor-text" aria-hidden="true"></i> Điền thông tin</button>
    <button type="button" class="btn-secondary hidden" data-doc-customize><i class="bi bi-pencil-square" aria-hidden="true"></i> Tuỳ chỉnh bản này</button>
    <button type="button" class="btn-secondary hidden" data-doc-reset><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i> Khôi phục theo mẫu</button>
    <button type="button" class="btn-secondary hidden" data-doc-cancel>Hủy</button>
    <button type="button" class="btn-primary hidden" data-doc-save><i class="bi bi-check2" aria-hidden="true"></i> <span data-doc-save-label>Lưu</span></button>
    <button type="button" class="btn-secondary" data-contract-print="contract-document-{{ $contract->id }}" data-doc-print><i class="bi bi-printer" aria-hidden="true"></i> In / Lưu PDF</button>
    <a class="btn-primary" href="{{ route('hr-contracts.document', $contract) }}" data-doc-download><i class="bi bi-download" aria-hidden="true"></i> Tải Word</a>
</footer>
@include('hr.partials.modal-end')
@include('hr.partials.modal-start', ['modalId' => 'contract-files-'.$contract->id, 'modalTitle' => 'Kho hợp đồng đã ký · '.$contract->employee->name])
<div class="pcrm-modal-body space-y-5" data-modal-body>
    <p class="text-sm text-slate-500 dark:text-slate-400">{{ $contract->employee->code }} · {{ $contract->number }} · {{ $contract->typeLabel() }}</p>
    @can('manage-employee-contracts')
    <form method="POST" id="contract-files-form-{{ $contract->id }}" action="{{ route('hr-contracts.files', $contract) }}" enctype="multipart/form-data" data-contract-dropzone data-preview-upload="{{ route('hr-contracts.preview-upload', $contract) }}" class="rounded-xl border-2 border-dashed border-pcrm-200 bg-pcrm-50 p-4 dark:border-slate-600 dark:bg-slate-900/50">
        @csrf<input type="hidden" name="_modal" value="contract-files-{{ $contract->id }}">@include('hr.partials.errors', ['modalId' => 'contract-files-'.$contract->id])
        <div class="flex flex-wrap items-start gap-4"><span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-white text-xl text-pcrm-700 dark:bg-slate-800 dark:text-pcrm-200"><i class="bi bi-upload" aria-hidden="true"></i></span><div class="min-w-0 flex-1"><p class="text-sm font-semibold text-slate-900 dark:text-white">Kéo thả bản ký vào đây</p><p class="mt-1 text-xs leading-relaxed text-slate-500 dark:text-slate-400">PDF, JPG, PNG, DOCX hoặc Excel · tối đa 10 MB/tệp, 10 tệp và 50 MB/lần · gắn với {{ $contract->number }}</p><div class="mt-3 flex flex-wrap items-center gap-3"><input class="sr-only peer" type="file" id="contract-files-input-{{ $contract->id }}" name="files[]" multiple required accept=".pdf,.jpg,.jpeg,.png,.docx,.xlsx,.xls"><label class="btn-secondary btn-sm cursor-pointer peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-pcrm-600" for="contract-files-input-{{ $contract->id }}">Chọn tệp</label><span data-file-selection class="min-w-0 break-all text-xs text-slate-500 dark:text-slate-400" aria-live="polite">Chưa chọn tệp</span></div></div></div>
        <div data-upload-progress class="mt-4 hidden rounded-xl bg-white p-3 dark:bg-slate-800"><div class="mb-2 flex justify-between gap-3 text-xs font-semibold text-slate-700 dark:text-slate-200"><span data-upload-message aria-live="polite">Đang tải lên</span><span data-upload-percent class="tabular-nums text-pcrm-700 dark:text-pcrm-200">0%</span></div><progress class="h-3 w-full accent-pcrm-600" max="100" value="0" aria-label="Tiến trình tải bản ký"></progress></div>
        <p data-upload-error class="mt-3 hidden text-sm text-red-700 dark:text-red-300" role="alert"></p>
    </form>
    @endcan
    <div><div class="mb-3 flex items-center justify-between gap-3"><div><h3 class="text-sm font-bold text-slate-900 dark:text-white">Bản ký hợp đồng</h3><p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ $contract->files->count() ?: ($contract->file_path ? 1 : 0) }} tệp đã lưu · Tệp nháp sẽ được lưu khi xác nhận</p></div></div>
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
        @can('manage-employee-contracts')<div data-contract-drafts class="hidden"><div data-draft-list class="contents"></div></div>@endcan
        @forelse($contract->files as $file)
            @include('hr-contracts.partials.signed-file-card', ['fileName' => $file->file_name, 'downloadUrl' => route('hr-contract-files.download', $file), 'previewUrl' => route('hr-contract-files.preview', $file), 'thumbnailUrl' => route('hr-contract-files.thumbnail', $file)])
        @empty
            @if($contract->file_path)
                @include('hr-contracts.partials.signed-file-card', ['fileName' => $contract->file_name, 'downloadUrl' => route('hr-contracts.download', $contract), 'previewUrl' => route('hr-contracts.preview', $contract), 'thumbnailUrl' => route('hr-contracts.thumbnail', $contract)])
            @else
                <p class="text-sm text-slate-500 dark:text-slate-400">Chưa có bản ký cho hợp đồng này.</p>
            @endif
        @endforelse
        </div>
    </div>
</div>
<footer class="pcrm-modal-footer" data-modal-footer><button type="button" class="btn-secondary" onclick="closeModal('contract-files-{{ $contract->id }}')">Đóng</button>@can('manage-employee-contracts')<button type="submit" form="contract-files-form-{{ $contract->id }}" class="btn-primary">Lưu bản ký</button>@endcan</footer>
@include('hr.partials.modal-end')
@can('manage-employee-contracts')
@include('hr-contracts.partials.form-modal', ['modalId' => 'contract-'.$contract->id, 'modalTitle' => 'Sửa hợp đồng '.$contract->number])
@include('hr.partials.modal-start', ['modalId' => 'terminate-contract-'.$contract->id, 'modalTitle' => 'Chấm dứt hợp đồng '.$contract->number])
<form class="pcrm-modal-form" method="POST" action="{{ route('hr-contracts.terminate', $contract) }}">@csrf<input type="hidden" name="_modal" value="terminate-contract-{{ $contract->id }}"><div class="pcrm-modal-body space-y-4" data-modal-body>@include('hr.partials.errors', ['modalId' => 'terminate-contract-'.$contract->id])<p class="text-sm">Ghi nhận kết thúc hợp đồng này. Bản ký và lịch sử được giữ nguyên; trạng thái đi làm của nhân viên không thay đổi.</p><div><label class="form-label" for="terminate-date-{{ $contract->id }}">Ngày chấm dứt *</label><input id="terminate-date-{{ $contract->id }}" class="form-input" name="terminated_on" type="date" value="{{ old('_modal') === 'terminate-contract-'.$contract->id ? old('terminated_on') : today()->toDateString() }}" required></div><div><label class="form-label" for="terminate-reason-{{ $contract->id }}">Ghi chú chấm dứt *</label><textarea class="form-input" id="terminate-reason-{{ $contract->id }}" name="termination_reason" rows="3" maxlength="500" required>{{ old('_modal') === 'terminate-contract-'.$contract->id ? old('termination_reason') : '' }}</textarea></div></div><footer class="pcrm-modal-footer" data-modal-footer><button class="btn-secondary" type="button" onclick="closeModal('terminate-contract-{{ $contract->id }}')">Hủy</button><button class="btn-danger" type="submit">Xác nhận chấm dứt</button></footer></form>
@include('hr.partials.modal-end')
@include('hr.partials.modal-start', ['modalId' => 'archive-contract-'.$contract->id, 'modalTitle' => 'Lưu trữ hợp đồng'])
<form class="pcrm-modal-form" method="POST" action="{{ route('hr-contracts.destroy', $contract) }}">@csrf @method('DELETE')<div class="pcrm-modal-body" data-modal-body><p>Hợp đồng {{ $contract->number }} sẽ được ẩn khỏi danh sách. File và lịch sử được giữ lại.</p></div><footer class="pcrm-modal-footer" data-modal-footer><button type="button" class="btn-secondary" onclick="closeModal('archive-contract-{{ $contract->id }}')">Hủy</button><button class="btn-danger" type="submit">Xác nhận lưu trữ</button></footer></form>
@include('hr.partials.modal-end')
@endcan
