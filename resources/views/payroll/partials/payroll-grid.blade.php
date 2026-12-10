@php
    $gridColumns = [
        ['key' => 'position_title', 'label' => 'Chức danh', 'group' => 'Thông tin', 'kind' => 'text'],
        ['key' => 'contract_type', 'label' => 'Loại hợp đồng', 'group' => 'Thông tin', 'kind' => 'text'],
        ['key' => 'base_salary', 'label' => 'Lương cơ bản', 'group' => 'Thông tin', 'kind' => 'money'],
        ['key' => 'standard_days', 'label' => 'Công chuẩn', 'group' => 'Ngày công', 'kind' => 'number'],
        ['key' => 'worked_days', 'label' => 'Ngày đi làm', 'group' => 'Ngày công', 'kind' => 'number'],
        ['key' => 'paid_leave_days', 'label' => 'Nghỉ phép có lương', 'group' => 'Ngày công', 'kind' => 'number'],
        ['key' => 'holiday_days', 'label' => 'Nghỉ lễ, tết', 'group' => 'Ngày công', 'kind' => 'number'],
        ['key' => 'unpaid_leave_days', 'label' => 'Nghỉ không lương', 'group' => 'Ngày công', 'kind' => 'number'],
        ['key' => 'insurance_leave_days', 'label' => 'Nghỉ hưởng BHXH', 'group' => 'Ngày công', 'kind' => 'number'],
        ['key' => 'paid_days', 'label' => 'Công hưởng lương', 'group' => 'Ngày công', 'kind' => 'number'],
        ['key' => 'worked_hours', 'label' => 'Giờ làm thực tế', 'group' => 'Giờ làm việc', 'kind' => 'number'],
        ['key' => 'ot_hours_normal', 'label' => 'TC ngày thường', 'group' => 'Giờ làm việc', 'kind' => 'number'],
        ['key' => 'ot_hours_rest', 'label' => 'TC ngày nghỉ', 'group' => 'Giờ làm việc', 'kind' => 'number'],
        ['key' => 'ot_hours_holiday', 'label' => 'TC ngày lễ', 'group' => 'Giờ làm việc', 'kind' => 'number'],
        ['key' => 'base_pay', 'label' => 'Lương theo công', 'group' => 'Thu nhập', 'kind' => 'money'],
        ['key' => 'ot_pay', 'label' => 'Lương tăng ca', 'group' => 'Thu nhập', 'kind' => 'money'],
        ['key' => 'night_pay', 'label' => 'Phụ cấp ca đêm', 'group' => 'Thu nhập', 'kind' => 'money'],
    ];
    foreach ($columns as $code => $col) {
        $gridColumns[] = ['key' => 'item:'.$code, 'label' => $col['name'], 'group' => 'Các khoản lương', 'kind' => 'item', 'item_code' => $code, 'item_group' => $col['group']];
    }
    foreach (['gross' => 'Tổng thu nhập', 'insurance_employee' => 'BH người lao động', 'pit' => 'Thuế TNCN', 'net' => 'Thực lĩnh', 'total_cost' => 'Chi phí công ty'] as $key => $label) {
        $gridColumns[] = ['key' => $key, 'label' => $label, 'group' => 'Tổng hợp', 'kind' => 'money'];
    }
    $gridGroups = collect($gridColumns)->groupBy('group');
