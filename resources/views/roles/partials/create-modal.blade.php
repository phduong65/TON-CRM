@php $isCreateRoleErr = old('_modal') === 'createRoleModal'; @endphp
<div id="createRoleModal" class="hidden fixed inset-0 bg-black/60 backdrop-blur-xs z-50 flex items-center justify-center p-2 sm:p-4 transition-all"
     onclick="if(event.target===this)closeModal('createRoleModal')">
    <div class="pcrm-dialog max-w-4xl animate-in fade-in zoom-in-95 duration-150" role="dialog" aria-modal="true" aria-labelledby="createRoleTitle">
        <div class="pcrm-dialog-head">
            <span class="pcrm-dialog-icon bg-gradient-to-br from-blue-500/15 to-indigo-500/25 text-pcrm-600 dark:text-pcrm-400 border border-blue-500/20" aria-hidden="true">
                <i class="bi bi-shield-plus text-lg"></i>
            </span>
            <div class="min-w-0 flex-1">
                <h3 id="createRoleTitle" class="pcrm-dialog-title font-bold text-slate-900 dark:text-white">Thêm vai trò mới</h3>
                <p class="pcrm-dialog-sub text-xs text-slate-500 dark:text-slate-400">Đặt định danh vai trò và cấu hình chi tiết các quyền hạn được phép thực thi</p>
            </div>
            <button type="button" onclick="closeModal('createRoleModal')" class="pcrm-dialog-close" aria-label="Đóng">
                <i class="bi bi-x-lg"></i>
            </button>
        </div>

        <form action="{{ route('roles.store') }}" method="POST" class="pcrm-dialog-form">
            @csrf
            <input type="hidden" name="_modal" value="createRoleModal">

            <div class="pcrm-dialog-body space-y-5">
                <section class="pcrm-form-section">
                    <label for="createRoleName" class="form-label font-medium text-slate-700 dark:text-slate-300">
                        Mã định danh vai trò <span class="text-rose-500">*</span>
                    </label>
                    <div class="flex flex-col sm:flex-row sm:items-center gap-3">
                        <div class="relative flex-1 sm:max-w-sm">
                            <i class="bi bi-tag absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-xs"></i>
                            <input type="text" id="createRoleName" name="name" class="form-input pl-8.5 sm:max-w-sm font-mono text-sm"
                                   value="{{ $isCreateRoleErr ? old('name') : '' }}" placeholder="VD: supervisor" required
                                   aria-describedby="createRoleNameHelp">
                        </div>
                        <div class="flex items-center gap-1.5 flex-wrap">
                            <span class="text-[11px] text-slate-400">Gợi ý:</span>
                            <button type="button" onclick="document.getElementById('createRoleName').value='supervisor'"
                                    class="px-2 py-0.5 rounded text-[11px] bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-600 dark:text-slate-300 font-mono transition-colors">
                                supervisor
                            </button>
                            <button type="button" onclick="document.getElementById('createRoleName').value='cashier'"
                                    class="px-2 py-0.5 rounded text-[11px] bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-600 dark:text-slate-300 font-mono transition-colors">
                                cashier
                            </button>
                            <button type="button" onclick="document.getElementById('createRoleName').value='accountant'"
                                    class="px-2 py-0.5 rounded text-[11px] bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-600 dark:text-slate-300 font-mono transition-colors">
                                accountant
                            </button>
                        </div>
                    </div>
                    <p id="createRoleNameHelp" class="pcrm-help mt-1.5 text-xs text-slate-400">
                        Chỉ sử dụng chữ thường không dấu và dấu gạch dưới, không dùng khoảng trắng. Ví dụ: <span class="font-mono text-pcrm-600 dark:text-pcrm-400">team_leader</span>, <span class="font-mono text-pcrm-600 dark:text-pcrm-400">shift_leader</span>
                    </p>
                    @if ($isCreateRoleErr) @error('name') <p class="form-error mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror @endif
                </section>

                <section class="pcrm-form-section">
                    <div class="pcrm-form-section-head mb-3">
                        <div class="flex items-center justify-between">
                            <h4 class="pcrm-form-section-title font-semibold text-slate-900 dark:text-white text-sm">
                                Cấu hình danh mục quyền hạn
                            </h4>
                            <span class="text-xs text-slate-400">Tick chọn quyền theo từng phân hệ</span>
                        </div>
                        <p class="pcrm-help mt-0.5 text-xs text-slate-400">
                            Bạn có thể bấm "Chọn nhóm" trên từng module để cấp nhanh toàn bộ quyền của nhóm đó.
                        </p>
                    </div>
                    @if ($isCreateRoleErr) @error('permissions') <p class="form-error mb-2 text-xs text-rose-500">{{ $message }}</p> @enderror @endif
                    <x-permission-picker id="createRolePerms" :groups="$permissionGroups"
                                         :checked="$isCreateRoleErr ? old('permissions', []) : []" />
                </section>
            </div>

            <div class="pcrm-dialog-foot bg-slate-50 dark:bg-slate-800/80 border-t border-slate-200/80 dark:border-slate-700 p-4 flex items-center justify-between">
                <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400">
                    Đã chọn <strong data-perm-total class="text-pcrm-600 dark:text-pcrm-400 tabular-nums text-base">0</strong> quyền hạn
                </p>
                <div class="flex items-center gap-2">
                    <button type="button" onclick="closeModal('createRoleModal')" class="btn-secondary text-xs sm:text-sm">Hủy bỏ</button>
                    <button type="submit" class="btn-primary text-xs sm:text-sm shadow-sm inline-flex items-center gap-1.5">
                        <i class="bi bi-check2 text-base"></i>
                        <span>Tạo vai trò</span>
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>
