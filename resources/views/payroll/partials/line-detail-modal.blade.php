@php($modalId = 'payroll-line-detail')
@include('hr.partials.modal-start', ['modalId' => $modalId, 'modalTitle' => 'Chi tiết dòng lương'])
<div class="pcrm-modal-body space-y-4" data-modal-body id="payroll-line-body" aria-live="polite">
    <p class="text-sm text-slate-500">Đang tải...</p>
</div>
<footer class="pcrm-modal-footer" data-modal-footer><button type="button" class="btn-secondary" onclick="closeModal('{{ $modalId }}')">Đóng</button></footer>
@include('hr.partials.modal-end')
@push('scripts')
<script>
(function () {
    const urlTemplate = @json(route('payroll-lines.show', ['line' => '__L__']));
    const itemUrl = @json(route('payroll-lines.items.update', ['line' => '__L__', 'code' => '__C__']));
    const clearUrl = @json(route('payroll-lines.overrides.destroy', ['line' => '__L__', 'field' => '__F__']));
    const csrf = @json(csrf_token());
    const fmt = (n) => new Intl.NumberFormat('vi-VN').format(n);
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
    const groups = {allowance: 'Phụ cấp', kpi: 'KPI', bonus: 'Thưởng', deduction: 'Khấu trừ sau thuế'};
    const labels = {base_pay: 'Lương theo công', ot_pay: 'Tăng ca', night_pay: 'Phụ cấp ca đêm', allowance_total: 'Tổng phụ cấp', kpi: 'KPI', bonus: 'Thưởng', gross: 'Tổng thu nhập',
        exempt_income: 'Thu nhập miễn thuế', taxable_income: 'Thu nhập chịu thuế', insurance_employee: 'BH người lao động', family_deduction: 'Giảm trừ gia cảnh',
        assessable_income: 'Thu nhập tính thuế', pit: 'Thuế TNCN', deductions_after_tax: 'Khấu trừ sau thuế', net: 'Thực lĩnh', insurance_employer: 'BH doanh nghiệp',
        union_fund: 'Kinh phí công đoàn', total_cost: 'Chi phí công ty'};

    window.openPayrollLine = function (id) {
        const body = document.getElementById('payroll-line-body');
        body.innerHTML = '<p class="text-sm text-slate-500">Đang tải...</p>';
        openModal('payroll-line-detail');
        fetch(urlTemplate.replace('__L__', id), {headers: {'Accept': 'application/json'}, credentials: 'same-origin'})
            .then((r) => r.ok ? r.json() : Promise.reject(r.status))
            .then((d) => { body.innerHTML = render(d); })
            .catch(() => { body.innerHTML = '<p class="text-sm text-red-600">Không tải được chi tiết dòng lương.</p>'; });
    };

    function render(d) {
        const identity = [d.employee.code, d.employee.team, d.employee.position].filter(Boolean).map(esc).join(' · ');
        const metric = (label, value, icon, tone) => '<div class="min-w-0 rounded-xl ' + tone + ' p-4 text-white"><div class="flex items-center justify-between gap-2"><span class="text-xs font-semibold text-white/85">' + label + '</span><span class="grid h-8 w-8 shrink-0 place-items-center rounded-lg bg-white/15"><i class="bi ' + icon + '" aria-hidden="true"></i></span></div><p class="mt-2 break-words text-lg font-bold tabular-nums">' + fmt(value) + ' <span class="text-xs font-normal text-white/75">đ</span></p></div>';
        const stat = (label, value) => '<div class="rounded-lg bg-slate-50 px-3 py-2.5 dark:bg-slate-900/60"><p class="text-xs text-slate-500 dark:text-slate-400">' + label + '</p><p class="mt-1 text-sm font-semibold tabular-nums text-slate-800 dark:text-slate-100">' + esc(value ?? '—') + '</p></div>';
        const section = (title, icon, keys) => '<section class="rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-800"><h3 class="mb-3 flex items-center gap-2 text-sm font-bold"><span class="grid h-8 w-8 place-items-center rounded-lg bg-pcrm-50 text-pcrm-700 dark:bg-pcrm-950 dark:text-pcrm-200"><i class="bi ' + icon + '" aria-hidden="true"></i></span>' + title + '</h3><dl class="divide-y divide-slate-100 text-sm dark:divide-slate-700">' + keys.map(k => '<div class="flex items-start justify-between gap-4 py-2"><dt class="text-slate-600 dark:text-slate-300">' + labels[k] + '</dt><dd class="shrink-0 text-right font-semibold tabular-nums' + (k === 'net' && Number(d.money[k]) < 0 ? ' text-red-600' : '') + '">' + fmt(d.money[k]) + ' đ</dd></div>').join('') + '</dl></section>';
        let h = '<div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-700 dark:bg-slate-900/40"><div class="flex min-w-0 items-center gap-3"><span class="grid h-11 w-11 shrink-0 place-items-center rounded-xl bg-pcrm-100 text-pcrm-700 dark:bg-pcrm-950 dark:text-pcrm-200"><i class="bi bi-person-badge text-lg" aria-hidden="true"></i></span><div class="min-w-0"><p class="font-bold text-slate-900 dark:text-white">' + esc(d.employee.name || 'Nhân viên') + '</p><p class="mt-1 text-xs text-slate-500 dark:text-slate-400">' + (identity || 'Chưa có thông tin bổ sung') + '</p></div></div>' + (d.editable ? '<button type="button" class="btn-secondary btn-sm" data-override-line="' + esc(d.id) + '"><i class="bi bi-pencil-square" aria-hidden="true"></i> Điều chỉnh công, giờ</button>' : '<span class="badge badge-neutral">Chỉ xem</span>') + '</div>';
        if (d.warnings.length) h += '<div class="rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800 dark:border-red-900 dark:bg-red-950 dark:text-red-200" role="alert"><p class="font-semibold"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i> Cần kiểm tra</p><ul class="mt-2 list-disc space-y-1 pl-5">' + d.warnings.map(w => '<li>' + esc(w) + '</li>').join('') + '</ul></div>';
        h += '<div class="grid gap-3 sm:grid-cols-3">' + metric('Tổng thu nhập', d.money.gross, 'bi-wallet2', 'bg-pcrm-800') + metric('BH người lao động', d.money.insurance_employee, 'bi-shield-check', 'bg-slate-700') + metric('Thực lĩnh', d.money.net, 'bi-cash-stack', Number(d.money.net) < 0 ? 'bg-rose-800' : 'bg-emerald-800') + '</div>';
        h += '<section class="rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-800"><div class="mb-3 flex items-center gap-2"><span class="grid h-8 w-8 place-items-center rounded-lg bg-pcrm-50 text-pcrm-700 dark:bg-pcrm-950 dark:text-pcrm-200"><i class="bi bi-calendar-check" aria-hidden="true"></i></span><div><h3 class="text-sm font-bold">Ngày công và giờ làm</h3><p class="text-xs text-slate-500">Thông tin dùng để tính lương trong kỳ</p></div></div><div class="grid grid-cols-2 gap-2 sm:grid-cols-4">' + stat('Công chuẩn', d.days.standard_days) + stat('Ngày hưởng lương', d.days.paid_days) + stat('Ngày đi làm', d.days.worked_days) + stat('Nghỉ không lương', d.days.unpaid_leave_days) + stat('TC thường (giờ)', d.hours.ot_hours_normal) + stat('TC nghỉ (giờ)', d.hours.ot_hours_rest) + stat('TC lễ (giờ)', d.hours.ot_hours_holiday) + stat('Giờ ban đêm', d.hours.night_hours) + '</div></section>';
        if (d.insurance_skip_reason) h += '<p class="rounded-lg bg-amber-50 p-3 text-xs text-amber-800 dark:bg-amber-950 dark:text-amber-200"><i class="bi bi-info-circle" aria-hidden="true"></i> Không tính bảo hiểm: ' + esc({unpaid_leave: 'nghỉ không lương dài ngày', not_insured: 'không thuộc diện đóng bảo hiểm'}[d.insurance_skip_reason] || d.insurance_skip_reason) + '</p>';
        h += '<div class="grid items-start gap-3 lg:grid-cols-2">' + section('Thu nhập', 'bi-wallet2', ['base_pay', 'ot_pay', 'night_pay', 'allowance_total', 'kpi', 'bonus', 'gross']) + section('Bảo hiểm và thuế', 'bi-shield-check', ['exempt_income', 'taxable_income', 'insurance_employee', 'family_deduction', 'assessable_income', 'pit', 'deductions_after_tax', 'net']) + '</div>';
        h += section('Chi phí doanh nghiệp', 'bi-building', ['insurance_employer', 'union_fund', 'total_cost']);
        if (d.items.length) {
            h += '<section class="rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-800"><h3 class="mb-3 flex items-center gap-2 text-sm font-bold"><i class="bi bi-list-check text-pcrm-700" aria-hidden="true"></i> Các khoản lương <span class="badge badge-neutral">' + d.items.length + '</span></h3><div class="divide-y divide-slate-100 dark:divide-slate-700">';
            d.items.forEach(i => {
                h += '<div class="flex flex-wrap items-center justify-between gap-3 py-3"><div class="min-w-0"><p class="text-sm font-semibold">' + esc(i.name) + ' ' + (i.is_manual ? '<span class="badge badge-warning">Sửa tay</span>' : '') + '</p><p class="mt-1 text-xs text-slate-500">' + esc(groups[i.group] || i.group) + (i.note ? ' · ' + esc(i.note) : '') + '</p></div><div class="flex items-center gap-3"><div class="text-right"><p class="text-sm font-semibold tabular-nums">' + fmt(i.amount) + ' đ</p>' + (i.is_manual && i.auto_amount !== null ? '<p class="text-xs text-slate-500">Tự tính ' + fmt(i.auto_amount) + ' đ</p>' : '') + '</div>' + (d.editable ? '<button type="button" class="btn-secondary btn-sm" data-edit-item="' + esc(i.code) + '" data-name="' + esc(i.name) + '" data-amount="' + esc(i.amount) + '" data-group="' + esc(i.group) + '" data-note="' + esc(i.note) + '"><i class="bi bi-pencil-square" aria-hidden="true"></i> Sửa</button>' : '') + '</div></div>';
            });
            h += '</div></section>';
        }
        if (d.overrides.length) {
            h += '<section class="rounded-xl border border-amber-200 bg-amber-50 p-4 dark:border-amber-900 dark:bg-amber-950"><h3 class="mb-3 text-sm font-bold text-amber-900 dark:text-amber-100"><i class="bi bi-pencil-square" aria-hidden="true"></i> Giá trị ghi đè</h3><div class="space-y-2">';
            d.overrides.forEach(o => {
                h += '<div class="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-white p-3 text-sm dark:bg-slate-800"><div><p><strong>' + esc(o.label) + ':</strong> ' + esc(o.manual) + ' <span class="text-xs text-slate-500">(tự tính ' + esc(o.auto ?? '—') + ')</span></p><p class="mt-1 text-xs text-slate-500">' + esc(o.reason) + '</p></div>' + (d.editable ? '<form method="POST" action="' + clearUrl.replace('__L__', d.id).replace('__F__', encodeURIComponent(o.field)) + '"><input type="hidden" name="_token" value="' + csrf + '"><input type="hidden" name="_method" value="DELETE"><button class="btn-secondary btn-sm" type="submit"><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i> Bỏ ghi đè</button></form>' : '') + '</div>';
            });
            h += '</div></section>';
        }
        return h;
    }

    document.getElementById('payroll-line-body').addEventListener('click', function (e) {
        const edit = e.target.closest('[data-edit-item]');
        const over = e.target.closest('[data-override-line]');
        const lineId = e.currentTarget.dataset.lineId;
        if (edit) {
            const f = document.getElementById('edit-payroll-item-form');
            f.action = itemUrl.replace('__L__', window.currentPayrollLine).replace('__C__', encodeURIComponent(edit.dataset.editItem));
            f.querySelector('[name=amount]').value = edit.dataset.amount;
            f.querySelector('[name=note]').value = edit.dataset.note || '';
            document.getElementById('edit-payroll-item-title').textContent = edit.dataset.name + (edit.dataset.group === 'deduction' ? ' (bắt buộc ghi chú)' : '');
            closeModal('payroll-line-detail'); openModal('edit-payroll-item');
        }
        if (over) {
            document.getElementById('override-payroll-form').action = @json(route('payroll-lines.overrides.update', ['line' => '__L__'])).replace('__L__', window.currentPayrollLine);
            closeModal('payroll-line-detail'); openModal('override-payroll');
        }
    });
    const open = window.openPayrollLine;
    window.openPayrollLine = function (id) { window.currentPayrollLine = id; open(id); };
})();
</script>
@endpush
