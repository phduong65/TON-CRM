@extends('layouts.admin')

@section('title', 'Thiết lập bảo hiểm')
@section('page-title', 'Thiết lập bảo hiểm')
@section('page-subtitle', 'Thông tin đơn vị tham gia BHXH và tham số bảo hiểm theo luật')
@section('breadcrumb', 'Nhân sự / Bảo hiểm xã hội / Thiết lập')

@section('page-actions')
<a class="btn-secondary" href="{{ route('insurance.index', array_filter(['branch' => $branchId])) }}"><i class="bi bi-arrow-left" aria-hidden="true"></i> Danh sách đóng</a>
@if($manages(null, 'edit-payroll-settings') || $manages(null, 'edit-insurance-settings') || $branches->contains(fn ($b) => $manages($b->id, 'edit-insurance-settings')))
<button type="button" class="btn-primary" onclick="openCreatePayrollParameter(null, @js($branchId))"><i class="bi bi-plus-lg" aria-hidden="true"></i> Tạo phiên bản tham số</button>
@endif
@endsection

@section('content')
@include('payroll.partials.unverified-banner')

<form method="GET" action="{{ route('insurance.settings.index') }}" class="card mb-4 flex flex-wrap items-end gap-3 p-4">
    <div class="min-w-48"><label for="is-branch" class="form-label">Chi nhánh</label>
        <select class="form-input" id="is-branch" name="branch"><option value="">Toàn hệ thống</option>@foreach($branches as $b)<option value="{{ $b->id }}" @selected($branchId === $b->id)>{{ $b->name }}</option>@endforeach</select></div>
    <div><label for="is-date" class="form-label">Xem giá trị có hiệu lực tại ngày</label><input type="date" class="form-input" id="is-date" name="date" value="{{ $date }}"></div>
    <button class="btn-secondary" type="submit"><i class="bi bi-funnel" aria-hidden="true"></i> Xem</button>
</form>

<section class="card mb-4 overflow-hidden" aria-labelledby="unit-heading">
    <h2 id="unit-heading" class="border-b border-slate-200 px-5 py-3 text-sm font-bold dark:border-slate-700">Đơn vị tham gia BHXH theo chi nhánh</h2>
    <div class="overflow-x-auto">
        <table class="w-full min-w-[760px] text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase text-slate-500 dark:bg-slate-900"><tr><th class="px-4 py-2">Chi nhánh</th><th class="px-4 py-2">Mã đơn vị</th><th class="px-4 py-2">Cơ quan BHXH</th><th class="px-4 py-2">Chi trả thay BHXH</th><th class="px-4 py-2">Ngày hạn nộp</th><th class="px-4 py-2"><span class="sr-only">Thao tác</span></th></tr></thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
            @forelse($branches as $b)
                @php($u = $units->get($b->id))
                <tr>
                    <td class="px-4 py-2 font-medium">{{ $b->name }}</td>
                    <td class="px-4 py-2">{{ $u?->unit_code ?: '—' }}</td>
                    <td class="px-4 py-2">{{ $u?->agency_name ?: '—' }}</td>
                    <td class="px-4 py-2">{{ \App\Models\InsuranceUnitSetting::PAY_IN_LIEU_MODES[$u?->pay_in_lieu_mode ?? 'none'] ?? '—' }}<p class="text-xs text-slate-500">Giai đoạn này chỉ lưu cấu hình, chưa tự cộng vào lương.</p></td>
                    <td class="px-4 py-2 tabular-nums">{{ $u?->payment_due_day ?: '—' }}</td>
                    <td class="whitespace-nowrap px-4 py-2 text-right">
                        @if($canEditUnit($b->id))
                        <button type="button" class="btn-ghost" aria-label="Sửa thông tin đơn vị của {{ $b->name }}" data-unit="{{ json_encode(['id' => $b->id, 'name' => $b->name, 'unit_code' => $u?->unit_code, 'agency_name' => $u?->agency_name,
                            'pay_in_lieu_mode' => $u?->pay_in_lieu_mode ?? 'none', 'payment_due_day' => $u?->payment_due_day, 'note' => $u?->note], JSON_UNESCAPED_UNICODE) }}"
                            data-action="{{ route('insurance.settings.update', $b) }}" onclick="openEditInsuranceUnit(this)"><i class="bi bi-pencil" aria-hidden="true"></i></button>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="px-4 py-8 text-center text-slate-500">Không có chi nhánh nào trong phạm vi của bạn.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</section>

<h2 class="mb-2 text-sm font-bold">Tham số bảo hiểm theo luật</h2>
<p class="mb-3 text-xs text-slate-500">Tham số do kế toán/pháp chế nhập kèm căn cứ pháp lý; sửa hoặc tạo phiên bản mới ngay tại đây. Việc xác nhận tham số thực hiện ở trang Thiết lập tính lương.</p>
@include('payroll-settings.partials.parameters-table')

@include('insurance.partials.unit-modal')
@include('payroll-settings.partials.parameter-create-modal')
@include('payroll-settings.partials.parameter-edit-modal')
@include('payroll-settings.partials.parameter-verify-modal')
@include('payroll-settings.partials.parameter-delete-modal')
@include('payroll-settings.partials.script')
@include('hr.partials.modal-script')
@endsection
