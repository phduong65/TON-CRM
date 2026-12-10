@php($modalId = 'create-payout')
@php($isOld = old('_modal') === $modalId)
@php($money = fn ($v) => number_format((float) $v, 0, ',', '.'))
@include('hr.partials.modal-start', ['modalId' => $modalId, 'modalTitle' => 'Lập bảng chi lương'])
<div class="pcrm-modal-body space-y-4" data-modal-body>
    <form method="GET" action="{{ route('payouts.index') }}" class="flex flex-wrap items-end gap-3">
        <div class="min-w-64 flex-1"><label class="form-label" for="{{ $modalId }}-period">Kỳ lương đã duyệt</label>
            <select class="form-input" id="{{ $modalId }}-period" name="period" required><option value="">— Chọn kỳ —</option>@foreach($creatable as $p)<option value="{{ $p->id }}" @selected($selected && $selected->id === $p->id)>{{ $p->periodLabel() }} · {{ $p->branch?->name }}</option>@endforeach</select></div>
        <button class="btn-secondary" type="submit">Xem danh sách</button>
    </form>

    @if($selected)
    <form id="{{ $modalId }}-form" method="POST" action="{{ route('payouts.store') }}" class="space-y-3">
        @csrf<input type="hidden" name="_modal" value="{{ $modalId }}"><input type="hidden" name="period_id" value="{{ $selected->id }}">
        @include('hr.partials.errors', ['modalId' => $modalId])
        <fieldset class="flex flex-wrap gap-4 text-sm"><legend class="form-label">Hình thức chi</legend>
            @foreach(\App\Models\PayrollPayoutBatch::TYPES as $k => $label)
            <label class="flex items-center gap-2"><input type="radio" name="type" value="{{ $k }}" onchange="payoutApplyType('{{ $k }}')" @checked(($isOld ? old('type') : ($candidates->contains('method', 'bank') ? 'bank' : 'cash')) === $k)> {{ $label }}</label>
            @endforeach
        </fieldset>
        <p class="text-xs text-slate-500">Nhân viên chọn chuyển khoản nhưng thiếu số tài khoản không vào được lô chuyển khoản: hãy chuyển sang lô tiền mặt hoặc bỏ chọn. Thông tin ngân hàng được chụp lại tại lúc lập lô.</p>
        <div class="overflow-x-auto rounded-lg border border-slate-200 dark:border-slate-700">
            <table class="w-full min-w-[560px] text-sm">
                <thead class="bg-slate-50 text-left text-xs uppercase text-slate-500 dark:bg-slate-900"><tr><th class="px-3 py-2"><span class="sr-only">Chọn</span></th><th class="px-3 py-2">Nhân viên</th><th class="px-3 py-2">Nhận lương</th><th class="px-3 py-2 text-right">Thực lĩnh</th><th class="px-3 py-2">Ghi chú</th></tr></thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                @forelse($candidates as $c)
                    @php($held = $c['batch_code'] !== null)
                    <tr>
                        <td class="px-3 py-2"><input type="checkbox" name="line_ids[]" value="{{ $c['line']->id }}" class="payout-line" data-method="{{ $c['method'] }}" data-missing="{{ $c['missing_account'] ? 1 : 0 }}" data-held="{{ $held ? 1 : 0 }}" aria-label="Chọn {{ $c['line']->employee_name }}" @disabled($held) @checked($isOld && in_array((string) $c['line']->id, array_map('strval', (array) old('line_ids')), true))></td>
                        <td class="px-3 py-2">{{ $c['line']->employee_name }} <span class="text-xs text-slate-500">{{ $c['line']->employee_code }}</span></td>
                        <td class="px-3 py-2">{{ \App\Models\EmployeeProfile::PAYMENT_METHODS[$c['method']] ?? $c['method'] }}</td>
                        <td class="px-3 py-2 text-right tabular-nums">{{ $money($c['line']->net) }}</td>
                        <td class="px-3 py-2 text-xs">@if($held)<span class="badge badge-neutral">Đã nằm trong {{ $c['batch_code'] }}</span>@elseif($c['missing_account'])<span class="badge badge-warning">Thiếu số tài khoản</span>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-3 py-6 text-center text-slate-500">Kỳ này không có dòng lương nào có thực lĩnh dương.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </form>
    @endif
</div>
<footer class="pcrm-modal-footer" data-modal-footer><button type="button" class="btn-secondary" onclick="closeModal('{{ $modalId }}')">Huỷ</button>@if($selected)<button class="btn-primary" type="submit" form="{{ $modalId }}-form">Lập bảng chi</button>@endif</footer>
@include('hr.partials.modal-end')
@if($selected)
<script>
function payoutApplyType(type) {
    document.querySelectorAll('.payout-line').forEach(function (box) {
        if (box.dataset.held === '1') { return; }
        var missing = box.dataset.missing === '1';
        box.disabled = type === 'bank' && missing;
        box.checked = type === 'bank' ? (box.dataset.method === 'bank' && !missing) : (box.dataset.method === 'cash' || missing);
    });
}
@unless($isOld)
document.addEventListener('DOMContentLoaded', function () {
    var picked = document.querySelector('input[name="type"]:checked');
    if (picked) { payoutApplyType(picked.value); }
});
@endunless
</script>
@endif
