@extends('layouts.admin')
@section('title', 'Hợp đồng · Kho hợp đồng mẫu')
@section('page-title', request('section') === 'company' ? 'Thông tin công ty trên hợp đồng' : 'Hợp đồng · Kho hợp đồng mẫu')
@section('page-subtitle', 'Mẫu dùng khi lập văn bản hợp đồng, tự điền thông tin từ hồ sơ và các khoản thu nhập đã lưu')
@section('breadcrumb', 'Nhân sự / Hợp đồng / Kho mẫu')
@section('page-actions')
<a class="btn-secondary" href="{{ route('hr-contracts.index') }}">← Về Sổ hợp đồng</a>
<a class="btn-secondary" href="{{ route('contract-templates.index', ['section' => 'company']) }}">Thông tin công ty trên hợp đồng</a>
<a class="btn-secondary" href="{{ route('contract-templates.index') }}"><i class="bi bi-folder2" aria-hidden="true"></i> Kho hợp đồng mẫu {{ $templates->count() }}</a>
@endsection
@php
    $companyFields = [
        'company_name' => 'Tên công ty', 'address' => 'Địa chỉ', 'tax_number' => 'Mã số thuế', 'phone' => 'Điện thoại',
        'representative' => 'Người đại diện', 'representative_title' => 'Chức vụ đại diện', 'work_location' => 'Địa điểm làm việc',
        'pay_day' => 'Ngày trả lương hằng tháng', 'working_hours' => 'Thời giờ làm việc mặc định',
    ];
    $canAllBranches = auth()->user()->can('manage-hr-all-branches');
    $editorOld = old('_modal') === 'contract-template-editor' ? [
        'template_id' => old('_editor_template_id') ?: null,
        'name' => (string) old('name', ''),
        'html' => (string) old('content', ''),
        'branch_id' => old('branch_id') ?: null,
        'employment_group' => old('employment_group', 'all'),
        'type_codes' => array_values((array) old('type_codes', [])),
        'team_ids' => array_values((array) old('team_ids', [])),
        'position_ids' => array_values((array) old('position_ids', [])),
        'update_url' => ctype_digit((string) old('_editor_template_id')) ? route('contract-templates.update', ['template' => (int) old('_editor_template_id')]) : null,
    ] : null;
@endphp
@section('content')
@if(request('section') === 'company')
<div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
@foreach($branches as $branch)
@php $company = $companies->get($branch->id); @endphp
<section class="card p-5" id="company-card-{{ $branch->id }}">
    <div class="mb-4 flex items-center justify-between gap-3">
        <h2 class="font-semibold">{{ $branch->name }}</h2>
        <button class="btn-secondary" type="button" onclick="openModal('company-{{ $branch->id }}')">Cập nhật</button>
    </div>
    <dl class="space-y-3 text-sm">
        @foreach($companyFields as $field => $label)
        <div class="grid grid-cols-2 gap-3">
            <dt class="text-slate-500">{{ $label }}</dt>
            <dd class="break-words">@if($field === 'pay_day' && $company?->pay_day) Ngày {{ $company->pay_day }} hằng tháng @else {{ $company?->$field ?: 'Chưa khai báo' }} @endif</dd>
        </div>
        @endforeach
    </dl>
