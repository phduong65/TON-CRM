<div id="createTeamModal" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-2 sm:p-4"
     onclick="if(event.target===this)closeModal('createTeamModal')">
    <div class="bg-white dark:bg-slate-800 rounded-xl shadow-2xl w-full max-w-lg">
        <div class="flex items-center justify-between px-4 sm:px-6 py-3 sm:py-4 border-b border-slate-200 dark:border-slate-700">
            <h3 class="font-semibold text-slate-900 dark:text-white flex items-center gap-2">
                <i class="bi bi-diagram-3 text-pcrm-600"></i> Thêm đội nhóm
            </h3>
            <button aria-label="Đóng" onclick="closeModal('createTeamModal')" class="w-7 h-7 flex items-center justify-center rounded-lg text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-700">
                <i class="bi bi-x-lg text-sm"></i>
            </button>
        </div>
        <form action="{{ route('teams.store') }}" method="POST" class="px-4 sm:px-6 py-4 sm:py-5 space-y-4">
            @csrf
            <input type="hidden" name="_modal" value="createTeamModal">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="form-label">Mã đội nhóm <span class="text-red-500">*</span></label>
                    <input type="text" name="code" class="form-input" value="{{ old('code') }}" placeholder="VD: TEAM-KT" required>
                    @error('code') <p class="form-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="form-label">Chi nhánh <span class="text-red-500">*</span></label>
                    <select name="branch_id" class="form-input" required onchange="filterTeamParents('createTeamParent', this.value)">
                        <option value="">-- Chọn chi nhánh --</option>
                        @foreach($branches as $branch)
                            <option value="{{ $branch->id }}" {{ old('branch_id') == $branch->id ? 'selected' : '' }}>
                                {{ $branch->name }}
                            </option>
                        @endforeach
                    </select>
                    @error('branch_id') <p class="form-error">{{ $message }}</p> @enderror
                </div>
            </div>
            <div>
                <label class="form-label">Tên đội nhóm <span class="text-red-500">*</span></label>
                <input type="text" name="name" class="form-input" value="{{ old('name') }}" placeholder="VD: Kế toán" required>
                @error('name') <p class="form-error">{{ $message }}</p> @enderror
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div class="sm:col-span-2">
                    <label class="form-label" for="createTeamParent">Thuộc phòng ban cha</label>
                    <select id="createTeamParent" name="parent_id" class="form-input">
                        <option value="">-- Không (cấp cao nhất) --</option>
                        @foreach(($parentOptions ?? collect()) as $po)
                            <option value="{{ $po->id }}" data-branch="{{ $po->branch_id }}" {{ old('parent_id') == $po->id ? 'selected' : '' }}>{{ $po->name }}</option>
                        @endforeach
                    </select>
                    @error('parent_id') <p class="form-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="form-label" for="createTeamSort">Thứ tự</label>
                    <input type="number" id="createTeamSort" name="sort_order" min="0" max="9999" class="form-input" value="{{ old('sort_order') }}" placeholder="0">
                    @error('sort_order') <p class="form-error">{{ $message }}</p> @enderror
                </div>
            </div>
            <div>
                <label class="form-label">Mô tả</label>
                <textarea name="description" rows="2" class="form-input" placeholder="Mô tả đội nhóm...">{{ old('description') }}</textarea>
                @error('description') <p class="form-error">{{ $message }}</p> @enderror
            </div>
            <div class="flex flex-wrap items-center gap-6">
                <label class="flex items-center gap-2 cursor-pointer">
                    <input type="checkbox" name="is_office" value="1" {{ old('is_office') ? 'checked' : '' }}
                           class="rounded border-slate-300 dark:border-slate-600 text-pcrm-600">
                    <span class="text-sm text-slate-700 dark:text-slate-300">Khối văn phòng</span>
                </label>
                <label class="flex items-center gap-2 cursor-pointer">
                    <input type="checkbox" name="is_active" value="1" {{ old('is_active', true) ? 'checked' : '' }}
                           class="rounded border-slate-300 dark:border-slate-600 text-pcrm-600">
                    <span class="text-sm text-slate-700 dark:text-slate-300">Đang hoạt động</span>
                </label>
            </div>
            <p class="text-[11px] text-slate-400">"Khối văn phòng" dùng để mặc định tick sẵn khi tạo ngày nghỉ lễ (khối văn phòng được nghỉ lễ).</p>
            <div class="flex items-center justify-end gap-3 pt-2 border-t border-slate-200 dark:border-slate-700">
                <button type="button" onclick="closeModal('createTeamModal')" class="btn-secondary">Hủy</button>
                <button type="submit" class="btn-primary"><i class="bi bi-floppy"></i> Lưu</button>
            </div>
        </form>
    </div>
</div>
