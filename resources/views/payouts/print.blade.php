<!doctype html>
<html lang="vi">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Phiếu chi lương tiền mặt {{ $batch->code }}</title>
<style>
    @page { size: A4; margin: 14mm; }
    body { font-family: Arial, sans-serif; font-size: 12px; color: #111; margin: 16px; }
    h1 { font-size: 16px; margin: 0 0 4px; text-align: center; text-transform: uppercase; }
    .meta { text-align: center; margin-bottom: 12px; }
    table { width: 100%; border-collapse: collapse; }
    th, td { border: 1px solid #555; padding: 6px 8px; vertical-align: middle; }
    th { background: #eee; text-align: left; }
    .num { text-align: right; font-variant-numeric: tabular-nums; }
    .sign { width: 28%; height: 34px; }
    tr { page-break-inside: avoid; break-inside: avoid; }
    .foot { display: flex; justify-content: space-between; margin-top: 28px; text-align: center; }
    .foot div { width: 30%; }
    @media print { .no-print { display: none; } }
</style>
</head>
<body>
<p class="no-print"><button onclick="window.print()">In</button></p>
<h1>Phiếu chi lương tiền mặt</h1>
<p class="meta">Mã {{ $batch->code }} · Tháng {{ $batch->period?->periodLabel() }} · {{ $batch->branch?->name }}</p>
<table>
    <thead><tr><th style="width:40px">STT</th><th>Mã NV</th><th>Họ tên</th><th class="num">Số tiền (đồng)</th><th class="sign">Ký nhận</th></tr></thead>
    <tbody>
    @foreach($lines as $i => $l)
        <tr>
            <td>{{ $i + 1 }}</td>
            <td>{{ $l->employee?->code }}</td>
            <td>{{ $l->employee?->name }}</td>
            <td class="num">{{ number_format((float) $l->amount, 0, ',', '.') }}</td>
            <td class="sign">@if($l->received_at)<small>Đã nhận {{ $l->received_at->format('d/m/Y') }}</small>@endif</td>
        </tr>
    @endforeach
    </tbody>
    <tfoot><tr><th colspan="3">Tổng cộng ({{ $batch->person_count }} người)</th><th class="num">{{ number_format((float) $batch->total_amount, 0, ',', '.') }}</th><th></th></tr></tfoot>
</table>
<div class="foot"><div>Người lập<br><br><br></div><div>Kế toán<br><br><br></div><div>Giám đốc<br><br><br></div></div>
</body>
</html>