@endphp
<section class="card payroll-grid-shell" id="payroll-grid-shell" aria-label="Chi tiết bảng lương">
    <div class="payroll-grid-top">
        <div><h2 class="font-bold">Chi tiết bảng lương</h2><p class="mt-1 text-xs text-slate-500">Lọc nhân viên, chọn cột và cuộn ngang để xem đầy đủ bảng lương.</p></div>
        <button type="button" class="btn-secondary hidden" id="payroll-fullscreen-close"><i class="bi bi-x-lg" aria-hidden="true"></i> Đóng toàn màn hình</button>
    </div>
    <div class="payroll-grid-toolbar">
        <label class="sr-only" for="payroll-grid-search">Tìm nhân viên</label><input class="form-input" id="payroll-grid-search" type="search" placeholder="Tìm tên, mã nhân viên...">
        <label class="sr-only" for="payroll-grid-block">Khối nhân sự hiện tại</label><select class="form-input" id="payroll-grid-block"><option value="">Tất cả khối</option><option value="office">Khối văn phòng</option><option value="other">Khối vận hành</option></select>
        <label class="sr-only" for="payroll-grid-team">Bộ phận</label><select class="form-input" id="payroll-grid-team"><option value="">Tất cả bộ phận</option>@foreach($lines->pluck('team_name')->filter()->unique()->sort() as $team)<option value="{{ $team }}">{{ $team }}</option>@endforeach</select>
        <label class="sr-only" for="payroll-grid-basis">Hình thức tính lương</label><select class="form-input" id="payroll-grid-basis"><option value="">Tất cả hình thức</option>@foreach($lines->pluck('pay_basis')->filter()->unique() as $basis)<option value="{{ $basis }}">{{ $basis === 'monthly' ? 'Theo tháng' : ($basis === 'hourly' ? 'Theo giờ' : $basis) }}</option>@endforeach</select>
        <label class="sr-only" for="payroll-grid-contract">Loại hợp đồng</label><select class="form-input" id="payroll-grid-contract"><option value="">Tất cả hợp đồng</option>@foreach($lines->pluck('contract_type')->filter()->unique()->sort() as $contract)<option value="{{ $contract }}">{{ \App\Models\EmployeeContract::TYPES[$contract] ?? $contract }}</option>@endforeach</select>
        <span class="whitespace-nowrap text-xs text-slate-500" id="payroll-grid-count" aria-live="polite">{{ $lines->count() }}/{{ $lines->count() }}</span>
        <div class="payroll-grid-actions"><details class="relative" id="payroll-columns-picker"><summary class="btn-secondary list-none"><i class="bi bi-layout-three-columns" aria-hidden="true"></i> Cột hiển thị</summary><div class="absolute right-0 z-30 mt-2 w-64 rounded-xl border border-slate-200 bg-white p-3 shadow-lg dark:border-slate-600 dark:bg-slate-800"><p class="mb-2 text-xs font-bold">Chọn cột hiển thị</p><div id="payroll-columns-options" class="max-h-72 space-y-1 overflow-y-auto"></div><button type="button" id="payroll-columns-reset" class="btn-secondary mt-2 w-full">Hiện tất cả</button></div></details><button class="btn-secondary" type="button" id="payroll-fullscreen-open"><i class="bi bi-arrows-fullscreen" aria-hidden="true"></i> Toàn màn hình</button></div>
    </div>
    <div class="payroll-grid-scroll"><table class="payroll-grid-table" data-payroll-table>
        <thead><tr><th class="payroll-grid-sticky" rowspan="2">Nhân viên</th>@foreach($gridGroups as $group => $cols)<th colspan="{{ $cols->count() }}" data-grid-group="{{ $group }}">{{ $group }}</th>@endforeach<th rowspan="2">Thao tác</th></tr><tr>@foreach($gridColumns as $col)<th data-grid-column="{{ $col['key'] }}" data-grid-label="{{ $col['label'] }}" data-grid-group-name="{{ $col['group'] }}">{{ $col['label'] }}</th>@endforeach</tr></thead>
        <tbody>@foreach($lines as $line)
            @php $byCode = $line->items->keyBy('code'); @endphp
            <tr data-grid-row data-search="{{ mb_strtolower($line->employee_name.' '.$line->employee_code) }}" data-team="{{ $line->team_name }}" data-basis="{{ $line->pay_basis }}" data-contract="{{ $line->contract_type }}" data-block="{{ $line->employee ? ($line->employee->is_office ? 'office' : 'other') : '' }}">
                <td class="payroll-grid-sticky"><button type="button" class="font-semibold text-pcrm-700 underline dark:text-pcrm-300" onclick="openPayrollLine({{ $line->id }})">{{ $line->employee_name }}</button><p class="mt-1 text-xs text-slate-500">{{ $line->employee_code }} @if($line->warnings)<span class="text-red-600" title="{{ \App\Models\PayrollLine::warningLabel($line->warnings[0]) }}"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i> {{ count($line->warnings) }}</span>@endif</p></td>
                @foreach($gridColumns as $col)
                    @php
                        $item = isset($col['item_code']) ? $byCode->get($col['item_code']) : null;
                        $value = isset($col['item_code']) ? $item?->amount : $line->{$col['key']};
                        if ($col['key'] === 'contract_type' && $value) $value = \App\Models\EmployeeContract::TYPES[$value] ?? $value;
                        $manual = $item?->is_manual || $line->overrides->contains('field', $col['key']);
                    @endphp
                    <td data-grid-column="{{ $col['key'] }}" @if($col['kind'] !== 'text') data-grid-value="{{ $value ?? 0 }}" @endif class="{{ $manual ? 'payroll-grid-manual' : '' }} {{ in_array($col['key'], ['base_salary', 'gross', 'insurance_employee', 'pit', 'net', 'total_cost']) ? 'payroll-grid-highlight' : '' }} {{ in_array($col['item_group'] ?? '', ['kpi', 'bonus', 'deduction']) ? 'text-blue-700 dark:text-blue-300' : '' }}">{{ $value === null ? '—' : ($col['kind'] === 'text' ? ($value ?: '—') : ($col['kind'] === 'number' ? rtrim(rtrim(number_format((float) $value, 2, ',', '.'), '0'), ',') : $money($value))) }}</td>
                @endforeach
                <td><button type="button" class="btn-secondary btn-sm whitespace-nowrap" onclick="openPayrollLine({{ $line->id }})"><i class="bi bi-eye" aria-hidden="true"></i> Chi tiết</button></td>
            </tr>
        @endforeach</tbody>
        <tfoot><tr><th class="payroll-grid-sticky text-left" id="payroll-grid-total-label">Tổng cộng {{ $lines->count() }} người</th>@foreach($gridColumns as $col)<td data-grid-column="{{ $col['key'] }}" @if($col['kind'] !== 'text') data-grid-total="{{ $col['key'] }}" @endif></td>@endforeach<td></td></tr></tfoot>
    </table></div>
    <div class="px-4 pb-4 pt-3">@include('payroll.partials.legend')<p class="text-xs text-slate-500">Khối nhân sự dựa trên thông tin hiện tại. Nhấn tên để xem chi tiết và điều chỉnh theo quyền.</p><p class="mt-1 hidden text-sm text-slate-500" id="payroll-grid-empty">Không có nhân viên phù hợp với bộ lọc.</p></div>
