<x-modal id="createRequirementModal" title="Thêm quy tắc định biên nhân sự" sub="Khai báo số nhân viên tối thiểu và mục tiêu theo khung giờ" icon="bi-people-fill" size="lg" :action="route('shift-coverage-requirements.store')" submit="Lưu quy tắc">
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div>
            <label for="createBranchId" class="form-label">Chi nhánh <span class="text-red-500">*</span></label>
            <select name="branch_id" id="createBranchId" required onchange="filterTeamsByBranch('createBranchId', 'createTeamId')" class="form-input">
                @foreach($branches as $b)
                    <option value="{{ $b->id }}" {{ $selectedBranchId == $b->id ? 'selected' : '' }}>{{ $b->name }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label for="createTeamId" class="form-label">Bộ phận áp dụng <span class="text-red-500">*</span></label>
            <select name="team_id" id="createTeamId" required class="form-input">
                @foreach($teams as $t)
                    <option value="{{ $t->id }}">{{ $t->name }}</option>
                @endforeach
            </select>
        </div>
    </div>

    <div>
        <label for="createName" class="form-label">Tên khung vận hành <span class="text-red-500">*</span></label>
        <input type="text" name="name" id="createName" required placeholder="VD: Ca sáng vận hành (11h-15h), Ca tối cao điểm" class="form-input">
    </div>

    <div>
        <div class="flex items-center justify-between mb-1.5">
            <span id="createDaysLabel" class="form-label mb-0">Ngày áp dụng trong tuần <span class="text-red-500">*</span></span>
            <div class="flex gap-2 items-center">
                <button type="button" onclick="selectDaysPreset('create', [1,2,3,4,5,6,7])" class="text-xs text-pcrm-600 dark:text-pcrm-400 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-pcrm-600 rounded">Tất cả</button>
                <span class="text-slate-300 dark:text-slate-600" aria-hidden="true">|</span>
                <button type="button" onclick="selectDaysPreset('create', [1,2,3,4,5])" class="text-xs text-pcrm-600 dark:text-pcrm-400 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-pcrm-600 rounded">T2–T6</button>
                <span class="text-slate-300 dark:text-slate-600" aria-hidden="true">|</span>
                <button type="button" onclick="selectDaysPreset('create', [6,7])" class="text-xs text-pcrm-600 dark:text-pcrm-400 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-pcrm-600 rounded">Cuối tuần</button>
            </div>
        </div>
        <div class="grid grid-cols-7 gap-2" role="group" aria-labelledby="createDaysLabel">
            @foreach([1 => 'T2', 2 => 'T3', 3 => 'T4', 4 => 'T5', 5 => 'T6', 6 => 'T7', 7 => 'CN'] as $dayNum => $dayName)
                <label class="flex flex-col items-center p-2 rounded-lg border border-slate-200 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-700/50 cursor-pointer">
                    <input type="checkbox" name="days_of_week[]" value="{{ $dayNum }}" class="create-day-checkbox rounded border-slate-300 dark:border-slate-600 text-pcrm-600 focus:ring-pcrm-500" checked>
                    <span class="text-xs font-medium text-slate-700 dark:text-slate-300 mt-1">{{ $dayName }}</span>
                </label>
            @endforeach
        </div>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div>
            <label for="createStartTime" class="form-label">Giờ bắt đầu <span class="text-red-500">*</span></label>
            <input type="time" name="start_time" id="createStartTime" required value="11:00" class="form-input">
        </div>
        <div>
            <label for="createEndTime" class="form-label">Giờ kết thúc <span class="text-red-500">*</span></label>
            <input type="time" name="end_time" id="createEndTime" required value="15:00" class="form-input">
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Kết thúc &lt;= bắt đầu hoặc 00:00 tính là qua nửa đêm.</p>
        </div>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div>
            <label for="createMinStaff" class="form-label">Số NV tối thiểu <span class="text-red-500">*</span></label>
            <input type="number" name="minimum_staff" id="createMinStaff" required min="0" value="2" class="form-input">
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Mức thấp nhất phải có mặt đồng thời.</p>
        </div>
        <div>
            <label for="createTargetStaff" class="form-label">Mục tiêu nhân sự (tuỳ chọn)</label>
            <input type="number" name="target_staff" id="createTargetStaff" min="0" placeholder="Để trống nếu bằng tối thiểu" class="form-input">
        </div>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div>
            <label for="createEffectiveFrom" class="form-label">Hiệu lực từ ngày <span class="text-red-500">*</span></label>
            <input type="date" name="effective_from" id="createEffectiveFrom" required value="{{ now()->startOfWeek()->toDateString() }}" class="form-input">
        </div>
        <div>
            <label for="createEffectiveUntil" class="form-label">Hiệu lực đến ngày (tuỳ chọn)</label>
            <input type="date" name="effective_until" id="createEffectiveUntil" class="form-input">
        </div>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 items-end">
        <div>
            <label for="createShiftId" class="form-label">Mẫu ca gợi ý (tuỳ chọn)</label>
            <select name="shift_id" id="createShiftId" class="form-input">
                <option value="">-- Không chọn --</option>
                @foreach($shifts as $sh)
                    <option value="{{ $sh->id }}">{{ $sh->name }} ({{ substr($sh->start_time, 0, 5) }}–{{ substr($sh->end_time, 0, 5) }})</option>
                @endforeach
            </select>
        </div>
        <div class="pb-2">
            <label class="inline-flex items-center gap-2 cursor-pointer">
                <input type="checkbox" name="is_active" value="1" checked class="rounded border-slate-300 dark:border-slate-600 text-pcrm-600 focus:ring-pcrm-500">
                <span class="text-sm font-medium text-slate-700 dark:text-slate-300">Đang kích hoạt áp dụng</span>
            </label>
        </div>
    </div>
</x-modal>