</section>
@endforeach
</div>
@else
<section class="card p-5">
    <div class="mb-5 flex items-center gap-3">
        <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-pcrm-800 text-white"><i class="bi bi-folder2-open text-lg" aria-hidden="true"></i></span>
        <div>
            <h2 class="text-base font-bold">Kho hợp đồng mẫu</h2>
            <p class="mt-1 text-sm text-slate-500">Soạn mẫu như Word: định dạng, bảng, thẻ trường tự điền và đoạn điều kiện. Quản lý theo loại hợp đồng, khối, phòng ban và chức danh.</p>
        </div>
    </div>
    <div class="mb-5 flex flex-wrap gap-2">
        @if($canAllBranches)<button class="btn-secondary" type="button" onclick="openModal('restore-contract-templates')">Khôi phục 5 mẫu gốc</button>@endif
        <button class="btn-secondary" type="button" onclick="ContractEditor.openNew({ upload: true })"><i class="bi bi-upload" aria-hidden="true"></i> Tải lên mẫu (Word / PDF)</button>
        <button class="btn-primary" type="button" onclick="ContractEditor.openNew()">+ Thêm mẫu</button>
    </div>
    <div class="divide-y divide-slate-200 dark:divide-slate-700">
    @forelse($templates as $template)
    @php $writable = $template->branch_id || $canAllBranches; @endphp
    <article class="flex flex-col gap-4 py-5 lg:flex-row lg:items-center lg:justify-between">
        <div class="flex min-w-0 flex-1 items-start gap-3">
            <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-slate-100 text-pcrm-600 dark:bg-slate-700 dark:text-pcrm-300"><i class="bi bi-file-earmark-text text-xl" aria-hidden="true"></i></div>
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <h3 class="font-semibold">{{ $template->name }}</h3>
                    @if($template->source_key)<span class="badge badge-neutral">mẫu gốc</span>@endif
                    <span class="badge badge-neutral">{{ ['office' => 'Khối văn phòng', 'operations' => 'Khối sản xuất, vận hành', 'all' => 'Tất cả khối'][$template->employment_group] ?? $template->employment_group }}</span>
                </div>
                <p class="mt-2 text-xs leading-5 text-slate-500">Áp dụng: {{ collect($template->type_codes)->map(fn ($type) => \App\Models\EmployeeContract::TYPES[$type] ?? $type)->implode(' · ') }}</p>
                <p class="mt-1 text-xs text-slate-500">{{ $template->team_ids ? count($template->team_ids).' phòng ban' : 'Mọi phòng ban' }} · {{ $template->position_ids ? count($template->position_ids).' chức danh' : 'Mọi chức danh' }} · {{ $template->content_format === 'html' ? substr_count($template->content, 'data-field=').' trường ghép' : 'Văn bản thuần, tự chuyển khi mở trình soạn' }}</p>
            </div>
        </div>
        <div class="flex shrink-0 flex-wrap items-center gap-2">
            <button class="btn-secondary" type="button" onclick="ContractTemplatePreview.open({{ $template->id }})">Xem trước</button>
            @if($writable)<button class="btn-primary" type="button" onclick="ContractEditor.open({{ $template->id }})">Sửa nội dung</button>@endif
            <a class="btn-secondary" href="{{ route('contract-templates.download', $template) }}">Mẫu trống</a>
            <form method="POST" action="{{ route('contract-templates.duplicate', $template) }}">@csrf<button class="btn-secondary" type="submit">Nhân bản</button></form>
            @if($writable)<button class="btn-ghost text-red-600" type="button" aria-label="Lưu trữ mẫu {{ $template->name }}" onclick="openModal('archive-template-{{ $template->id }}')"><i class="bi bi-trash" aria-hidden="true"></i></button>@endif
        </div>
    </article>
    @empty
    <p class="py-8 text-center text-slate-500">Chưa có mẫu phù hợp.</p>
    @endforelse
    </div>
    <p class="mt-5 text-xs leading-5 text-slate-500">Mẫu được lưu trên hệ thống. File Word/PDF gốc được giữ riêng. Thông tin công ty được lấy theo chi nhánh của nhân viên khi lập hợp đồng. Trong giai đoạn này, bản Word tải về chỉ gồm chữ (chưa giữ định dạng).</p>
