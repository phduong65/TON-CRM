<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Checklist hội nhập · {{ $onboarding->employee?->name }}</title>
    <style>
        :root { color-scheme: light; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #f1f5f9; color: #0f172a; font: 14px/1.5 "Times New Roman", Georgia, serif; }
        .sheet { max-width: 210mm; margin: 16px auto; padding: 18mm 16mm; background: #fff; box-shadow: 0 1px 8px rgba(0,0,0,.12); }
        .toolbar { max-width: 210mm; margin: 16px auto 0; display: flex; justify-content: flex-end; gap: 8px; }
        .toolbar button { font: 600 14px/1 system-ui, sans-serif; padding: 10px 14px; border-radius: 8px; border: 1px solid #0E2158; background: #0E2158; color: #fff; cursor: pointer; }
        h1 { margin: 0 0 4px; text-align: center; font-size: 20px; text-transform: uppercase; }
        .sub { text-align: center; margin: 0 0 14px; }
        dl { display: grid; grid-template-columns: 170px 1fr; gap: 4px 12px; margin: 0 0 14px; }
        dt { color: #475569; } dd { margin: 0; font-weight: 600; }
        h2 { font-size: 15px; margin: 16px 0 6px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #334155; padding: 5px 7px; text-align: left; vertical-align: top; }
        th { background: #e2e8f0; font-size: 13px; }
        td.box { width: 28px; text-align: center; }
        .sign { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 24px; text-align: center; margin-top: 28px; }
        .sign p { margin: 0; } .sign .space { height: 70px; }
        @media print { body { background: #fff; } .toolbar { display: none; } .sheet { margin: 0; box-shadow: none; max-width: none; padding: 0; } @page { size: A4; margin: 16mm; } }
    </style>
</head>
<body>
<div class="toolbar"><button type="button" onclick="window.print()">In</button></div>
<main class="sheet">
    <h1>Checklist hội nhập nhân sự mới</h1>
    <p class="sub">{{ $onboarding->template_name }}</p>
    <dl>
        <dt>Nhân viên</dt><dd>{{ $onboarding->employee?->name }} ({{ $onboarding->employee?->code }})</dd>
        <dt>Bộ phận, chức danh</dt><dd>{{ $onboarding->employee?->team?->name }}@if($onboarding->employee?->position) · {{ $onboarding->employee->position->name }}@endif</dd>
        <dt>Ngày đi làm</dt><dd>{{ $onboarding->start_date->format('d/m/Y') }}</dd>
        <dt>Phụ trách nhân sự</dt><dd>{{ $onboarding->hrOwner?->name ?? '—' }}</dd>
        <dt>Trưởng bộ phận</dt><dd>{{ $onboarding->manager?->name ?? '—' }}</dd>
        <dt>Người đồng hành</dt><dd>{{ $onboarding->buddy?->name ?? '—' }}</dd>
    </dl>
    @foreach(\App\Models\OnboardingTemplateTask::PHASES as $phaseKey => $phaseLabel)
    @continue(! $phases->has($phaseKey))
    <h2>{{ $phaseLabel }}</h2>
    <table>
        <thead><tr><th style="width:28px"></th><th>Công việc</th><th style="width:120px">Người phụ trách</th><th style="width:78px">Hạn</th></tr></thead>
        <tbody>
        @foreach($phases[$phaseKey] as $t)
        <tr><td class="box">{{ $t->done_at ? '☑' : '☐' }}</td><td>{{ $t->title }}@unless($t->is_required) <em>(không bắt buộc)</em>@endunless</td><td>{{ $t->assigneeLabel() }}@if($t->assignee) — {{ $t->assignee->name }}@endif</td><td>{{ $t->due_date?->format('d/m/Y') }}</td></tr>
        @endforeach
        </tbody>
    </table>
    @endforeach
    <div class="sign">
        <div><p><strong>Người mới</strong></p><div class="space"></div></div>
        <div><p><strong>Trưởng bộ phận</strong></p><div class="space"></div></div>
        <div><p><strong>Hành chính nhân sự</strong></p><div class="space"></div></div>
    </div>
</main>
</body>
</html>
