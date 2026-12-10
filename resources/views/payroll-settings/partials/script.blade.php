@php
    $paramDefs = [];
    foreach ($schema->all() as $k => $d) {
        $paramDefs[$k] = ['label' => $d['label'], 'kind' => $d['kind'], 'unit' => $d['unit'] ?? '', 'item' => $d['item'] ?? null, 'keys' => $d['keys'] ?? null];
    }
    $paramOld = ['key' => old('key') ?: old('_parameter_key'), 'value' => old('value'), 'value_map' => old('value_map', []), 'value_text' => old('value_text')];
@endphp
@push('scripts')
<script>
(function () {
    const defs = @json($paramDefs);
    const oldInput = @json($paramOld);
    const oldModal = @json(old('_modal'));
    const textHelp = {
        json_brackets: 'Mỗi dòng một bậc theo dạng "mức trần | thuế suất %", ví dụ "10000000 | 5". Bậc cuối để trống mức trần ("| 35"). Mức trần tăng dần.',
        json_list: 'Các mã cách nhau bằng dấu phẩy (chữ thường, số, gạch dưới). Có thể để trống.'
    };
    const mapHelp = { money: 'Nhập số tiền nguyên (đồng) cho từng mục.', percent: 'Nhập tỷ lệ phần trăm cho từng mục.', time: 'Nhập giờ dạng HH:MM.' };

    function setGroup(modal, name, enabled) {
        const group = modal.querySelector('[data-kind-group="' + name + '"]');
        if (!group) return null;
        group.hidden = !enabled;
        group.querySelectorAll('input,select,textarea').forEach(function (el) { el.disabled = !enabled; });
        return group;
    }

    function applyKind(modalId, key, values) {
        const modal = document.getElementById(modalId);
        const def = defs[key];
        ['scalar', 'bool', 'map', 'text'].forEach(function (g) { setGroup(modal, g, false); });
        if (!def) return;
        values = values || {};
        const kind = def.kind;
        if (kind === 'money' || kind === 'int' || kind === 'percent') {
            const g = setGroup(modal, 'scalar', true);
            g.querySelector('[data-unit]').textContent = def.unit ? '(' + def.unit + ')' : '';
            g.querySelector('input').value = values.value != null ? values.value : '';
        } else if (kind === 'bool') {
            const g = setGroup(modal, 'bool', true);
            g.querySelector('select').value = values.value === '0' ? '0' : '1';
        } else if (kind === 'json_rates') {
            const g = setGroup(modal, 'map', true);
            g.querySelector('[data-map-help]').textContent = mapHelp[def.item] || '';
            const box = g.querySelector('[data-map-container]');
            box.innerHTML = '';
            Object.keys(def.keys).forEach(function (k) {
                const wrap = document.createElement('div');
                const label = document.createElement('label');
                const input = document.createElement('input');
                const id = modalId + '-map-' + k;
                label.className = 'form-label'; label.htmlFor = id; label.textContent = def.keys[k];
                input.className = 'form-input'; input.id = id; input.name = 'value_map[' + k + ']'; input.autocomplete = 'off';
                input.inputMode = def.item === 'time' ? 'text' : 'decimal';
                input.value = values.value_map && values.value_map[k] != null ? values.value_map[k] : '';
                wrap.appendChild(label); wrap.appendChild(input); box.appendChild(wrap);
            });
        } else {
            const g = setGroup(modal, 'text', true);
            g.querySelector('[data-text-help]').textContent = textHelp[kind] || '';
            g.querySelector('textarea').value = values.value_text != null ? values.value_text : '';
        }
    }

    window.openCreatePayrollParameter = function (key, branchId) {
        const id = 'create-payroll-parameter';
        const select = document.querySelector('#' + id + '-key');
        select.value = key || '';
        const branch = document.getElementById(id + '-branch');
        if (branch && branchId != null) branch.value = String(branchId);
        applyKind(id, select.value, {});
        openModal(id);
    };

    window.openEditPayrollParameter = function (button) {
        const p = JSON.parse(button.dataset.parameter);
        const id = 'edit-payroll-parameter';
        document.getElementById(id + '-form').action = button.dataset.action;
        document.getElementById(id + '-id').value = p.id;
        document.getElementById(id + '-key-hidden').value = p.key;
        document.getElementById(id + '-label').textContent = p.label;
        document.getElementById(id + '-scope').textContent = p.scope;
        document.getElementById(id + '-from').value = p.effective_from;
        document.getElementById(id + '-basis').value = p.legal_basis || '';
        document.getElementById(id + '-note').value = p.note || '';
        applyKind(id, p.key, p.form);
        openModal(id);
    };

    window.openVerifyPayrollParameter = function (button) {
        const p = JSON.parse(button.dataset.parameter);
        const id = 'verify-payroll-parameter';
        const form = document.getElementById(id + '-form');
        form.action = button.dataset.action;
        form.reset();
        document.getElementById(id + '-label').textContent = p.label;
        document.getElementById(id + '-summary').textContent = p.summary;
        document.getElementById(id + '-from').textContent = p.effective_from.split('-').reverse().join('/');
        document.getElementById(id + '-scope').textContent = p.scope;
        document.getElementById(id + '-basis').textContent = p.legal_basis;
        document.getElementById(id + '-creator').textContent = p.creator || 'Không rõ';
        openModal(id);
    };

    window.openDeletePayrollParameter = function (button) {
        const p = JSON.parse(button.dataset.parameter);
        const id = 'delete-payroll-parameter';
        document.getElementById(id + '-form').action = button.dataset.action;
        document.getElementById(id + '-label').textContent = p.label;
        document.getElementById(id + '-from').textContent = p.effective_from.split('-').reverse().join('/');
        openModal(id);
    };

    window.openEditPayrollComponent = function (button) {
        const c = JSON.parse(button.dataset.component);
        const id = 'edit-payroll-component';
        const form = document.getElementById(id + '-form');
        form.action = button.dataset.action;
        document.getElementById(id + '-id').value = c.id;
        document.getElementById(id + '-code-label').textContent = c.code;
        document.getElementById(id + '-scope-label').textContent = c.scope;
        ['name', 'group', 'calc_type', 'day_basis', 'default_amount', 'rate', 'attendance_threshold_pct', 'tax_exempt_cap', 'sort_order', 'contract_aliases'].forEach(function (f) {
            form.elements[f].value = c[f] == null ? '' : c[f];
        });
        ['prorate_partial_month', 'is_taxable', 'counts_for_insurance', 'show_on_payslip', 'is_active'].forEach(function (f) {
            document.getElementById(id + '-' + f).checked = !!c[f];
        });
        openModal(id);
    };

    window.openDeletePayrollComponent = function (button) {
        const id = 'delete-payroll-component';
        document.getElementById(id + '-form').action = button.dataset.action;
        document.getElementById(id + '-name').textContent = button.dataset.name;
        openModal(id);
    };

    window.openBranchPayrollSetting = function (button) {
        const s = JSON.parse(button.dataset.setting);
        const id = 'edit-branch-payroll-setting';
        const form = document.getElementById(id + '-form');
        form.action = button.dataset.action;
        document.getElementById(id + '-id').value = s.id;
        document.getElementById(id + '-name').textContent = button.dataset.branch;
        ['wage_region', 'standard_days_mode', 'standard_days_fixed', 'standard_hours_per_day', 'staffing_due_day', 'pay_day', 'payslip_question_days', 'attendance_mismatch_threshold_days'].forEach(function (f) {
            form.elements[f].value = s[f] == null ? '' : s[f];
        });
        ['require_timesheet_confirmation', 'require_separate_approver', 'night_premium_enabled', 'payslip_email_include_amounts'].forEach(function (f) {
            document.getElementById(id + '-' + f).checked = !!s[f];
        });
        openModal(id);
    };

    document.addEventListener('DOMContentLoaded', function () {
        const create = document.getElementById('create-payroll-parameter-key');
        if (create) create.addEventListener('change', function () { applyKind('create-payroll-parameter', create.value, {}); });
        // Mở lại modal tham số khi có lỗi validate, giữ nguyên giá trị đã nhập.
        if (oldModal === 'create-payroll-parameter' || oldModal === 'edit-payroll-parameter') {
            const key = oldInput.key || (create ? create.value : '');
            applyKind(oldModal, key, oldInput);
            if (oldModal === 'edit-payroll-parameter' && defs[key]) {
                document.getElementById('edit-payroll-parameter-label').textContent = defs[key].label;
            }
        }
    });
})();
</script>
@endpush
