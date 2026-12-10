<x-modal id="assignReviewModal" title="Gán người hoặc đội chịu điểm" sub="Áp điểm {{ $review->sentiment === 'good' ? 'thưởng' : 'phạt' }} cho đánh giá {{ $review->reference_code }}" icon="bi-person-plus"
         :action="route('customer-reviews.assign', $review)" submit="Gán và áp điểm">
    @php $target = old('_modal') === 'assignReviewModal' ? old('assignment_target', 'employees') : 'employees'; @endphp
    <div class="space-y-4" id="review-assignment-picker">
        <p class="text-xs leading-relaxed text-slate-500 dark:text-slate-400">Chọn một hoặc nhiều cá nhân hoặc đội nhóm{{ $review->branch ? ' thuộc chi nhánh ' . $review->branch->name : '' }}. Mỗi đánh giá chỉ được gán một lần.</p>
        <fieldset>
            <legend class="mb-2 text-sm font-semibold text-slate-700 dark:text-slate-200">Gán cho</legend>
            <div class="grid grid-cols-2 gap-2">
                <label class="flex cursor-pointer items-center gap-2 rounded-lg border border-slate-200 px-3 py-2.5 text-sm dark:border-slate-600"><input type="radio" name="assignment_target" value="employees" @checked($target === 'employees')> <i class="bi bi-person" aria-hidden="true"></i> Cá nhân</label>
                <label class="flex cursor-pointer items-center gap-2 rounded-lg border border-slate-200 px-3 py-2.5 text-sm dark:border-slate-600"><input type="radio" name="assignment_target" value="teams" @checked($target === 'teams')> <i class="bi bi-people" aria-hidden="true"></i> Đội nhóm</label>
            </div>
        </fieldset>
        @foreach (['employees' => ['Nhân viên', $assignable], 'teams' => ['Đội nhóm', $assignableTeams]] as $type => [$label, $items])
            <div data-assignment-panel="{{ $type }}" @if($target !== $type) hidden @endif>
                <label for="assignment-select-{{ $type }}" class="mb-2 block text-sm font-semibold text-slate-700 dark:text-slate-200">{{ $label }} <span class="text-rose-600">*</span></label>
                <select id="assignment-select-{{ $type }}" name="{{ $type === 'teams' ? 'team_ids' : 'employee_ids' }}[]" multiple class="form-input w-full" data-assignment-select data-placeholder="Tìm và chọn {{ mb_strtolower($label) }}...">
                    @foreach($items as $item)
                        <option value="{{ $item->id }}" @selected(old('_modal') === 'assignReviewModal' && in_array($item->id, old($type === 'teams' ? 'team_ids' : 'employee_ids', [])))>{{ $item->name }} ({{ $item->code }})@if($type === 'teams') · {{ $onShiftByTeam->get($item->id, collect())->count() }} người trong ca @endif</option>
                    @endforeach
                </select>
                <p class="mt-2 text-xs text-slate-500" data-assignment-count aria-live="polite"></p>
                @if($type === 'teams')
                    <p class="mt-2 text-xs leading-relaxed text-slate-500">Chỉ tính thành viên đủ điều kiện đã chấm công trong ca tại thời điểm đánh giá. Điểm được phân bổ theo cài đặt đội nhóm.</p>
                @else
                    <p class="mt-2 text-xs leading-relaxed text-slate-500">Chỉ chọn nhân viên đang làm việc, không thuộc diện miễn chấm điểm. Điểm được phân bổ theo cài đặt đội nhóm.</p>
                @endif
                @if(old('_modal') === 'assignReviewModal')
                    @error($type === 'teams' ? 'team_ids' : 'employee_ids') <p class="form-error">{{ $message }}</p> @enderror
                    @error($type === 'teams' ? 'team_ids.*' : 'employee_ids.*') <p class="form-error">{{ $message }}</p> @enderror
                @endif
            </div>
        @endforeach
    </div>
</x-modal>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const picker = document.getElementById('review-assignment-picker');
    if (!picker) return;
    const panels = picker.querySelectorAll('[data-assignment-panel]');

    panels.forEach(function (panel) {
        const select = panel.querySelector('[data-assignment-select]');
        if (typeof TomSelect !== 'undefined') {
            new TomSelect(select, {
                plugins: ['remove_button'],
                placeholder: select.dataset.placeholder,
                maxItems: null,
                maxOptions: null,
                render: { no_results: function () { return '<div class="no-results">Không tìm thấy kết quả phù hợp</div>'; } },
            });
        }
    });

    function update() {
        const target = picker.querySelector('input[name="assignment_target"]:checked').value;
        panels.forEach(function (panel) {
            const active = panel.dataset.assignmentPanel === target;
            const select = panel.querySelector('[data-assignment-select]');
            panel.hidden = !active;
            if (select.tomselect) {
                active ? select.tomselect.enable() : select.tomselect.disable();
            } else {
                select.disabled = !active;
            }
            panel.querySelector('[data-assignment-count]').textContent = 'Đã chọn ' + select.selectedOptions.length;
        });
    }
    picker.addEventListener('change', update);
    update();
});
</script>