</section>
@endif
@endsection
@push('modals')
@include('hr-contracts.partials.template-editor-modal', ['editorOld' => $editorOld])
@include('hr-contracts.partials.template-preview-modal')
@foreach($templates as $template)
@if($template->branch_id || $canAllBranches)
@include('hr.partials.modal-start', ['modalId' => 'archive-template-'.$template->id, 'modalTitle' => 'Lưu trữ mẫu hợp đồng'])
<form class="pcrm-modal-form" method="POST" action="{{ route('contract-templates.destroy', $template) }}">@csrf @method('DELETE')<div class="pcrm-modal-body" data-modal-body><p>Lưu trữ mẫu {{ $template->name }}? Hợp đồng đã lập giữ nguyên văn bản.</p></div><footer class="pcrm-modal-footer" data-modal-footer><button type="button" class="btn-secondary" onclick="closeModal('archive-template-{{ $template->id }}')">Hủy</button><button class="btn-danger" type="submit">Lưu trữ mẫu</button></footer></form>
@include('hr.partials.modal-end')
@endif
@endforeach
@foreach($branches as $branch)
@php $company = $companies->get($branch->id); $modalId = 'company-'.$branch->id; @endphp
@include('hr.partials.modal-start', ['modalTitle' => 'Thông tin công ty · '.$branch->name])
<form class="pcrm-modal-form" method="POST" action="{{ route('contract-company.update') }}">@csrf @method('PUT')<input type="hidden" name="_modal" value="{{ $modalId }}"><input type="hidden" name="branch_id" value="{{ $branch->id }}">
<div class="pcrm-modal-body grid grid-cols-1 gap-4 sm:grid-cols-2" data-modal-body>
    <div class="sm:col-span-2">@include('hr.partials.errors')</div>
    @foreach($companyFields as $field => $label)
    <div @class(['sm:col-span-2' => in_array($field, ['company_name', 'address', 'working_hours'], true)])>
        <label class="form-label" for="{{ $modalId }}-{{ $field }}">{{ $label }}{{ $field === 'company_name' ? ' *' : '' }}</label>
        <input class="form-input w-full" id="{{ $modalId }}-{{ $field }}" name="{{ $field }}" value="{{ old('_modal') === $modalId ? old($field) : ($company?->$field ?? ($field === 'company_name' ? $branch->name : '')) }}" @if($field === 'pay_day') type="number" min="1" max="31" inputmode="numeric" @else maxlength="{{ ['address' => 1000, 'phone' => 30, 'tax_number' => 100][$field] ?? 255 }}" @endif @if($field === 'working_hours') placeholder="VD: Thứ Hai – Thứ Sáu, 08:00–17:00" @endif @if($field === 'company_name') required @endif>
    </div>
    @endforeach
</div>
<footer class="pcrm-modal-footer" data-modal-footer><button type="button" class="btn-secondary" onclick="closeModal('{{ $modalId }}')">Hủy</button><button class="btn-primary" type="submit">Lưu thông tin</button></footer></form>
@include('hr.partials.modal-end')
@endforeach
@if($canAllBranches)
@include('hr.partials.modal-start', ['modalId' => 'restore-contract-templates', 'modalTitle' => 'Khôi phục mẫu gốc'])
<form class="pcrm-modal-form" method="POST" action="{{ route('contract-templates.restore') }}">@csrf<div class="pcrm-modal-body" data-modal-body><p>Khôi phục nội dung 5 mẫu gốc về bản ban đầu (định dạng mới, đủ Điều 1–7). Mẫu tự tạo, bản sao và hợp đồng đã lập được giữ nguyên.</p></div><footer class="pcrm-modal-footer" data-modal-footer><button type="button" class="btn-secondary" onclick="closeModal('restore-contract-templates')">Hủy</button><button class="btn-primary" type="submit">Khôi phục mẫu gốc</button></footer></form>
@include('hr.partials.modal-end')
@endif
@endpush
@include('hr.partials.modal-script')
@include('hr-contracts.partials.document-print-script')
@push('scripts')
<script type="application/json" id="contract-field-catalog">@json($fieldCatalog)</script>
@foreach(['doc-zoom', 'doc-discard-guard', 'contract-editor-history', 'contract-editor-fields', 'contract-editor-blocks', 'contract-editor-table', 'contract-editor-paste', 'contract-editor', 'contract-template-preview'] as $script)
<script src="{{ asset('js/'.$script.'.js') }}?v={{ filemtime(public_path('js/'.$script.'.js')) }}"></script>
@endforeach
@endpush
