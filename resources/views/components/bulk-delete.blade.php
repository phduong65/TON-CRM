{{--
    Chọn nhiều & xoá hàng loạt cho trang danh sách. Dùng: <x-bulk-delete module="penalties" />
    - JS (resources/js/bulk-select.js) tự tìm các dòng có nút Xoá (onclick="openDelete...Modal(<id>, ...)")
      trong bảng, chèn cột checkbox + chọn tất cả; chọn ≥1 dòng thì hiện thanh thao tác dưới màn hình.
    - Gửi POST /bulk-delete/{module} → BulkDeleteController gọi lại destroy() của module cho từng mục.
    - Chỉ render khi user có quyền xoá của module (cùng permission với route destroy).
--}}
@props(['module', 'approveRoute' => null, 'approvePermission' => null])
@php
    $canApprove = $approveRoute && $approvePermission && auth()->user()?->can($approvePermission);
    $cfg = \App\Http\Controllers\BulkDeleteController::MODULES[$module] ?? null;
    $can = $cfg && auth()->user()?->can($cfg[2]);
    $label = $cfg[3] ?? 'mục';
    $hasDeleteType = $cfg[4] ?? false;
    $deactivateOnly = in_array($module, \App\Http\Controllers\BulkDeleteController::DEACTIVATE_ONLY, true);
@endphp
@if ($can)
    <script type="application/json" id="bulk-delete-config">@json(['module' => $module, 'label' => $label])</script>

    {{-- Thanh thao tác nổi — hiện khi có ít nhất 1 dòng được chọn --}}
    <div id="bulkBar" class="bulk-bar" role="region" aria-label="Thao tác hàng loạt" aria-hidden="true">
        <div class="bulk-bar-count">
            <span class="bulk-bar-badge" id="bulkBarCount">0</span>
            <span>{{ $label }} đã chọn</span>
        </div>
        <div class="bulk-bar-actions">
            <button type="button" class="bulk-bar-clear" data-bulk-clear>
                <i class="bi bi-x-lg"></i><span class="hidden sm:inline">Bỏ chọn</span>
            </button>
            @if ($canApprove)
                <form method="POST" action="{{ $approveRoute }}" id="bulkApproveForm" class="contents">
                    @csrf
                    <div data-bulk-approve-ids></div>
                    <button type="button" class="bulk-bar-approve" data-bulk-approve>
                        <i class="bi bi-check2-all"></i><span>Duyệt</span>
                    </button>
                </form>
            @endif
            <button type="button" class="btn-danger bulk-bar-delete" data-bulk-delete>
                <i class="bi bi-trash3"></i>
                <span>{{ $deactivateOnly ? 'Vô hiệu hoá' : 'Xoá' }}</span>
            </button>
        </div>
    </div>

    {{-- Modal xác nhận --}}
    <div id="bulkDeleteModal" class="hidden fixed inset-0 bg-black/50 z-[60] flex items-center justify-center p-2 sm:p-4"
         onclick="if(event.target===this)closeModal('bulkDeleteModal')">
        <div class="bg-white dark:bg-slate-800 rounded-xl shadow-2xl w-full max-w-md p-4 sm:p-6">
            <div class="flex items-center gap-3 mb-4">
                <div class="w-10 h-10 rounded-full bg-red-100 dark:bg-red-900/30 flex items-center justify-center shrink-0">
                    <i class="bi bi-trash3 text-red-600 dark:text-red-400"></i>
                </div>
                <div>
                    <h3 class="font-semibold text-slate-900 dark:text-white">
                        {{ $deactivateOnly ? 'Vô hiệu hoá' : 'Xoá' }} <span data-bulk-count>0</span> {{ $label }}
                    </h3>
                    <p class="text-sm text-slate-500 dark:text-slate-400">
                        {{ $deactivateOnly ? 'Các mục sẽ chuyển sang trạng thái ngừng hoạt động.' : 'Hành động này không thể hoàn tác.' }}
                    </p>
                </div>
            </div>

            <form id="bulkDeleteForm" method="POST" action="{{ route('bulk-delete', $module) }}">
                @csrf
                <div data-bulk-ids></div>

                @if ($hasDeleteType)
                    <fieldset class="space-y-2 mb-4">
                        <legend class="sr-only">Kiểu xoá</legend>
                        <label class="bulk-option">
                            <input type="radio" name="_delete_type" value="deactivate" class="bulk-check bulk-radio" checked>
                            <span>
                                <span class="block text-sm font-medium text-slate-800 dark:text-slate-200">Vô hiệu hoá</span>
                                <span class="block text-xs text-slate-500 dark:text-slate-400">Giữ lại dữ liệu, chỉ chuyển sang ngừng hoạt động.</span>
                            </span>
                        </label>
                        <label class="bulk-option">
                            <input type="radio" name="_delete_type" value="permanent" class="bulk-check bulk-radio">
                            <span>
                                <span class="block text-sm font-medium text-slate-800 dark:text-slate-200">Xoá khỏi hệ thống</span>
                                <span class="block text-xs text-slate-500 dark:text-slate-400">Xoá vĩnh viễn, <span class="font-semibold text-red-600 dark:text-red-400">không thể hoàn tác</span>. Mục còn dữ liệu liên quan sẽ bị bỏ qua.</span>
                            </span>
                        </label>
                    </fieldset>
                @endif

                <p class="text-xs text-slate-500 dark:text-slate-400 mb-5">
                    Mỗi mục được xử lý như khi xoá từng mục: mục không đủ điều kiện sẽ được bỏ qua và báo lại.
                </p>

                <div class="flex gap-3">
                    <button type="button" onclick="closeModal('bulkDeleteModal')" class="btn-secondary flex-1">Huỷ</button>
                    <button type="submit" class="btn-danger flex-1 justify-center" data-modal-confirm>
                        {{ $deactivateOnly ? 'Vô hiệu hoá' : 'Xác nhận' }}
                    </button>
                </div>
            </form>
        </div>
    </div>
@endif
