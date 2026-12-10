@if($reconciliation['changed_after_lock'])
<div class="mb-4 rounded-xl border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-700 dark:bg-amber-950 dark:text-amber-100" role="alert" data-changed-after-lock>
    <i class="bi bi-exclamation-triangle" aria-hidden="true"></i> Chấm công thay đổi sau khi chốt bảng lương. Số liệu đã chốt không đổi; cân nhắc mở lại nếu cần cập nhật.
</div>
@endif
<div class="card overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full min-w-[640px] text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase text-slate-500 dark:bg-slate-900"><tr><th class="px-4 py-2">Loại</th><th class="px-4 py-2">Nhân viên</th><th class="px-4 py-2">Chi tiết</th></tr></thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
            @forelse($reconciliation['rows'] as $r)
                <tr><td class="px-4 py-2">{{ \App\Services\Hr\Payroll\PayrollReconciliationService::typeLabel($r['type']) }}</td><td class="px-4 py-2">{{ $r['name'] }} <span class="text-xs text-slate-500">{{ $r['code'] }}</span></td><td class="px-4 py-2">{{ $r['detail'] }}</td></tr>
            @empty
                <tr><td colspan="3" class="px-4 py-8 text-center text-slate-500">Bảng lương khớp với chấm công hiện tại.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
