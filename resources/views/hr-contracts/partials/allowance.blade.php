<div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-600 dark:bg-slate-800" data-allowance-row>
    <div class="flex flex-wrap items-center gap-3 sm:flex-nowrap">
        <div class="w-full min-w-0 sm:w-auto sm:flex-1"><p class="text-sm font-semibold" data-allowance-label>{{ $allowance['name'] ?? 'Phụ cấp mới' }}</p><p class="mt-1 text-xs text-slate-500" data-allowance-note></p></div>
        <div class="w-28 shrink-0"><label class="sr-only" for="{{ $modalId }}-allowance-{{ $index }}-amount">Số tiền {{ $allowance['name'] ?? 'phụ cấp' }} (đồng)</label><input class="form-input text-right" id="{{ $modalId }}-allowance-{{ $index }}-amount" name="allowances[{{ $index }}][amount]" type="text" inputmode="numeric" pattern="[0-9.]+" value="{{ is_numeric($allowance['amount'] ?? 0) ? number_format((float)($allowance['amount'] ?? 0), 0, ',', '.') : ($allowance['amount'] ?? '') }}" data-contract-money data-allowance-amount required></div>
        <span class="shrink-0 text-xs text-slate-500" data-allowance-unit-label></span>
        <button type="button" class="grid h-9 w-9 shrink-0 place-items-center rounded-lg bg-rose-50 text-rose-700 hover:bg-rose-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-rose-700 dark:bg-rose-950 dark:text-rose-200" data-remove-allowance aria-label="Bỏ phụ cấp" title="Bỏ phụ cấp"><i class="bi bi-trash3" aria-hidden="true"></i></button>
    </div>
    <details class="mt-3 border-t border-slate-100 pt-3 text-xs dark:border-slate-700"><summary class="cursor-pointer font-semibold text-pcrm-700 dark:text-pcrm-300">Tùy chỉnh phụ cấp</summary>
        <div class="mt-3 grid grid-cols-2 gap-3">
            <div><label class="form-label" for="{{ $modalId }}-allowance-{{ $index }}-name">Tên phụ cấp</label><input id="{{ $modalId }}-allowance-{{ $index }}-name" class="form-input" name="allowances[{{ $index }}][name]" value="{{ $allowance['name'] ?? '' }}" maxlength="100" required></div>
            <div><label class="form-label" for="{{ $modalId }}-allowance-{{ $index }}-unit">Đơn vị</label><select class="form-input" id="{{ $modalId }}-allowance-{{ $index }}-unit" name="allowances[{{ $index }}][unit]" data-allowance-unit><option value="monthly">đ/tháng</option><option value="workday" @selected(($allowance['unit'] ?? '') === 'workday')>đ/ngày làm việc</option></select></div>
        </div>
        <div class="mt-3 flex flex-wrap gap-3 text-slate-600 dark:text-slate-300">
            <label class="flex items-center gap-1.5"><input type="hidden" name="allowances[{{ $index }}][insured]" value="0"><input type="checkbox" name="allowances[{{ $index }}][insured]" value="1" data-allowance-insured @checked($allowance['insured'] ?? false)> Chọn đóng BHXH</label>
            <label class="flex items-center gap-1.5"><input type="hidden" name="allowances[{{ $index }}][prorated]" value="0"><input type="checkbox" name="allowances[{{ $index }}][prorated]" value="1" @checked($allowance['prorated'] ?? false)> Theo ngày công</label>
        </div>
    </details>
</div>
