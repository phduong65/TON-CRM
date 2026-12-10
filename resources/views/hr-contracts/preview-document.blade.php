<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>{{ $name }}</title>
    <style>
        *{box-sizing:border-box}body{margin:0;background:#eef1f7;color:#17233a;font:14px/1.5 system-ui,sans-serif}.notice{padding:12px 20px;background:#e5ecfa;color:#31476e;font-size:13px}.document{max-width:860px;min-height:80vh;margin:24px auto;padding:56px 64px;background:white;box-shadow:0 3px 16px #1a2c4c1c}.document p{white-space:pre-wrap;margin:0 0 .8em;line-height:1.7}.sheet-nav{display:flex;flex-wrap:wrap;gap:8px;padding:14px 20px 0}.sheet-nav a{padding:6px 10px;border:1px solid #cbd5e7;border-radius:6px;color:#12296a;background:#fff;text-decoration:none;font-weight:600;font-size:12px}.sheet{margin:16px 20px 24px;background:#fff;border:1px solid #dbe2ef;border-radius:8px;overflow:hidden}.sheet h2{margin:0;padding:12px 16px;font-size:15px}.sheet-scroll{overflow-x:auto}table{border-collapse:separate;border-spacing:0;min-width:100%;font-size:13px}td,th{border-right:1px solid #e1e6ef;border-top:1px solid #e1e6ef;padding:7px 10px;min-width:96px;max-width:260px;white-space:pre-wrap;overflow-wrap:anywhere;vertical-align:top}th{background:#f1f4fa;color:#52627c;text-align:center;font-weight:600}.row-number{position:sticky;left:0;min-width:42px;background:#f1f4fa;z-index:1}tbody tr:hover td{background:#f7f9fd}@media(max-width:600px){.document{margin:12px;padding:24px}.sheet{margin:12px}.sheet-nav{padding:12px 12px 0}}
    </style>
</head>
<body>
<div class="notice">Bản xem trước nội dung; bố cục và hình ảnh có thể khác tệp gốc. Tải tệp để xem đầy đủ. @if($preview['kind'] === 'spreadsheet')Tối đa 10 trang tính, 200 dòng và 30 cột mỗi trang; công thức hiển thị giá trị đã lưu nếu có.@endif</div>
@if($preview['kind'] === 'document')
<main class="document">@forelse($preview['paragraphs'] as $paragraph)<p>{{ $paragraph !== '' ? $paragraph : "\u{00A0}" }}</p>@empty<p>Không tìm thấy văn bản trong tài liệu.</p>@endforelse</main>
@else
@if(count($preview['sheets']) > 1)<nav class="sheet-nav" aria-label="Trang tính">@foreach($preview['sheets'] as $sheet)<a href="#sheet-{{ $loop->index }}">{{ $sheet['name'] }}</a>@endforeach</nav>@endif
<main>@forelse($preview['sheets'] as $sheet)<section class="sheet" id="sheet-{{ $loop->index }}"><h2>{{ $sheet['name'] }}</h2><div class="sheet-scroll"><table><thead><tr><th class="row-number" scope="col">#</th>@foreach($sheet['columns'] as $column)<th scope="col">{{ $column }}</th>@endforeach</tr></thead><tbody>@foreach($sheet['rows'] as $row)<tr><th class="row-number" scope="row">{{ $loop->iteration }}</th>@foreach($row as $cell)<td>{{ $cell }}</td>@endforeach</tr>@endforeach</tbody></table></div></section>@empty<div class="document">Không tìm thấy trang tính.</div>@endforelse</main>
@endif
</body></html>
