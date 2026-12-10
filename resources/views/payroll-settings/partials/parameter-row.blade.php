@php
    $branchOfVersion = $version->branch_id ? (int) $version->branch_id : null;
    $canEdit = $manages($branchOfVersion, 'edit-payroll-settings') || ($schema->isInsurance($key) && $manages($branchOfVersion, 'edit-insurance-settings'));
    $canVerify = $manages($branchOfVersion, 'verify-payroll-parameters');
    $payload = [
        'id' => $version->id, 'key' => $key, 'label' => $def['label'], 'summary' => $schema->summary($key, $version->value),
        'form' => $schema->toForm($key, $version->value), 'effective_from' => $version->effective_from->toDateString(),
        'legal_basis' => $version->legal_basis, 'note' => $version->note,
        'scope' => $version->branch_id ? ($version->branch?->name ?? 'Chi nhánh') : 'Toàn hệ thống', 'creator' => $version->creator?->name,
    ];
@endphp
<tr data-parameter-version="{{ $version->id }}">
    <td class="px-4 py-2">
        @if($primary)<p class="font-medium">{{ $def['label'] }}</p><p class="text-xs text-slate-500">{{ $key }}@isset($def['unit']) · {{ $def['unit'] }}@endisset</p>
        @else<p class="text-xs text-slate-500">Phiên bản #{{ $version->id }}</p>@endif
    </td>
    <td class="px-4 py-2 tabular-nums">{{ $schema->summary($key, $version->value) }}
        <p class="mt-0.5 max-w-md text-xs text-slate-500">Căn cứ: {{ $version->legal_basis }}</p>
        @if($version->note)<p class="max-w-md text-xs text-slate-500">Ghi chú: {{ $version->note }}</p>@endif
    </td>
    <td class="px-4 py-2">{{ $version->effective_from->format('d/m/Y') }}@if($version->isLocked())<p class="text-xs text-slate-500"><i class="bi bi-lock" aria-hidden="true"></i> Đã dùng cho kỳ chốt</p>@endif</td>
    <td class="px-4 py-2 text-xs">{{ $payload['scope'] }}</td>
    <td class="px-4 py-2">
        @if($version->isVerified())
        <span class="badge badge-success">Đã xác nhận</span><p class="mt-0.5 text-xs text-slate-500">{{ $version->verifier?->name ?? 'Người dùng đã xoá' }} · {{ $version->verified_at->format('d/m/Y') }}</p>
        @else
        <span class="badge badge-warning">Chưa xác nhận</span>
        @endif
    </td>
    <td class="whitespace-nowrap px-4 py-2 text-right">
        @if($primary && $canEdit)
        <button type="button" class="btn-ghost" title="Tạo phiên bản mới" aria-label="Tạo phiên bản mới của {{ $def['label'] }}" onclick="openCreatePayrollParameter(@js($key), @js($branchOfVersion))"><i class="bi bi-plus-lg" aria-hidden="true"></i></button>
        @endif
        @if($canEdit && ! $version->isLocked())
        <button type="button" class="btn-ghost" aria-label="Sửa" data-parameter="{{ json_encode($payload, JSON_UNESCAPED_UNICODE) }}" data-action="{{ route('payroll-parameters.update', $version) }}" onclick="openEditPayrollParameter(this)"><i class="bi bi-pencil" aria-hidden="true"></i></button>
        @endif
        @if($canVerify && ! $version->isVerified())
        <button type="button" class="btn-ghost text-emerald-700" aria-label="Xác nhận" title="Xác nhận" data-parameter="{{ json_encode($payload, JSON_UNESCAPED_UNICODE) }}" data-action="{{ route('payroll-parameters.verify', $version) }}" onclick="openVerifyPayrollParameter(this)"><i class="bi bi-patch-check" aria-hidden="true"></i></button>
        @elseif($canVerify)
        <form method="POST" action="{{ route('payroll-parameters.unverify', $version) }}" class="inline">@csrf<button type="submit" class="btn-ghost" aria-label="Bỏ xác nhận" title="Bỏ xác nhận"><i class="bi bi-patch-minus" aria-hidden="true"></i></button></form>
        @endif
        @if($canEdit && ! $version->isLocked() && ! $version->isVerified())
        <button type="button" class="btn-ghost text-red-600" aria-label="Xoá" data-parameter="{{ json_encode($payload, JSON_UNESCAPED_UNICODE) }}" data-action="{{ route('payroll-parameters.destroy', $version) }}" onclick="openDeletePayrollParameter(this)"><i class="bi bi-trash" aria-hidden="true"></i></button>
        @endif
    </td>
</tr>
