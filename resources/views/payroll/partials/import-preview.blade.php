<div class="card mb-4 p-4" data-import-preview>
    <h2 class="text-sm font-semibold">Xem trước nhập Excel</h2>
    @if(! empty($importPreview['errors']))
    <ul class="mt-2 list-disc pl-5 text-sm text-red-600 dark:text-red-400">@foreach($importPreview['errors'] as $e)<li>{{ $e }}</li>@endforeach</ul>
    @endif
    @if(! empty($importPreview['rows']))
    <p class="mt-2 text-sm">{{ count($importPreview['rows']) }} nhân viên hợp lệ sẽ được cập nhật:</p>
    <ul class="mt-1 text-xs text-slate-600 dark:text-slate-300">
        @foreach(array_slice($importPreview['rows'], 0, 20) as $r)
        <li>{{ $r['code'] }}@foreach(['kpi_pct' => 'KPI %', 'bonus' => 'Thưởng', 'advance' => 'Tạm ứng', 'compensation' => 'Bồi thường'] as $k => $label)@if(isset($r[$k])) · {{ $label }}: {{ $r[$k] }}@endif @endforeach</li>
        @endforeach
    </ul>
    @if($canCalculate)
    <form method="POST" action="{{ route('payroll.import', $period) }}" class="mt-3">@csrf<input type="hidden" name="confirm" value="1">
        <button class="btn-primary" type="submit">Xác nhận nhập</button></form>
    @endif
    @else
    <p class="mt-2 text-sm text-slate-500">Không có dòng hợp lệ để nhập.</p>
    @endif
</div>
