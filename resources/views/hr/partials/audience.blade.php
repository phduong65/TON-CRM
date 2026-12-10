<div class="space-y-3 rounded-xl border border-slate-200 p-4 dark:border-slate-700">
    <label for="{{ $modalId }}-target" class="form-label">Gửi tới</label>
    <select id="{{ $modalId }}-target" name="target" class="form-input form-select" data-hr-audience>
        @foreach(['all' => 'Tất cả nhân viên trong phạm vi quản lý', 'branch' => 'Theo chi nhánh', 'team' => 'Theo đội nhóm', 'position' => 'Theo chức danh', 'employees' => 'Chọn nhân viên'] as $value => $label)
            <option value="{{ $value }}" {{ ($values['target'] ?? 'all') === $value ? 'selected' : '' }}>{{ $label }}</option>
        @endforeach
    </select>
    @foreach(['branch' => $targetBranches, 'team' => $targetTeams, 'position' => $targetPositions, 'employees' => $targetEmployees] as $target => $options)
        <div data-hr-target-fields="{{ $target }}">
            <label for="{{ $modalId }}-{{ $target }}" class="form-label">Chọn đối tượng (có thể chọn nhiều)</label>
            <select id="{{ $modalId }}-{{ $target }}" name="target_ids[]" multiple size="4" class="form-input {{ !empty($searchableAudience) ? 'sr-only' : '' }}" @if(!empty($searchableAudience)) data-audience-select @endif>
                @foreach($options as $option)
                    <option value="{{ $option->id }}" {{ ($values['target'] ?? 'all') === $target && in_array($option->id, $values['target_ids'] ?? []) ? 'selected' : '' }}>{{ $option->code ? $option->code.' · ' : '' }}{{ $option->name }}</option>
                @endforeach
            </select>
            @if(!empty($searchableAudience))<div data-audience-picker class="relative"><div class="rounded-lg border border-slate-300 bg-white p-2 focus-within:ring-2 focus-within:ring-pcrm-500 dark:border-slate-600 dark:bg-slate-900"><div data-audience-selected class="flex flex-wrap gap-1"></div><input type="search" class="w-full border-0 bg-transparent p-1 text-sm outline-none" placeholder="Tìm và chọn..." aria-label="Tìm và chọn đối tượng" aria-expanded="false" data-audience-search></div><div data-audience-options class="absolute z-20 mt-1 hidden max-h-52 w-full overflow-auto rounded-xl border border-slate-200 bg-white p-1 shadow-lg dark:border-slate-600 dark:bg-slate-800"></div></div>@endif
        </div>
    @endforeach
    <p class="text-xs text-slate-500">Danh sách người nhận được chốt khi phát hành/gửi. Người chuyển đội hoặc vào làm sau đó không tự thay đổi danh sách cũ.</p>
</div>
