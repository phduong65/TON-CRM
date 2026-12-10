@include('hr.partials.modal-start', ['modalId' => 'import-assets', 'modalTitle' => 'Nhập tài sản từ file'])
<form method="POST" action="{{ route('assets.import') }}" enctype="multipart/form-data" class="pcrm-modal-form" id="assets-import-form">
    @csrf
    <input type="hidden" name="_modal" value="import-assets">
    <div class="pcrm-modal-body space-y-5" data-modal-body>
        @if($errors->has('file') && old('_modal') === 'import-assets')
            <div class="rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800 dark:border-red-900 dark:bg-red-950 dark:text-red-200" role="alert">
                <p class="mb-1 font-semibold"><i class="bi bi-exclamation-circle" aria-hidden="true"></i> Không thể nhập tài sản</p>
                @foreach($errors->get('file') as $message)<p>{{ $message }}</p>@endforeach
            </div>
        @endif

        <div class="flex items-start gap-3 rounded-xl bg-pcrm-50 p-4 text-sm text-pcrm-900 dark:bg-pcrm-950 dark:text-pcrm-100">
            <span class="grid h-10 w-10 shrink-0 place-items-center rounded-lg bg-white text-pcrm-700 dark:bg-slate-800 dark:text-pcrm-200"><i class="bi bi-file-earmark-spreadsheet text-lg" aria-hidden="true"></i></span>
            <div><p class="font-semibold">Nhập danh sách tài sản nhanh chóng</p><p class="mt-1 text-slate-600 dark:text-slate-300">Tải file mẫu, điền thông tin rồi tải lên để hệ thống kiểm tra trước khi nhập.</p></div>
        </div>

        <section class="rounded-xl border border-slate-200 p-4 dark:border-slate-700" aria-labelledby="asset-import-template-title">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-start gap-3"><span class="grid h-8 w-8 shrink-0 place-items-center rounded-lg bg-pcrm-50 text-sm font-bold text-pcrm-700 dark:bg-pcrm-950 dark:text-pcrm-200">1</span><div><h3 class="font-semibold" id="asset-import-template-title">Chuẩn bị file dữ liệu</h3><p class="mt-1 text-xs text-slate-500">Sử dụng file mẫu để điền thông tin tài sản.</p></div></div>
                <a class="btn-secondary btn-sm" href="{{ route('assets.import-template') }}"><i class="bi bi-download" aria-hidden="true"></i> Tải file mẫu CSV</a>
            </div>
            <div class="mt-4 rounded-lg bg-slate-50 px-4 py-3 text-xs leading-relaxed text-slate-600 dark:bg-slate-900 dark:text-slate-300">
                <p><strong>Cột bắt buộc:</strong> code, name, category (tên nhóm đang dùng).</p>
                <p class="mt-1"><strong>Chi nhánh:</strong> branch_code là mã chi nhánh; có thể bỏ trống nếu bạn chỉ quản lý một chi nhánh.</p>
                <p class="mt-1"><strong>Quy ước:</strong> ngày dạng YYYY-MM-DD; status gồm stock, repair, lost hoặc disposed.</p>
            </div>
        </section>

        <section class="rounded-xl border border-slate-200 p-4 dark:border-slate-700" aria-labelledby="asset-import-upload-title">
            <div class="flex items-start gap-3"><span class="grid h-8 w-8 shrink-0 place-items-center rounded-lg bg-pcrm-50 text-sm font-bold text-pcrm-700 dark:bg-pcrm-950 dark:text-pcrm-200">2</span><div><h3 class="font-semibold" id="asset-import-upload-title">Chọn file để nhập</h3><p class="mt-1 text-xs text-slate-500">CSV hoặc XLSX · tối đa 5 MB và 500 dòng.</p></div></div>
            <div class="mt-4 flex flex-wrap items-center gap-3 rounded-xl border border-dashed border-pcrm-200 bg-pcrm-50/40 p-4 dark:border-slate-600 dark:bg-slate-900/30">
                <span class="grid h-11 w-11 shrink-0 place-items-center rounded-lg bg-white text-pcrm-700 dark:bg-slate-800 dark:text-pcrm-200"><i class="bi bi-cloud-arrow-up text-xl" aria-hidden="true"></i></span>
                <div class="min-w-0 flex-1"><p class="break-all text-sm font-semibold" id="assets-import-filename">Chưa chọn file</p><p class="mt-1 text-xs text-slate-500" id="assets-import-fileinfo">Chọn file CSV hoặc Excel từ thiết bị của bạn.</p></div>
                <label for="assets-import-file" class="btn-secondary btn-sm cursor-pointer"><i class="bi bi-folder2-open" aria-hidden="true"></i> <span id="assets-import-action">Chọn file</span></label>
                <input class="sr-only" id="assets-import-file" type="file" name="file" required accept=".csv,.xlsx" aria-describedby="assets-import-fileinfo">
                <button type="button" class="btn-danger btn-sm hidden" id="assets-import-clear" aria-label="Bỏ file đã chọn"><i class="bi bi-trash" aria-hidden="true"></i> Bỏ chọn</button>
            </div>
        </section>
        <div class="flex items-start gap-2 text-xs leading-relaxed text-slate-500"><i class="bi bi-info-circle mt-0.5 text-pcrm-700 dark:text-pcrm-300" aria-hidden="true"></i><p>Toàn bộ file được kiểm tra trước. Nếu có lỗi, hệ thống sẽ báo theo từng dòng và không lưu dữ liệu.</p></div>
    </div>
    <footer class="pcrm-modal-footer" data-modal-footer><button type="button" class="btn-secondary" onclick="closeModal('import-assets')">Huỷ</button><button type="submit" class="btn-primary"><i class="bi bi-upload" aria-hidden="true"></i> Nhập tài sản</button></footer>
</form>
@include('hr.partials.modal-end')
