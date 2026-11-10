@php $isEditRoleErr = old('_modal') === 'editRoleModal'; @endphp
<div id="editRoleModal" class="hidden fixed inset-0 bg-black/60 backdrop-blur-xs z-50 flex items-center justify-center p-2 sm:p-4 transition-all"
     onclick="if(event.target===this)closeModal('editRoleModal')">
    <div class="pcrm-dialog max-w-4xl animate-in fade-in zoom-in-95 duration-150" role="dialog" aria-modal="true" aria-labelledby="editRoleTitle">
        <div class="pcrm-dialog-head">
            <span class="pcrm-dialog-icon bg-gradient-to-br from-amber-500/15 to-orange-500/25 text-amber-600 dark:text-amber-400 border border-amber-500/20" aria-hidden="true">
                <i class="bi bi-pencil-square text-lg"></i>
            </span>
            <div class="min-w-0 flex-1">
                <h3 id="editRoleTitle" class="pcrm-dialog-title font-bold text-slate-900 dark:text-white flex items-center gap-2 flex-wrap">
                    <span>Sửa vai trò:</span>
                    <span id="editRoleTitleName" class="font-mono text-pcrm-600 dark:text-pcrm-400"></span>
                </h3>
                <p class="pcrm-dialog-sub text-xs text-slate-500 dark:text-slate-400">
                    Mọi thay đổi phân quyền sẽ được đồng bộ ngay lập tức cho các tài khoản đang nắm vai trò này
                </p>
            </div>
            <button type="button" onclick="closeModal('editRoleModal')" class="pcrm-dialog-close" aria-label="Đóng">
                <i class="bi bi-x-lg"></i>
            </button>
        </div>

        <form id="editRoleForm" method="POST" class="pcrm-dialog-form">
            @csrf @method('PUT')
            <input type="hidden" name="_modal" value="editRoleModal">
            <input type="hidden" name="_edit_id" id="editRoleId">

            <div class="pcrm-dialog-body space-y-5">
                <section class="pcrm-form-section">
                    <label for="editRoleName" class="form-label font-medium text-slate-700 dark:text-slate-300">
                        Mã định danh vai trò <span class="text-rose-500">*</span>
                    </label>
                    <div class="relative sm:max-w-sm">
                        <i class="bi bi-tag absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-xs"></i>
                        <input type="text" id="editRoleName" name="name" class="form-input pl-8.5 sm:max-w-sm font-mono text-sm"
                               required aria-describedby="editRoleNameHelp">
                    </div>
                    <p id="editRoleNameHelp" class="pcrm-help mt-1.5 text-xs text-slate-400">
                        Chữ thường và dấu gạch dưới (không đổi nếu là vai trò mặc định hệ thống)
                    </p>
                    @if ($isEditRoleErr) @error('name') <p class="form-error mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror @endif
                </section>

                <section class="pcrm-form-section">
                    <div class="pcrm-form-section-head mb-3">
                        <div class="flex items-center justify-between">
                            <h4 class="pcrm-form-section-title font-semibold text-slate-900 dark:text-white text-sm">
                                Danh mục quyền hạn áp dụng
                            </h4>
                            <span class="text-xs text-slate-400">Điều chỉnh quyền hạn theo từng phân hệ</span>
                        </div>
                        <p class="pcrm-help mt-0.5 text-xs text-slate-400">
                            Bỏ chọn một quyền sẽ thu hồi quyền tương ứng của tất cả nhân sự thuộc vai trò này.
                        </p>
                    </div>
                    @if ($isEditRoleErr) @error('permissions') <p class="form-error mb-2 text-xs text-rose-500">{{ $message }}</p> @enderror @endif
                    <x-permission-picker id="editRolePerms" :groups="$permissionGroups" />
                </section>
            </div>

            <div class="pcrm-dialog-foot bg-slate-50 dark:bg-slate-800/80 border-t border-slate-200/80 dark:border-slate-700 p-4 flex items-center justify-between">
                <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400">
                    Đã chọn <strong data-perm-total class="text-pcrm-600 dark:text-pcrm-400 tabular-nums text-base">0</strong> quyền hạn
                </p>
                <div class="flex items-center gap-2">
                    <button type="button" onclick="closeModal('editRoleModal')" class="btn-secondary text-xs sm:text-sm">Hủy bỏ</button>
                    <button type="submit" class="btn-primary text-xs sm:text-sm shadow-sm inline-flex items-center gap-1.5">
                        <i class="bi bi-check2 text-base"></i>
                        <span>Lưu thay đổi</span>
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>
