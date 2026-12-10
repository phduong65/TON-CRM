<!doctype html>
<html lang="vi">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Phiếu lương {{ $period->periodLabel() }}</title>
<style>
    body { font-family: Arial, sans-serif; font-size: 13px; color: #111; margin: 16px; max-width: 640px; }
    .payslip-card { border: 1px solid #999; padding: 12px; }
    dl { display: grid; grid-template-columns: 1fr auto; gap: 2px 12px; margin: 0 0 8px; }
    dd { margin: 0; text-align: right; }
    @media print { .no-print { display: none; } }
</style>
</head>
<body>
<p class="no-print"><button onclick="window.print()">In</button></p>
@include('payslips.partials.payslip-card')
</body>
</html>
