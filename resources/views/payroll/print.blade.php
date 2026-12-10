<!doctype html>
<html lang="vi">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Bảng lương {{ $period->periodLabel() }} - {{ $period->branch?->name }}</title>
<style>
    body { font-family: Arial, sans-serif; font-size: 10px; color: #111; margin: 12px; }
    table { border-collapse: collapse; width: 100%; }
    th, td { border: 1px solid #999; padding: 2px 4px; }
    td.n { text-align: right; font-variant-numeric: tabular-nums; }
    @page { size: A4 landscape; margin: 8mm; }
    @media print { .no-print { display: none; } }
</style>
</head>
<body>
@php($m = fn ($v) => number_format((float) $v, 0, ',', '.'))
<p class="no-print"><button onclick="window.print()">In</button></p>
<h1 style="font-size:14px">Bảng lương tháng {{ $period->periodLabel() }} - {{ $period->branch?->name }} ({{ $period->statusLabel() }})</h1>
<table>
    <thead><tr><th>Mã</th><th>Họ tên</th><th>Công</th><th>Lương theo công</th><th>Tăng ca</th>@foreach($columns as $name)<th>{{ $name }}</th>@endforeach<th>Tổng thu nhập</th><th>BH NLĐ</th><th>Thuế TNCN</th><th>Thực lĩnh</th></tr></thead>
    <tbody>
    @foreach($lines as $l)
        @php($by = $l->items->keyBy('code'))
        <tr><td>{{ $l->employee_code }}</td><td>{{ $l->employee_name }}</td><td class="n">{{ $l->paid_days }}</td><td class="n">{{ $m($l->base_pay) }}</td><td class="n">{{ $m($l->ot_pay + $l->night_pay) }}</td>
            @foreach($columns as $code => $name)<td class="n">{{ $by->has($code) ? $m($by[$code]->amount) : '' }}</td>@endforeach
            <td class="n">{{ $m($l->gross) }}</td><td class="n">{{ $m($l->insurance_employee) }}</td><td class="n">{{ $m($l->pit) }}</td><td class="n">{{ $m($l->net) }}</td></tr>
    @endforeach
    </tbody>
</table>
</body>
</html>
