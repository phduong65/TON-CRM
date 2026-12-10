{{-- Modal xem trước mẫu hợp đồng dùng chung cho mọi mẫu. Logic: public/js/contract-template-preview.js. Cần: $branches. --}}
@php $previewId = 'contract-template-preview'; @endphp
<div id="{{ $previewId }}" class="hidden fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-1 sm:p-3" role="dialog" aria-modal="true" aria-labelledby="{{ $previewId }}-heading" onclick="if(event.target === this) closeModal(this.id)"
     data-editor-url="{{ route('contract-templates.editor', ['template' => '__ID__']) }}"
     data-preview-url="{{ route('contract-templates.render-preview') }}"
     data-samples-url="{{ route('contract-templates.samples') }}"
     data-blank-url="{{ route('contract-templates.download', ['template' => '__ID__']) }}"
     data-current-url="{{ route('contract-templates.preview', ['template' => '__ID__']) }}">
    <div class="pcrm-modal-panel ce-modal-panel rounded-2xl bg-white text-slate-800 shadow-xl dark:bg-slate-800 dark:text-slate-100">
        <header class="pcrm-modal-header flex items-center justify-between gap-4 border-b border-slate-200 px-4 py-3 dark:border-slate-700" data-modal-header>
            <h2 id="{{ $previewId }}-heading" class="truncate text-lg font-bold" data-preview-title>Xem trước mẫu</h2>
            <button type="button" class="btn-ghost" aria-label="Đóng xem trước" onclick="closeModal('{{ $previewId }}')"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
        </header>
        <div class="flex min-h-0 flex-1 flex-col gap-3 overflow-hidden p-3 sm:p-4" data-modal-body>
            <div class="grid grid-cols-1 gap-3 md:grid-cols-[minmax(0,16rem)_auto_minmax(0,1fr)] md:items-end">
                <div>
                    <label class="form-label" for="{{ $previewId }}-company">Công ty (theo chi nhánh)</label>
                    <select class="form-input w-full" id="{{ $previewId }}-company" data-preview-company>
                        @foreach($branches as $branch)<option value="{{ $branch->id }}">{{ $branch->name }}</option>@endforeach
                    </select>
                </div>
                <fieldset class="flex flex-wrap gap-3 text-sm">
                    <legend class="form-label">Dữ liệu điền</legend>
                    <label class="inline-flex items-center gap-2" for="{{ $previewId }}-mode-sample"><input type="radio" id="{{ $previewId }}-mode-sample" name="contract-preview-mode" value="sample" data-preview-mode> Người mẫu</label>
                    <label class="inline-flex items-center gap-2" for="{{ $previewId }}-mode-blank"><input type="radio" id="{{ $previewId }}-mode-blank" name="contract-preview-mode" value="blank" checked data-preview-mode> Mẫu trống</label>
                </fieldset>
                <div class="relative" data-preview-sample-box>
                    <label class="form-label" for="{{ $previewId }}-sample">Người mẫu</label>
                    <input class="form-input w-full" type="search" id="{{ $previewId }}-sample" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="{{ $previewId }}-sample-list" autocomplete="off" placeholder="Gõ tên hoặc mã nhân viên…" data-preview-sample-input>
                    <ul class="ce-listbox hidden" id="{{ $previewId }}-sample-list" role="listbox" aria-label="Kết quả tìm người mẫu" data-preview-sample-list></ul>
                </div>
            </div>
            <div class="hidden rounded-lg bg-amber-50 p-3 text-sm text-amber-800 dark:bg-amber-950 dark:text-amber-200" role="status" data-preview-warning>
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span>Thông tin công ty chưa đủ để in hợp đồng. <span data-preview-missing></span></span>
                    <a class="btn-secondary btn-sm" href="{{ route('contract-templates.index', ['section' => 'company']) }}" data-preview-company-link>Thiết lập thông tin công ty</a>
                </div>
            </div>
            <p class="hidden rounded-lg bg-red-50 p-3 text-sm text-red-800 dark:bg-red-950 dark:text-red-200" role="alert" data-preview-error></p>
            <div class="flex min-h-0 flex-1 flex-col gap-2" data-doczoom>
                <x-doc.toolbar mode="view" />
                <x-doc.stage data-contract-paper data-preview-paper aria-live="polite" />
            </div>
        </div>
        <footer class="pcrm-modal-footer flex flex-wrap items-center justify-end gap-2 border-t border-slate-200 px-4 py-3 dark:border-slate-700" data-modal-footer>
            <button type="button" class="btn-secondary" onclick="closeModal('{{ $previewId }}')">Đóng</button>
            <button type="button" class="btn-secondary" data-contract-print="{{ $previewId }}"><i class="bi bi-printer" aria-hidden="true"></i> In / Lưu PDF</button>
            <a class="btn-secondary" href="#" data-preview-blank-download><i class="bi bi-download" aria-hidden="true"></i> Tải mẫu trống</a>
            <a class="btn-secondary hidden" href="#" data-preview-current-download><i class="bi bi-download" aria-hidden="true"></i> Tải bản đang xem</a>
            <button type="button" class="btn-primary" data-preview-edit><i class="bi bi-pencil-square" aria-hidden="true"></i> Sửa mẫu</button>
        </footer>
    </div>
</div>
