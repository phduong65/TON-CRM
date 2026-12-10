<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $document->doc_no }} · {{ $document->kindLabel() }}</title>
    <style>
        :root { color-scheme: light; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #f1f5f9; color: #0f172a; font: 14px/1.5 "Times New Roman", Georgia, serif; }
        .sheet { max-width: 210mm; margin: 16px auto; padding: 18mm 16mm; background: #fff; box-shadow: 0 1px 8px rgba(0,0,0,.12); }
        .toolbar { max-width: 210mm; margin: 16px auto 0; display: flex; justify-content: flex-end; gap: 8px; }
        .toolbar button, .toolbar a { font: 600 14px/1 system-ui, sans-serif; padding: 10px 14px; border-radius: 8px; border: 1px solid #94a3b8; background: #fff; color: #0f172a; cursor: pointer; text-decoration: none; }
        .toolbar button { background: #0E2158; border-color: #0E2158; color: #fff; }
        header.company { text-align: center; }
        header.company p { margin: 0; }
        h1 { margin: 18px 0 2px; text-align: center; font-size: 20px; text-transform: uppercase; }
        .no { text-align: center; margin: 0 0 14px; }
        dl { display: grid; grid-template-columns: 160px 1fr; gap: 4px 12px; margin: 0 0 14px; }
        dt { color: #475569; } dd { margin: 0; font-weight: 600; }
        table { width: 100%; border-collapse: collapse; margin: 8px 0 18px; }
        th, td { border: 1px solid #334155; padding: 5px 7px; text-align: left; vertical-align: top; }
        th { background: #e2e8f0; font-size: 13px; } td.num { text-align: right; white-space: nowrap; }
        .sign { display: grid; grid-template-columns: 1fr 1fr; gap: 24px; text-align: center; margin-top: 24px; }
        .sign p { margin: 0; } .sign .space { height: 80px; }
        .note { font-size: 13px; color: #334155; }
        @media print {
            body { background: #fff; }
            .toolbar { display: none; }
            .sheet { margin: 0; box-shadow: none; max-width: none; padding: 0; }
            @page { size: A4; margin: 16mm; }
        }
    </style>
</head>
<body>
@if(request()->boolean('print'))<script>window.addEventListener('load', function () { window.print(); });</script>@endif
@php
    $snap = $document->employee_snapshot ?? [];
    $company_name = $company?->company_name ?: $document->branch?->name;
    $isReturn = $document->kind === 'return';
    $money = fn ($v) => number_format((float) $v, 0, ',', '.');
@endphp
<div class="toolbar"><button type="button" onclick="window.print()">In phiếu</button><a href="javascript:window.close()">Đóng</a></div>
<main class="sheet">
    <header class="company">
        <p><strong>{{ $company_name }}</strong></p>
        @if($company?->address)<p>{{ $company->address }}</p>@endif
        @if($company?->tax_number)<p>Mã số thuế: {{ $company->tax_number }}</p>@endif
    </header>
    <h1>{{ $document->kindLabel() }}</h1>
    <p class="no">Số: {{ $document->doc_no }} · Ngày {{ $document->issued_on->format('d/m/Y') }}</p>
    <dl>
        <dt>{{ $isReturn ? 'Bên giao (nhân viên)' : 'Bên nhận (nhân viên)' }}</dt><dd>{{ $snap['name'] ?? $document->employee?->name }} · {{ $snap['code'] ?? $document->employee?->code }}</dd>
        <dt>Chức danh</dt><dd>{{ $snap['position'] ?? '—' }}</dd>
        <dt>Phòng ban</dt><dd>{{ $snap['department'] ?? '—' }}</dd>
        <dt>Chi nhánh</dt><dd>{{ $document->branch?->name }}</dd>
    </dl>
    <table>
        <thead><tr><th>STT</th><th>Mã</th><th>Tên tài sản</th><th>Thông tin</th><th>Nguyên giá (đ)</th><th>Giá trị còn lại (đ)</th><th>Tình trạng</th></tr></thead>
        <tbody>
        @foreach($items as $i => $item)
        <tr>
            <td>{{ $i + 1 }}</td><td>{{ $item->asset?->code }}</td><td>{{ $item->asset?->name }}</td><td>{{ $item->asset?->category?->name }} · {{ $item->asset?->serial_no ?: '—' }}</td><td class="num">{{ $money($item->asset?->original_value ?? 0) }}</td><td class="num">{{ $money($residuals[$item->id] ?? 0) }}@if($isReturn && $item->return_percentage !== null)<br>({{ $item->return_percentage }}%)@endif</td><td>{{ $isReturn ? ($item->condition_in ?: '—') : ($item->condition_out ?: '—') }}@if($isReturn && $item->return_description)<br>{{ $item->return_description }}@endif</td>
        </tr>
        @endforeach
        </tbody>
    </table>
    @if($isReturn && $items->contains(fn ($item) => $item->return_photo_path))<h2>Ảnh hiện trạng</h2>@foreach($items as $item)@if($item->return_photo_path)<p><strong>{{ $item->asset?->code }} · {{ $item->asset?->name }}</strong></p><img src="{{ route('asset-documents.photo', [$document, $item]) }}" alt="Ảnh hiện trạng {{ $item->asset?->name }}" style="max-width: 100%; max-height: 180mm; object-fit: contain">@endif @endforeach @endif
    @if($document->note)<p class="note">Ghi chú: {{ $document->note }}</p>@endif
    <p class="note">Giá trị còn lại tính theo khấu hao đường thẳng tại ngày lập phiếu. Nhân viên chịu trách nhiệm bảo quản tài sản và hoàn trả khi nghỉ việc hoặc khi được yêu cầu.</p>
    <div class="sign">
        <div><p><strong>{{ $isReturn ? 'Bên nhận lại' : 'Bên giao' }}</strong></p><p>(Ký, ghi rõ họ tên)</p><div class="space"></div><p>{{ $document->issuer?->name }}</p></div>
        <div><p><strong>{{ $isReturn ? 'Bên giao (nhân viên)' : 'Bên nhận' }}</strong></p><p>(Ký, ghi rõ họ tên)</p><div class="space"></div><p>{{ $snap['name'] ?? $document->employee?->name }}</p></div>
    </div>
</main>
</body>
</html>