</section>
@push('styles')
<style>
    .pcrm-page-content .payroll-grid-shell { overflow: visible; }
    .payroll-grid-top { display:flex; align-items:center; justify-content:space-between; gap:12px; padding:16px 18px; }
    .payroll-grid-toolbar { display:flex; flex-wrap:wrap; align-items:center; gap:8px; margin:0 16px 12px; padding:10px; border:1px solid #dce4f2; border-radius:10px; background:#eef2fa; }
    .payroll-grid-toolbar > .form-input { width:auto; min-width:130px; max-width:190px; flex:1 1 145px; }
    .payroll-grid-toolbar > input.form-input { max-width:230px; flex-basis:200px; }
    .payroll-grid-actions { display:flex; flex-wrap:wrap; gap:8px; margin-left:auto; }
    .payroll-grid-scroll { overflow:auto; max-height:65vh; margin:0 16px; border:1px solid #c7d2e9; border-radius:8px; }
    .payroll-grid-table { border-collapse:separate; border-spacing:0; min-width:100%; width:max-content; font-size:13px; font-variant-numeric:tabular-nums; }
    .payroll-grid-table th,.payroll-grid-table td { padding:9px 10px; border-right:1px solid #dce4f2; border-bottom:1px solid #dce4f2; white-space:nowrap; text-align:right; }
    .payroll-grid-table td[data-grid-column="contract_type"] { min-width:130px; max-width:165px; white-space:normal; line-height:1.35; text-align:left; }
    .payroll-grid-table thead th { position:sticky; top:0; z-index:3; background:#e8edf8; color:#253f85; font-weight:700; text-align:center; }
    .payroll-grid-table thead tr:nth-child(2) th { top:35px; max-width:135px; min-width:95px; white-space:normal; line-height:1.25; }
    .payroll-grid-table .payroll-grid-sticky { position:sticky; left:0; z-index:2; min-width:190px; max-width:230px; text-align:left; background:#fff; box-shadow:2px 0 4px rgb(15 23 42 / .05); }
    .payroll-grid-table thead .payroll-grid-sticky { z-index:5; background:#e8edf8; }
    .payroll-grid-table tfoot td,.payroll-grid-table tfoot th { font-weight:700; background:#e8edf8; }
    .payroll-grid-table tfoot .payroll-grid-sticky { background:#e8edf8; }
    .payroll-grid-table td.payroll-grid-highlight { background:#e4f5f0; font-weight:600; }
    .payroll-grid-table td.payroll-grid-manual { background:#ffedcf; }
    .payroll-grid-table [hidden] { display:none !important; }
    .payroll-grid-shell.is-fullscreen { position:fixed; inset:12px; z-index:45; display:flex; flex-direction:column; overflow:visible; background:#fff !important; backdrop-filter:none !important; box-shadow:0 0 0 100vmax rgb(15 23 42 / .65) !important; }
    body[data-cards] main .payroll-grid-shell.is-fullscreen { background:#fff !important; -webkit-backdrop-filter:none !important; backdrop-filter:none !important; }
    .payroll-grid-shell.is-fullscreen .payroll-grid-scroll { flex:1; max-height:none; }
    .dark .payroll-grid-toolbar { background:#1e293b; border-color:#475569; }
    .dark body[data-cards] main .payroll-grid-shell.is-fullscreen { background:#1e293b !important; }
    .dark .payroll-grid-table th,.dark .payroll-grid-table td { border-color:#475569; }
    .dark .payroll-grid-table thead th,.dark .payroll-grid-table tfoot td,.dark .payroll-grid-table tfoot th { background:#263450; color:#dbeafe; }
    .dark .payroll-grid-table .payroll-grid-sticky { background:#1e293b; }
    .dark .payroll-grid-table thead .payroll-grid-sticky,.dark .payroll-grid-table tfoot .payroll-grid-sticky { background:#263450; }
    .dark .payroll-grid-table td.payroll-grid-highlight { background:#145044; }
    .dark .payroll-grid-table td.payroll-grid-manual { background:#783b0c; }
</style>
@endpush
@push('scripts')
<script>
(() => {
    const shell = document.getElementById('payroll-grid-shell');
    const table = shell.querySelector('[data-payroll-table]');
    const rows = Array.from(table.querySelectorAll('[data-grid-row]'));
    const headers = Array.from(table.querySelectorAll('thead [data-grid-column]'));
    const picker = document.getElementById('payroll-columns-picker');
    const options = document.getElementById('payroll-columns-options');
    const storageKey = 'pcrm.payroll.grid.hiddenColumns.v2';
    let hidden = [];
    try { const saved = JSON.parse(localStorage.getItem(storageKey) || '[]'); if (Array.isArray(saved)) hidden = saved; } catch (_) {}
    const allCells = Array.from(table.querySelectorAll('[data-grid-column]'));
    function updateColumns() {
        allCells.forEach(cell => { cell.hidden = hidden.includes(cell.dataset.gridColumn); });
        table.querySelectorAll('[data-grid-group]').forEach(group => {
            const visible = headers.filter(header => header.dataset.gridGroupName === group.dataset.gridGroup && !hidden.includes(header.dataset.gridColumn)).length;
            group.hidden = visible === 0; group.colSpan = Math.max(1, visible);
        });
    }
    headers.forEach(header => {
        const label = document.createElement('label'); label.className = 'flex cursor-pointer items-center gap-2 rounded-lg px-2 py-2 text-sm hover:bg-slate-50 dark:hover:bg-slate-700';
        const input = document.createElement('input'); input.type = 'checkbox'; input.checked = !hidden.includes(header.dataset.gridColumn);
        const text = document.createElement('span'); text.textContent = header.dataset.gridLabel; label.append(input, text); options.append(label);
        input.addEventListener('change', () => { hidden = Array.from(options.querySelectorAll('input')).map((control, i) => control.checked ? null : headers[i].dataset.gridColumn).filter(Boolean); try { localStorage.setItem(storageKey, JSON.stringify(hidden)); } catch (_) {} updateColumns(); });
    });
    document.getElementById('payroll-columns-reset').addEventListener('click', () => { hidden = []; options.querySelectorAll('input').forEach(input => input.checked = true); try { localStorage.removeItem(storageKey); } catch (_) {} updateColumns(); });
    document.addEventListener('click', event => { if (!picker.contains(event.target)) picker.open = false; });
    const search = document.getElementById('payroll-grid-search');
    const filters = ['block', 'team', 'basis', 'contract'].map(name => [name, document.getElementById('payroll-grid-' + name)]);
    const fold = value => (value || '').toLocaleLowerCase('vi').normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/đ/g, 'd');
    function updateRows() {
        const query = fold(search.value.trim());
        rows.forEach(row => { row.hidden = !fold(row.dataset.search).includes(query) || filters.some(([name, select]) => select.value && row.dataset[name] !== select.value); });
        const visible = rows.filter(row => !row.hidden);
        document.getElementById('payroll-grid-count').textContent = visible.length + '/' + rows.length;
        document.getElementById('payroll-grid-total-label').textContent = 'Tổng cộng ' + visible.length + ' người';
        document.getElementById('payroll-grid-empty').classList.toggle('hidden', visible.length !== 0);
        table.querySelectorAll('[data-grid-total]').forEach(cell => {
            const total = visible.reduce((sum, row) => { const value = Array.from(row.querySelectorAll('[data-grid-value]')).find(c => c.dataset.gridColumn === cell.dataset.gridTotal); return sum + (Number(value?.dataset.gridValue) || 0); }, 0);
            cell.textContent = new Intl.NumberFormat('vi-VN', {maximumFractionDigits: 2}).format(total);
        });
    }
    search.addEventListener('input', updateRows); filters.forEach(([, select]) => select.addEventListener('change', updateRows));
    const open = document.getElementById('payroll-fullscreen-open'), close = document.getElementById('payroll-fullscreen-close');
    function fullscreen(active) { shell.classList.toggle('is-fullscreen', active); close.classList.toggle('hidden', !active); open.classList.toggle('hidden', active); document.body.classList.toggle('overflow-hidden', active); if (!active) open.focus(); }
    open.addEventListener('click', () => fullscreen(true)); close.addEventListener('click', () => fullscreen(false));
    document.addEventListener('keydown', event => { if (event.key === 'Escape' && shell.classList.contains('is-fullscreen') && !document.querySelector('[role="dialog"]:not(.hidden) .pcrm-modal-panel')) fullscreen(false); });
    updateColumns(); updateRows();
})();
</script>
@endpush
