<!doctype html>
<html lang="vi">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Phiếu lương {{ $period->periodLabel() }} - {{ $period->branch?->name }}</title>
<style>
    body { font-family: Arial, sans-serif; font-size: 12px; color: #111; margin: 16px; }
    .payslip-card { border: 1px solid #999; padding: 12px; margin-bottom: 16px; page-break-inside: avoid; break-inside: avoid; }
    dl { display: grid; grid-template-columns: 1fr auto; gap: 2px 12px; margin: 0 0 8px; }
    dd { margin: 0; text-align: right; }
    .tabular-nums { font-variant-numeric: tabular-nums; }
    @media print { .no-print { display: none; } }
</style>
</head>
<body>
<p class="no-print"><button onclick="window.print()">In</button></p>
@foreach($lines as $line)
    @include('payslips.partials.payslip-card', ['line' => $line])
@endforeach
</body>
</html>
