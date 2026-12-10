@extends('layouts.admin')

@section('title', 'Hồ sơ giấy tờ')
@section('page-title', 'Hồ sơ giấy tờ')
@section('breadcrumb', 'Nhân sự')

@section('page-subtitle')
    Ma trận giấy tờ còn thiếu hoặc hết hạn của nhân viên
@endsection

@section('page-actions')
    @if($tab === 'types' && $canManageTypes)
    <button type="button" onclick="openModal('createDocTypeModal')" class="btn-primary">
        <i class="bi bi-plus-lg" aria-hidden="true"></i><span>Thêm loại giấy tờ</span>
    </button>
    @endif
@endsection

@section('content')
    @php
        $tabs = ['matrix' => ['Ma trận', 'bi-grid-3x3-gap'], 'person' => ['Từng người', 'bi-person-check'], 'types' => ['Danh mục', 'bi-list-check']];
        $statusUi = [
            'ok' => ['✓', 'Đã đủ', 'text-emerald-700 bg-emerald-50 dark:bg-emerald-950 dark:text-emerald-300'],
            'missing' => ['✗', 'Thiếu', 'text-red-700 bg-red-50 dark:bg-red-950 dark:text-red-300'],
            'expired' => ['!', 'Hết hạn', 'text-amber-800 bg-amber-50 dark:bg-amber-950 dark:text-amber-300'],
            'not_applicable' => ['–', 'Không áp dụng', 'text-slate-400 bg-transparent'],
            'waived' => ['M', 'Được miễn', 'text-sky-700 bg-sky-50 dark:bg-sky-950 dark:text-sky-300'],
        ];
        $matrixStatusUi = [
            'ok' => ['✓', 'Đã đủ', 'bg-pcrm-100 text-pcrm-700 dark:bg-pcrm-900 dark:text-pcrm-200'],
            'missing' => ['×', 'Thiếu', 'bg-red-100 text-red-700 dark:bg-red-950 dark:text-red-300'],
            'expired' => ['!', 'Hết hạn', 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300'],
            'not_applicable' => ['–', 'Không áp dụng', 'bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-400'],
            'waived' => ['M', 'Được miễn', 'bg-sky-100 text-sky-700 dark:bg-sky-950 dark:text-sky-300'],
        ];
        $tabQuery = fn (string $key) => ['tab' => $key];
    @endphp

    <div class="card mb-5 overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-4 border-b border-slate-100 px-5 py-4 dark:border-slate-700 sm:px-6">
            <div><h2 class="text-base font-bold text-slate-900 dark:text-white">Theo dõi giấy tờ nhân sự</h2><p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Chọn cách xem phù hợp để kiểm tra và quản lý hồ sơ.</p></div>
            <div class="inline-flex flex-wrap gap-1 rounded-xl bg-slate-100 p-1 dark:bg-slate-800" role="tablist" aria-label="Chế độ xem">
                @foreach($tabs as $key => $t)
                    <a href="{{ route('hr-document-matrix.index', $tabQuery($key)) }}" role="tab" aria-selected="{{ $tab === $key ? 'true' : 'false' }}"
                       class="inline-flex h-10 items-center gap-2 rounded-lg px-3 text-sm font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600 {{ $tab === $key ? 'bg-white text-pcrm-700 shadow-sm dark:bg-slate-700 dark:text-white' : 'text-slate-500 hover:text-pcrm-700 dark:text-slate-300 dark:hover:text-white' }}">
                        <i class="bi {{ $t[1] }}" aria-hidden="true"></i>{{ $t[0] }}
                    </a>
                @endforeach
            </div>
        </div>
            @if($tab === 'matrix')
            <form method="GET" action="{{ route('hr-document-matrix.index') }}" class="flex flex-wrap items-end gap-3 bg-slate-50/60 px-5 py-5 dark:bg-slate-800/30 sm:px-6">
                <input type="hidden" name="tab" value="matrix">
                <div class="min-w-40 flex-1"><label for="dmBranch" class="mb-1.5 block text-xs font-semibold text-slate-500 dark:text-slate-400">Chi nhánh</label>
                    <select id="dmBranch" name="branch_id" class="form-input h-10 w-full text-sm" onchange="document.getElementById('dmTeam').value = ''; this.form.submit()"><option value="">Tất cả chi nhánh</option>@foreach($branchOptions as $b)<option value="{{ $b->id }}" @selected($branchId === $b->id)>{{ $b->name }}</option>@endforeach</select></div>
                <div class="min-w-40 flex-1"><label for="dmTeam" class="mb-1.5 block text-xs font-semibold text-slate-500 dark:text-slate-400">Phòng ban</label>
                    <select id="dmTeam" name="team_id" class="form-input h-10 w-full text-sm" onchange="this.form.submit()"><option value="">Tất cả phòng ban</option>@foreach($teamOptions as $tm)<option value="{{ $tm->id }}" @selected($teamId === $tm->id)>{{ $tm->name }}</option>@endforeach</select></div>
                <div class="min-w-44 flex-1"><label for="dmSearch" class="mb-1.5 block text-xs font-semibold text-slate-500 dark:text-slate-400">Tìm nhân viên</label>
                    <input id="dmSearch" name="search" value="{{ $search }}" maxlength="100" placeholder="Tên hoặc mã nhân viên" class="form-input h-10 w-full text-sm"></div>
                <label class="flex min-h-10 cursor-pointer items-center gap-2 rounded-lg px-2 text-sm font-medium text-slate-600 dark:text-slate-300"><input type="checkbox" name="only_missing" value="1" @checked($onlyMissing) onchange="this.form.submit()" class="rounded border-slate-300">Chỉ người còn thiếu</label>
                <button class="btn-primary h-10" type="submit"><i class="bi bi-search" aria-hidden="true"></i> Tìm kiếm</button>
                @if($branchId || $teamId || $search !== '' || $onlyMissing)<a href="{{ route('hr-document-matrix.index') }}" class="btn-ghost h-10">Xóa lọc</a>@endif
            </form>
            @endif
    </div>

    @if($tab === 'matrix')
        <div class="mb-5 grid grid-cols-1 gap-3 sm:grid-cols-3" aria-label="Tổng quan hồ sơ theo bộ lọc">
            <div class="rounded-2xl bg-emerald-800 p-5 text-white"><div class="flex items-center justify-between"><p class="text-sm font-semibold">Đủ hồ sơ</p><span class="flex h-10 w-10 items-center justify-center rounded-xl bg-white/15 text-white"><i class="bi bi-patch-check" aria-hidden="true"></i></span></div><p class="mt-2 text-3xl font-bold tabular-nums">{{ $summary['complete'] }}<span class="text-base font-medium text-white/80"> / {{ $summary['total'] }}</span></p><p class="mt-1 text-xs text-white/85">Nhân sự có đủ giấy tờ bắt buộc</p></div>
            <div class="rounded-2xl bg-rose-800 p-5 text-white"><div class="flex items-center justify-between"><p class="text-sm font-semibold">Cần bổ sung</p><span class="flex h-10 w-10 items-center justify-center rounded-xl bg-white/15 text-white"><i class="bi bi-exclamation-circle" aria-hidden="true"></i></span></div><p class="mt-2 text-3xl font-bold tabular-nums">{{ $summary['total'] - $summary['complete'] }}</p><p class="mt-1 text-xs text-white/85">Nhân sự còn thiếu hoặc hết hạn</p></div>
            <div class="rounded-2xl bg-pcrm-800 p-5 text-white"><div class="flex items-center justify-between"><p class="text-sm font-semibold">Loại giấy tờ</p><span class="flex h-10 w-10 items-center justify-center rounded-xl bg-white/15 text-white"><i class="bi bi-files" aria-hidden="true"></i></span></div><p class="mt-2 text-3xl font-bold tabular-nums">{{ $types->count() }}</p><p class="mt-1 text-xs text-white/85">Loại giấy tờ đang theo dõi</p></div>
        </div>

        <section class="card overflow-hidden" aria-label="Ma trận giấy tờ">
            <div class="flex flex-wrap items-start justify-between gap-4 px-5 pb-4 pt-5 sm:px-6">
                <div><h2 class="text-base font-bold text-slate-900 dark:text-white">Ma trận hồ sơ</h2><p class="mt-1 text-xs leading-relaxed text-slate-500 dark:text-slate-400">Chọn tên để xem hồ sơ · Nhấn dấu tick để tải giấy tờ còn hiệu lực khi có quyền</p></div>
                <a href="{{ route('hr-document-matrix.index', ['tab' => 'types']) }}" class="btn-secondary btn-sm"><i class="bi bi-list-check" aria-hidden="true"></i> Danh mục giấy tờ ({{ $types->count() }})</a>
            </div>
            <div class="flex flex-wrap gap-x-4 gap-y-2 px-5 pb-4 text-xs text-slate-600 dark:text-slate-300 sm:px-6" aria-label="Chú thích">
                @foreach($matrixStatusUi as $ui)<span class="inline-flex items-center gap-1.5"><span class="inline-flex h-6 w-6 items-center justify-center rounded-md font-bold {{ $ui[2] }}">{{ $ui[0] }}</span>{{ $ui[1] }}</span>@endforeach
            </div>
            <div class="divide-y divide-slate-100 dark:divide-slate-700 md:hidden">
                @forelse($employees as $e)
                    @php($row = $rows[$e->id])
                    <article class="space-y-3 px-5 py-4">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <a class="font-semibold text-pcrm-700 hover:underline dark:text-pcrm-300" href="{{ route('hr-document-matrix.index', ['tab' => 'person', 'employee_id' => $e->id]) }}">{{ $e->name }}</a>
                                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ $e->code }} · {{ $e->team?->name ?? $e->branch?->name }}</p>
                            </div>
                            <span class="shrink-0 rounded-lg bg-slate-100 px-2.5 py-1 text-xs font-semibold tabular-nums text-slate-700 dark:bg-slate-800 dark:text-slate-200">{{ $row['percent'] }}% hoàn thiện</span>
                        </div>
                        <div class="h-1.5 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-700" role="progressbar" aria-valuenow="{{ $row['percent'] }}" aria-valuemin="0" aria-valuemax="100" aria-label="Hoàn thiện {{ $e->name }}"><div class="h-full rounded-full {{ $row['percent'] === 100 ? 'bg-pcrm-600' : 'bg-amber-700' }}" style="width: {{ $row['percent'] }}%"></div></div>
                        @if($row['missing_names'])<p class="text-xs leading-relaxed text-red-700 dark:text-red-400">Thiếu: {{ implode(', ', $row['missing_names']) }}</p>@endif
                        <div class="flex flex-wrap gap-2">
                            @foreach($types as $type)
                                @php($ui = $matrixStatusUi[$row['cells'][$type->id] ?? 'not_applicable'])
                                @php($file = ($row['cells'][$type->id] ?? null) === 'ok' ? $validFiles->get($e->id)?->get($type->id) : null)
                                @if($file)
                                    <a href="{{ route('hr-files.download', $file) }}" class="inline-flex items-center gap-1.5 rounded-md px-2 py-1 text-xs font-medium underline underline-offset-2 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-pcrm-600 {{ $ui[2] }}" aria-label="Tải {{ $type->name }} của {{ $e->name }}" title="Tệp: {{ $file->file_name }}&#10;Cập nhật: {{ ($file->updated_at ?? $file->created_at)?->format('d/m/Y H:i') ?? 'Không rõ' }}"><span aria-hidden="true" class="font-bold">{{ $ui[0] }}</span>{{ $type->name }}</a>
                                @else
                                    <span class="inline-flex items-center gap-1.5 rounded-md px-2 py-1 text-xs font-medium {{ $ui[2] }}"><span aria-hidden="true" class="font-bold">{{ $ui[0] }}</span>{{ $type->name }} <span class="sr-only">: {{ $ui[1] }}</span></span>
                                @endif
                            @endforeach
                        </div>
                        @if($access->sensitive(auth()->user(), $e))<a class="inline-flex items-center gap-1 text-xs font-semibold text-pcrm-700 hover:underline dark:text-pcrm-300" href="{{ route('employees.show', ['employee' => $e, 'tab' => 'files']) }}"><i class="bi bi-folder2-open" aria-hidden="true"></i> Mở kho file</a>@endif
                    </article>
                @empty
                    <x-empty-state mascot title="Không tìm thấy nhân viên phù hợp" hint="Thử thay đổi từ khóa hoặc bộ lọc." />
                @endforelse
            </div>
            <div class="hidden overflow-x-auto px-5 pb-2 md:block sm:px-6">
                <table class="w-full min-w-max border-separate border-spacing-0 text-left text-sm">
                    <thead>
                        <tr class="bg-pcrm-50 text-pcrm-800 dark:bg-slate-800 dark:text-pcrm-200">
                            <x-th-sort column="name" label="Nhân sự" scope="col" class="sticky left-0 z-10 min-w-48 rounded-tl-xl border-b border-pcrm-200 bg-pcrm-50 dark:border-slate-700 dark:bg-slate-800" />
                            @foreach($types as $type)
                                <th scope="col" class="min-w-24 max-w-36 border-b border-pcrm-200 px-3 py-3 text-center text-xs font-bold leading-snug dark:border-slate-700" title="{{ $type->name }}">{{ $type->name }}@unless($type->is_required)<span class="mt-1 block text-[10px] font-normal text-slate-500 dark:text-slate-400">Không bắt buộc</span>@endunless</th>
                            @endforeach
                            <th scope="col" class="min-w-32 border-b border-pcrm-200 px-3 py-3 text-xs font-bold dark:border-slate-700">Đủ hồ sơ</th>
                            <th scope="col" class="rounded-tr-xl border-b border-pcrm-200 px-3 py-3 text-xs font-bold dark:border-slate-700">Kho</th>
                        </tr>
                    </thead>
                    <tbody>
                    @forelse($employees as $e)
                        @php($row = $rows[$e->id])
                        <tr class="group hover:bg-pcrm-50/60 dark:hover:bg-slate-800/60">
                            <td class="sticky left-0 z-10 border-b border-slate-100 bg-white px-3 py-3 group-hover:bg-pcrm-50 dark:border-slate-700 dark:bg-slate-900 dark:group-hover:bg-slate-800">
                                <a class="font-semibold text-slate-900 underline decoration-pcrm-300 underline-offset-2 hover:text-pcrm-700 dark:text-white dark:hover:text-pcrm-300" href="{{ route('hr-document-matrix.index', ['tab' => 'person', 'employee_id' => $e->id]) }}">{{ $e->name }}</a>
                                <span class="mt-0.5 block text-xs text-slate-500 dark:text-slate-400">{{ $e->code }} · {{ $e->team?->name ?? $e->branch?->name }}</span>
                            </td>
                            @foreach($types as $type)
                                @php($ui = $matrixStatusUi[$row['cells'][$type->id] ?? 'not_applicable'])
                                @php($file = ($row['cells'][$type->id] ?? null) === 'ok' ? $validFiles->get($e->id)?->get($type->id) : null)
                                <td class="border-b border-slate-100 px-3 py-3 text-center dark:border-slate-700">
                                    @if($file)
                                        <a href="{{ route('hr-files.download', $file) }}" class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-base font-bold transition hover:ring-2 hover:ring-pcrm-500 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-pcrm-600 {{ $ui[2] }}" aria-label="Tải {{ $type->name }} của {{ $e->name }}: {{ $file->file_name }}, cập nhật {{ ($file->updated_at ?? $file->created_at)?->format('d/m/Y H:i') ?? 'không rõ' }}" title="Tệp: {{ $file->file_name }}&#10;Cập nhật: {{ ($file->updated_at ?? $file->created_at)?->format('d/m/Y H:i') ?? 'Không rõ' }}">{{ $ui[0] }}</a>
                                    @else
                                        <span class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-base font-bold {{ $ui[2] }}" role="img" aria-label="{{ $type->name }}: {{ $ui[1] }}" title="{{ $ui[1] }}">{{ $ui[0] }}</span>
                                    @endif
                                </td>
                            @endforeach
                            <td class="border-b border-slate-100 px-3 py-3 dark:border-slate-700">
                                <div class="h-1.5 w-20 overflow-hidden rounded-full bg-slate-200 dark:bg-slate-700" role="progressbar" aria-valuenow="{{ $row['percent'] }}" aria-valuemin="0" aria-valuemax="100" aria-label="Hoàn thiện {{ $e->name }}"><div class="h-full rounded-full {{ $row['percent'] === 100 ? 'bg-pcrm-600' : 'bg-amber-700' }}" style="width: {{ $row['percent'] }}%"></div></div>
                                <span class="mt-1 block text-xs text-slate-600 dark:text-slate-300" @if($row['missing_names']) title="{{ implode(', ', $row['missing_names']) }}" @endif>{{ $row['missing_names'] ? 'Thiếu '.count($row['missing_names']) : 'Đủ' }} · {{ $row['percent'] }}%</span>
                            </td>
                            <td class="border-b border-slate-100 px-3 py-3 dark:border-slate-700">
                                @if($access->sensitive(auth()->user(), $e))<a class="inline-flex h-8 items-center gap-1.5 rounded-lg border border-pcrm-200 px-2.5 text-xs font-semibold text-pcrm-700 hover:bg-pcrm-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-pcrm-600 dark:border-slate-600 dark:text-pcrm-300 dark:hover:bg-slate-800" href="{{ route('employees.show', ['employee' => $e, 'tab' => 'files']) }}" aria-label="Mở kho hồ sơ của {{ $e->name }}"><i class="bi bi-folder2" aria-hidden="true"></i><span>Mở</span></a>@else<span class="text-slate-400" aria-label="Không có quyền xem kho hồ sơ">–</span>@endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="{{ $types->count() + 3 }}"><x-empty-state mascot title="Không tìm thấy nhân viên phù hợp" hint="Thử thay đổi từ khóa hoặc bộ lọc." /></td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            @if($employees->hasPages())<div class="card-footer">{{ $employees->links() }}</div>@endif
        </section>
    @elseif($tab === 'person')
        @include('hr-document-matrix.partials.person')
    @else
        <section class="card overflow-hidden" aria-label="Danh mục loại giấy tờ">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-5 dark:border-slate-700 sm:px-6"><div><h2 class="text-base font-bold text-slate-900 dark:text-white">Danh mục giấy tờ</h2><p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Quản lý yêu cầu giấy tờ theo phạm vi áp dụng.</p></div><span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-600 dark:bg-slate-800 dark:text-slate-300">{{ $allTypes->count() }} loại giấy tờ</span></div>
            <div class="overflow-x-auto"><table class="table-base"><thead><tr><th class="table-th" scope="col">Mã</th><th class="table-th" scope="col">Tên</th><th class="table-th" scope="col">Phạm vi</th><th class="table-th" scope="col">Thuộc tính</th><th class="table-th" scope="col">Thứ tự</th><th class="table-th" scope="col"><span class="sr-only">Thao tác</span></th></tr></thead><tbody>
            @forelse($allTypes as $t)
                @php($rule = $t->applies_to ?? [])
                <tr class="table-tr-hover">
                    <td class="table-td font-mono text-xs">{{ $t->code }}</td>
                    <td class="table-td font-semibold text-slate-900 dark:text-white">{{ $t->name }}@if($t->description)<span class="block text-xs text-slate-500">{{ $t->description }}</span>@endif</td>
                    <td class="table-td text-xs text-slate-600 dark:text-slate-300">{{ $t->branch?->name ?? 'Mọi chi nhánh' }}@if(! empty($rule['employment_types'])) · {{ implode(', ', $rule['employment_types']) }}@endif @if(isset($rule['is_office']) && $rule['is_office'] !== null) · {{ $rule['is_office'] ? 'Văn phòng' : 'Ngoài văn phòng' }}@endif @if(! empty($rule['position_ids'])) · {{ count($rule['position_ids']) }} chức danh @endif</td>
                    <td class="table-td text-xs">{{ $t->is_required ? 'Bắt buộc' : 'Tuỳ chọn' }}@if($t->has_expiry) · Có hạn @endif · {{ $t->is_active ? 'Đang dùng' : 'Tắt' }}</td>
                    <td class="table-td">{{ $t->sort_order }}</td>
                    <td class="table-td whitespace-nowrap">
                        @if($canManageTypes)
                        <button type="button" class="btn-ghost text-sm" data-action="{{ route('hr-document-types.update', $t) }}"
                                data-type="{{ json_encode(['id' => $t->id, 'code' => $t->code, 'name' => $t->name, 'description' => $t->description, 'branch_id' => $t->branch_id, 'sort_order' => $t->sort_order, 'is_required' => $t->is_required, 'has_expiry' => $t->has_expiry, 'is_active' => $t->is_active, 'employment_types' => $rule['employment_types'] ?? [], 'is_office' => $rule['is_office'] ?? null, 'position_ids' => array_map('intval', $rule['position_ids'] ?? [])], JSON_UNESCAPED_UNICODE) }}"
                                onclick="openEditDocTypeModal(this)">Sửa</button>
                        <button type="button" class="btn-ghost text-sm text-red-600" onclick="openDeleteDocTypeModal(@js(route('hr-document-types.destroy', $t)), @js($t->name))">Xoá</button>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="table-td py-8 text-center text-slate-500">Chưa có loại giấy tờ nào.</td></tr>
            @endforelse
            </tbody></table></div>
        </section>
    @endif
@endsection

@push('modals')
@if($tab === 'types' && $canManageTypes)
    @include('hr-document-matrix.partials.type-create-modal')
    @include('hr-document-matrix.partials.type-edit-modal')
    @include('hr-document-matrix.partials.type-delete-modal')
@endif
@if($tab === 'person' && $employee && auth()->user()->can('edit-hr-profiles'))
    @include('hr-document-matrix.partials.waiver-modal')
@endif
@endpush
@include('hr.partials.modal-script')
