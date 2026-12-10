@php($money = fn ($v) => number_format((float) $v, 0, ',', '.'))
<p class="mb-3 text-xs text-slate-500">Tổng cộng các dòng đã chốt của bảng lương, tách phần người lao động và phần doanh nghiệp. Hệ thống không tính lại tiền bảo hiểm. Kinh phí công đoàn nộp riêng nên không nằm trong "Tổng nộp BHXH".</p>
<div class="card overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full min-w-[560px] text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase text-slate-500 dark:bg-slate-900"><tr><th class="px-4 py-2">Quỹ</th><th class="px-4 py-2 text-right">Người lao động</th><th class="px-4 py-2 text-right">Doanh nghiệp</th><th class="px-4 py-2 text-right">Cộng</th></tr></thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
            @foreach($totals['funds'] as $code => $fund)
                <tr data-fund="{{ $code }}">
                    <td class="px-4 py-2 font-medium">{{ $fund['label'] }}</td>
                    <td class="px-4 py-2 text-right tabular-nums">{{ $money($fund['employee']) }}</td>
                    <td class="px-4 py-2 text-right tabular-nums">{{ $money($fund['employer']) }}</td>
                    <td class="px-4 py-2 text-right tabular-nums">{{ $money($fund['total']) }}</td>
                </tr>
            @endforeach
            </tbody>
            <tfoot class="bg-slate-50 font-semibold dark:bg-slate-900">
                <tr data-fund="total"><td class="px-4 py-2">Tổng nộp BHXH (không gồm công đoàn)</td><td class="px-4 py-2 text-right tabular-nums">{{ $money($totals['employee']) }}</td><td class="px-4 py-2 text-right tabular-nums">{{ $money($totals['employer']) }}</td><td class="px-4 py-2 text-right tabular-nums">{{ $money($totals['total']) }}</td></tr>
            </tfoot>
        </table>
    </div>
</div>
