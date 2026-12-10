{{-- Trình soạn mẫu hợp đồng dùng chung (tạo mới + sửa). Dữ liệu mẫu nạp bằng fetch từ contract-templates.editor;
     logic ở public/js/contract-editor*.js. Cần: $branches, $teams, $positions, $editorOld (mảng hoặc null). --}}
@php
    $modalId = 'contract-template-editor';
    $editorTypes = array_diff_key(\App\Models\EmployeeContract::TYPES, array_flip(\App\Models\EmployeeContract::LEGACY_TYPES));
    $legacyTypes = array_intersect_key(\App\Models\EmployeeContract::TYPES, array_flip(\App\Models\EmployeeContract::LEGACY_TYPES));
    $canAllBranches = auth()->user()->can('manage-hr-all-branches');
@endphp
<div id="{{ $modalId }}" class="hidden fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-1 sm:p-3" role="dialog" aria-modal="true" aria-labelledby="{{ $modalId }}-heading" data-no-esc data-no-dirty-guard
     data-editor-url="{{ route('contract-templates.editor', ['template' => '__ID__']) }}"
     data-store-url="{{ route('contract-templates.store') }}"
     data-preview-url="{{ route('contract-templates.render-preview') }}"
     data-default-branch="{{ $canAllBranches ? '' : $branches->first()?->id }}">
    <form class="pcrm-modal-panel ce-modal-panel rounded-2xl bg-white text-slate-800 shadow-xl dark:bg-slate-800 dark:text-slate-100" method="POST" action="{{ route('contract-templates.store') }}" enctype="multipart/form-data" data-editor-form novalidate>
        @csrf
        <input type="hidden" name="_method" value="PUT" disabled data-editor-method>
        <input type="hidden" name="_modal" value="{{ $modalId }}">
        <input type="hidden" name="_editor_template_id" value="" data-editor-template-id>
        <input type="hidden" name="content_format" value="html">
        <input type="hidden" name="content" value="" data-editor-content>

        <header class="pcrm-modal-header flex items-center justify-between gap-4 border-b border-slate-200 px-4 py-3 dark:border-slate-700" data-modal-header>
            <h2 id="{{ $modalId }}-heading" class="truncate text-lg font-bold" data-editor-heading>Tạo mẫu hợp đồng</h2>
            <button type="button" class="btn-ghost" aria-label="Đóng trình soạn" data-editor-close><i class="bi bi-x-lg" aria-hidden="true"></i></button>
        </header>

        <div class="flex min-h-0 flex-1 flex-col gap-3 overflow-hidden p-3 sm:p-4" data-modal-body>
            <div data-editor-server-errors>@include('hr.partials.errors')</div>
            <p class="hidden rounded-lg bg-red-50 p-3 text-sm text-red-800 dark:bg-red-950 dark:text-red-200" role="alert" data-editor-load-error></p>
            <p class="hidden rounded-lg bg-red-50 p-3 text-sm text-red-800 dark:bg-red-950 dark:text-red-200" role="alert" data-editor-client-error></p>

            <div class="ce-head">
                <div class="ce-head-name">
                    <label class="form-label" for="{{ $modalId }}-name">Tên mẫu *</label>
                    <input class="form-input w-full" id="{{ $modalId }}-name" name="name" maxlength="255" required data-editor-name>
                </div>
                <fieldset class="ce-head-types">
                    <legend class="form-label">Loại hợp đồng áp dụng *</legend>
                    <div class="flex flex-wrap gap-1">
                        @foreach($editorTypes as $code => $label)
                            <label class="ce-chip-option"><input type="checkbox" name="type_codes[]" value="{{ $code }}"><span>{{ $label }}</span></label>
                        @endforeach
                        @foreach($legacyTypes as $code => $label)
                            <label class="ce-chip-option hidden" data-legacy-type><input type="checkbox" name="type_codes[]" value="{{ $code }}"><span>{{ $label }} (loại cũ)</span></label>
                        @endforeach
                    </div>
                </fieldset>
            <details class="ce-advanced rounded-xl border border-slate-200 text-sm dark:border-slate-700" data-editor-advanced>
                <summary class="ce-advanced-toggle cursor-pointer font-semibold"><i class="bi bi-sliders" aria-hidden="true"></i><span>Phạm vi áp dụng nâng cao</span><i class="bi bi-chevron-down ce-advanced-chevron" aria-hidden="true"></i></summary>
                <div class="ce-advanced-body grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-3">
                    <div class="ce-advanced-intro md:col-span-2 xl:col-span-3"><span class="ce-advanced-icon"><i class="bi bi-diagram-3" aria-hidden="true"></i></span><div><p class="font-bold">Phạm vi sử dụng mẫu</p><p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Chọn đối tượng áp dụng và tệp gốc đi kèm. Bỏ trống phòng ban hoặc chức danh để áp dụng cho tất cả.</p></div></div>
                    <div>
                        <label class="form-label" for="{{ $modalId }}-branch">Chi nhánh</label>
                        <select class="form-input w-full" id="{{ $modalId }}-branch" name="branch_id" data-editor-branch>
                            @if($canAllBranches)<option value="">Dùng chung mọi chi nhánh</option>@endif
                            @foreach($branches as $branch)<option value="{{ $branch->id }}">{{ $branch->name }}</option>@endforeach
                        </select>
                    </div>
                    <div>
                        <label class="form-label" for="{{ $modalId }}-group">Khối nhân sự</label>
                        <select class="form-input w-full" id="{{ $modalId }}-group" name="employment_group" data-editor-group>
                            <option value="all">Tất cả khối</option>
                            <option value="office">Khối văn phòng</option>
                            <option value="operations">Khối sản xuất, vận hành</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label" for="{{ $modalId }}-teams">Phòng ban (bỏ trống = mọi phòng ban)</label>
                        <select class="form-input w-full" id="{{ $modalId }}-teams" name="team_ids[]" multiple size="4" data-editor-teams>
                            @foreach($teams as $team)<option value="{{ $team->id }}">{{ $team->name }}</option>@endforeach
                        </select>
                    </div>
                    <div>
                        <label class="form-label" for="{{ $modalId }}-positions">Chức danh (bỏ trống = mọi chức danh)</label>
                        <select class="form-input w-full" id="{{ $modalId }}-positions" name="position_ids[]" multiple size="4" data-editor-positions>
                            @foreach($positions as $position)<option value="{{ $position->id }}">{{ $position->name }}</option>@endforeach
                        </select>
                    </div>
                    <div class="md:col-span-2">
                        <span class="form-label">Tệp Word/PDF gốc · tối đa 10 MB</span>
                        <div class="ce-file-picker"><input class="sr-only peer" type="file" id="{{ $modalId }}-file" name="file" accept=".docx,.pdf" data-editor-file><label class="btn-secondary btn-sm cursor-pointer peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-pcrm-600" for="{{ $modalId }}-file"><i class="bi bi-upload" aria-hidden="true"></i> Chọn tệp</label><p class="min-w-0 break-all text-xs text-slate-500" data-editor-file-name aria-live="polite"></p></div>
                        <label class="mt-3 flex items-start gap-2 text-xs leading-5 text-slate-600 dark:text-slate-300" for="{{ $modalId }}-read-word">
                            <input type="checkbox" id="{{ $modalId }}-read-word" name="read_word_content" value="1">
                            Đọc nội dung từ tệp Word (thay nội dung đang soạn bằng chữ trong tệp, không giữ định dạng)
                        </label>
                    </div>
                </div>
            </details>
            </div>

            <div class="ce-layout">
                <div class="ce-main" data-doczoom>
                    <x-doc.toolbar mode="template" :id="$modalId" aria-controls="{{ $modalId }}-page" />
                    <p class="hidden rounded-lg bg-amber-50 p-2 text-sm text-amber-800 dark:bg-amber-950 dark:text-amber-200" data-editor-converted>Mẫu này đang ở dạng văn bản thuần và vừa được chuyển sang trình soạn. Kiểm tra lại rồi bấm "Lưu mẫu" để lưu dạng mới.</p>
                    <x-doc.stage id="{{ $modalId }}-page" contenteditable="true" role="textbox" aria-multiline="true" aria-label="Nội dung mẫu hợp đồng" tabindex="0" spellcheck="false" data-editor-page />

                </div>

                <aside class="ce-panel" aria-label="Công cụ bổ trợ">
                    <div class="ce-tabs" role="tablist" aria-label="Bảng bổ trợ">
                        <button type="button" class="ce-tab" role="tab" id="{{ $modalId }}-tab-fields" aria-controls="{{ $modalId }}-panel-fields" aria-selected="true" tabindex="0" data-editor-tab="fields">Trường</button>
                        <button type="button" class="ce-tab" role="tab" id="{{ $modalId }}-tab-preview" aria-controls="{{ $modalId }}-panel-preview" aria-selected="false" tabindex="-1" data-editor-tab="preview">Xem trước</button>
                        <button type="button" class="ce-tab" role="tab" id="{{ $modalId }}-tab-help" aria-controls="{{ $modalId }}-panel-help" aria-selected="false" tabindex="-1" data-editor-tab="help">Hướng dẫn</button>
                    </div>
                    <div class="ce-tabpanel" role="tabpanel" id="{{ $modalId }}-panel-fields" aria-labelledby="{{ $modalId }}-tab-fields" data-editor-panel="fields">
                        <label class="sr-only" for="{{ $modalId }}-field-search">Tìm trường</label>
                        <input class="form-input mb-3 w-full" type="search" id="{{ $modalId }}-field-search" placeholder="Tìm trường: họ tên, lương, CCCD…" data-field-search>
                        <div data-field-list></div>
                    </div>
                    <div class="ce-tabpanel hidden" role="tabpanel" id="{{ $modalId }}-panel-preview" aria-labelledby="{{ $modalId }}-tab-preview" data-editor-panel="preview">
                        <div class="mb-2 flex items-start justify-between gap-2">
                            <p class="text-xs text-slate-500" data-editor-preview-sample></p>
                            <button type="button" class="btn-secondary btn-sm" data-preview-refresh><i class="bi bi-arrow-repeat" aria-hidden="true"></i> Làm mới</button>
                        </div>
                        <div class="mb-2 hidden rounded-lg bg-amber-50 p-2 text-xs text-amber-800 dark:bg-amber-950 dark:text-amber-200" role="status" data-editor-preview-warning>
                            Thông tin công ty chưa đủ. <span data-editor-preview-missing></span>
                            <a class="font-semibold underline" href="{{ route('contract-templates.index', ['section' => 'company']) }}" data-editor-preview-company>Thiết lập thông tin công ty</a>
                        </div>
                        <div class="contract-a4-mini"><div class="contract-a4" data-editor-preview aria-live="polite"></div></div>
                    </div>
                    <div class="ce-tabpanel hidden text-sm" role="tabpanel" id="{{ $modalId }}-panel-help" aria-labelledby="{{ $modalId }}-tab-help" data-editor-panel="help">
                        <ul class="list-disc space-y-2 pl-5">
                            <li>Bấm một trường ở tab "Trường" để chèn tại con trỏ, hoặc kéo thả vào trang.</li>
                            <li>Gõ <code>@{{ho_ten}}</code> (hoặc tên cũ như <code>@{{employee_name}}</code>) rồi gõ tiếp — chữ tự đổi thành thẻ trường.</li>
                            <li>Bấm vào thẻ trường để đổi sang trường khác hoặc xóa; kéo thẻ để di chuyển.</li>
                            <li>"Điều kiện": đoạn chỉ được in khi trường đã chọn có giá trị (ví dụ phụ cấp chức vụ).</li>
                            <li>Dán từ Word: giữ đậm/nghiêng/gạch chân, căn lề, danh sách, bảng; bỏ ảnh và định dạng lạ.</li>
                            <li>Phím tắt: Ctrl+Z hoàn tác, Ctrl+Y làm lại, Ctrl+B/I/U, Esc đóng (hỏi nếu chưa lưu).</li>
                        </ul>
                    </div>
                </aside>
            </div>
        </div>

        <footer class="pcrm-modal-footer flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 px-4 py-3 dark:border-slate-700" data-modal-footer>
            <p class="ce-counter text-sm text-slate-500" aria-live="polite" data-editor-counter>0 trường ghép · 0 ký tự</p>
            <div class="flex gap-2">
                <button type="button" class="btn-secondary" data-editor-close data-modal-cancel>Hủy</button>
                <button type="submit" class="btn-primary" data-editor-save>Lưu mẫu</button>
            </div>
        </footer>
    </form>

    <div class="ce-popover hidden" role="dialog" aria-label="Đổi thẻ trường" data-editor-popover="chip">
        <label class="form-label" for="{{ $modalId }}-chip-search">Đổi trường ghép</label>
        <input type="search" class="form-input mb-2 w-full" id="{{ $modalId }}-chip-search" placeholder="Tìm trường theo tên hoặc mã..." autocomplete="off" data-chip-search>
        <div class="ce-chip-results" data-chip-results aria-label="Danh sách trường ghép"></div>
        <div class="mt-2 flex items-center justify-between gap-2 border-t border-slate-200 pt-2 dark:border-slate-700">
            <button type="button" class="btn-ghost text-red-600" data-chip-remove><i class="bi bi-trash3" aria-hidden="true"></i> Xóa thẻ</button>
            <button type="button" class="btn-secondary btn-sm" data-chip-cancel>Đóng</button>
        </div>
    </div>
    <div class="ce-popover hidden" role="dialog" aria-label="Đoạn điều kiện" data-editor-popover="condition">
        <label class="form-label" for="{{ $modalId }}-condition-select">Chỉ in đoạn đang chọn khi trường này có giá trị</label>
        <select class="form-input mb-3 w-full" id="{{ $modalId }}-condition-select" data-condition-select></select>
        <div class="flex flex-wrap justify-end gap-2">
            <button type="button" class="btn-ghost text-red-600" data-condition-remove>Bỏ điều kiện</button>
            <button type="button" class="btn-secondary" data-popover-cancel>Hủy</button>
            <button type="button" class="btn-primary" data-condition-apply>Áp dụng</button>
        </div>
    </div>
    <div class="ce-popover hidden" role="dialog" aria-label="Chèn bảng" data-editor-popover="table">
        <div class="mb-3 grid grid-cols-2 gap-2">
            <div><label class="form-label" for="{{ $modalId }}-table-rows">Số hàng</label><input class="form-input w-full" type="number" id="{{ $modalId }}-table-rows" min="1" max="50" value="2" data-table-rows></div>
            <div><label class="form-label" for="{{ $modalId }}-table-cols">Số cột</label><input class="form-input w-full" type="number" id="{{ $modalId }}-table-cols" min="1" max="20" value="3" data-table-cols></div>
        </div>
        <div class="flex justify-end gap-2">
            <button type="button" class="btn-secondary" data-popover-cancel>Hủy</button>
            <button type="button" class="btn-primary" data-table-insert>Chèn bảng</button>
        </div>
    </div>
</div>
@if($editorOld)
<script type="application/json" id="contract-editor-old">@json($editorOld)</script>
@endif
