<div class="grid gap-4 lg:grid-cols-[17rem_minmax(0,1fr)]">
    <aside class="card self-start overflow-hidden lg:sticky lg:top-4" aria-label="Danh sách nhân sự">
        <div class="border-b border-slate-100 px-4 pb-4 pt-5 dark:border-slate-700"><div class="flex items-center justify-between gap-3"><div><h2 class="text-sm font-bold text-slate-900 dark:text-white">Nhân sự</h2><p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Chọn người để xem hồ sơ</p></div><span class="rounded-lg bg-pcrm-50 px-2.5 py-1 text-xs font-semibold tabular-nums text-pcrm-700 dark:bg-slate-800 dark:text-pcrm-200">{{ $people->count() }}</span></div></div>
        <div class="p-3">
        <form method="GET" action="{{ route('hr-document-matrix.index') }}" class="mb-3">
            <input type="hidden" name="tab" value="person">
            @if($employee)<input type="hidden" name="employee_id" value="{{ $employee->id }}">@endif
            <label for="person-search" class="sr-only">Tìm tên hoặc mã nhân viên</label>
            <div class="flex gap-2"><input id="person-search" name="search" value="{{ $search }}" maxlength="100" placeholder="Tìm tên, mã nhân viên" class="form-input min-w-0 flex-1"><button type="submit" class="btn-secondary" aria-label="Tìm nhân viên"><i class="bi bi-search" aria-hidden="true"></i></button></div>
        </form>
        <div class="max-h-72 space-y-1 overflow-y-auto lg:max-h-[70vh]">
            @forelse($people as $person)
                <a href="{{ route('hr-document-matrix.index', array_filter(['tab' => 'person', 'employee_id' => $person->id, 'search' => $search])) }}" @if($employee?->id === $person->id) aria-current="page" @endif class="flex items-center gap-3 rounded-xl px-2.5 py-2 text-sm transition {{ $employee?->id === $person->id ? 'bg-pcrm-50 text-pcrm-800 ring-1 ring-inset ring-pcrm-200 dark:bg-pcrm-950 dark:text-pcrm-200 dark:ring-pcrm-700' : 'text-slate-700 hover:bg-slate-50 dark:text-slate-200 dark:hover:bg-slate-800' }}">
                    <x-employee-avatar :employee="$person" size="h-9 w-9" fallback="bg-pcrm-100 text-pcrm-700 dark:bg-pcrm-900 dark:text-pcrm-200" />
                    <span class="min-w-0 flex-1"><span class="block truncate font-semibold">{{ $person->name }}</span><span class="block truncate text-xs text-slate-500 dark:text-slate-400">{{ $person->code }} · {{ $person->branch?->name ?? 'Chưa có chi nhánh' }}</span></span>
                    @if($employee?->id === $person->id)<i class="bi bi-check-lg" aria-hidden="true"></i>@endif
                </a>
            @empty
                <p class="px-2 py-4 text-sm text-slate-500">Không tìm thấy nhân viên phù hợp.</p>
            @endforelse
        </div>
        </div>
    </aside>

    <div class="min-w-0 space-y-4">
        @if($employee)
            @php
                $canProfile = auth()->user()->canAny(['view-employees', 'view-hr-profiles']);
                $canFiles = $canSensitive && $canProfile;
                $profile = $canProfile ? $employee->hrProfile : null;
                $missingCount = collect($checklist['rows'])->filter(fn ($row) => $row['type']->is_required && in_array($row['status'], ['missing', 'expired'], true))->count();
            @endphp
            <section class="card overflow-hidden p-5 sm:p-6" aria-label="Thông tin nhân viên">
                <div class="flex flex-wrap items-start justify-between gap-4">
                    <div class="flex min-w-0 items-center gap-4">
                        <x-employee-avatar :employee="$employee" size="h-16 w-16" text="text-xl" fallback="bg-pcrm-100 text-pcrm-700 dark:bg-pcrm-900 dark:text-pcrm-200" />
                        <div class="min-w-0"><div class="flex flex-wrap items-center gap-2"><h2 class="text-xl font-bold text-slate-900 dark:text-white">{{ $employee->name }}</h2><span class="rounded-md bg-pcrm-50 px-2 py-1 text-xs font-semibold text-pcrm-700 dark:bg-pcrm-950 dark:text-pcrm-200">Đang làm việc</span></div>
                            <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">{{ $employee->code }} · {{ $employee->position?->name ?? 'Chưa có chức danh' }} · {{ $employee->team?->name ?? 'Chưa có phòng ban' }} · {{ $employee->branch?->name ?? 'Chưa có chi nhánh' }}</p>
                            @if($canProfile)<p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Vào làm {{ $employee->joined_at?->format('d/m/Y') ?? 'Chưa cập nhật' }} @if($employee->phone) · {{ $employee->phone }} @endif @if($employee->email) · {{ $employee->email }} @endif</p>@endif
                        </div>
                    </div>
                    @if($canProfile)<a href="{{ route('employees.show', $employee) }}" class="btn-secondary btn-sm"><i class="bi bi-person-vcard" aria-hidden="true"></i> Hồ sơ đầy đủ</a>@endif
                </div>
                <div class="mt-4 flex flex-wrap items-center gap-3 border-t border-slate-100 pt-3 text-xs dark:border-slate-700">
                    <div class="h-1.5 w-28 overflow-hidden rounded-full bg-slate-200 dark:bg-slate-700" role="progressbar" aria-valuenow="{{ $checklist['percent'] }}" aria-valuemin="0" aria-valuemax="100" aria-label="Hoàn thiện hồ sơ {{ $employee->name }}"><div class="h-full rounded-full {{ $missingCount ? 'bg-amber-600' : 'bg-pcrm-600' }}" style="width: {{ $checklist['percent'] }}%"></div></div>
                    <strong class="tabular-nums text-slate-900 dark:text-white">{{ $checklist['ok'] }}/{{ $checklist['applicable'] }}</strong>
                    <span class="text-slate-500 dark:text-slate-400">{{ $missingCount ? 'Cần bổ sung '.$missingCount.' giấy tờ' : 'Hồ sơ đủ' }}</span>
                </div>
            </section>

            <div class="grid gap-4 xl:grid-cols-2">
                <section class="card overflow-hidden p-5 sm:p-6" aria-label="Giấy tờ">
                    <div class="mb-4 flex items-start justify-between gap-3"><div class="flex items-start gap-3"><span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-pcrm-50 text-pcrm-700 dark:bg-slate-800 dark:text-pcrm-200"><i class="bi bi-file-earmark-text" aria-hidden="true"></i></span><div><h2 class="font-bold text-slate-900 dark:text-white">Giấy tờ</h2><p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Theo dõi trạng thái và tệp của từng loại giấy tờ.</p></div></div><a href="{{ route('hr-document-matrix.index', ['tab' => 'types']) }}" class="btn-secondary btn-sm">Danh mục</a></div>
                    <div class="divide-y divide-slate-100 dark:divide-slate-700">
                        @forelse($checklist['rows'] as $r)
                            @php($ui = $matrixStatusUi[$r['status']])
                            @php($validFile = $r['status'] === 'ok' && $canSensitive && auth()->user()->can('view-hr-profiles') ? $r['files']->first(fn ($file) => $file->expires_on === null || $file->expires_on->gte(today())) : null)
                            <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 py-3.5 text-sm"><div class="min-w-0"><p class="font-medium text-slate-800 dark:text-slate-100">{{ $r['type']->name }} @unless($r['type']->is_required)<span class="text-xs font-normal text-slate-400">(không bắt buộc)</span>@endunless</p>@if($r['waiver'])<p class="mt-1 text-xs text-slate-500">{{ $r['waiver']->reason }}</p>@endif</div><div class="flex flex-wrap items-center gap-2">
                                @if($canSensitive && auth()->user()->can('view-hr-profiles'))@foreach($r['files'] as $file)<a href="{{ route('hr-files.download', $file) }}" class="text-xs font-medium text-pcrm-700 underline dark:text-pcrm-300">{{ $file->label }}@if($file->expires_on) · {{ $file->expires_on->format('d/m/Y') }}@endif</a>@endforeach @elseif($r['files']->isNotEmpty())<span class="text-xs text-slate-500">{{ $r['files']->count() }} tệp</span>@endif
                                @if($validFile)<a href="{{ route('hr-files.download', $validFile) }}" class="rounded-lg px-2.5 py-1.5 text-xs font-semibold {{ $ui[2] }}" aria-label="Tải {{ $r['type']->name }}">{{ $ui[0] }} {{ $ui[1] }}</a>@else<span class="rounded-lg px-2.5 py-1.5 text-xs font-semibold {{ $ui[2] }}">{{ $ui[0] }} {{ $ui[1] }}</span>@endif
                                @can('edit-hr-profiles') @if($r['status'] === 'waived' && $r['waiver'])<form method="POST" action="{{ route('hr-document-waivers.destroy', $r['waiver']) }}">@csrf @method('DELETE')<button class="btn-ghost btn-sm" type="submit">Bỏ miễn</button></form>@elseif(in_array($r['status'], ['missing', 'expired'], true))<button type="button" class="btn-ghost btn-sm" onclick="openWaiverModal({{ $r['type']->id }})">Miễn</button>@endif @endcan
                            </div></div>
                        @empty<p class="py-4 text-sm text-slate-500">Chưa có loại giấy tờ đang theo dõi.</p>@endforelse
                    </div>
                </section>
                @if($canProfile)
                <section class="card p-5 sm:p-6"><div class="mb-4 flex items-start justify-between gap-3"><div class="flex items-start gap-3"><span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-pcrm-50 text-pcrm-700 dark:bg-slate-800 dark:text-pcrm-200"><i class="bi bi-person-vcard" aria-hidden="true"></i></span><div><h2 class="font-bold text-slate-900 dark:text-white">Thông tin cơ bản</h2><p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Thông tin cá nhân và công việc của nhân viên.</p></div></div><a href="{{ route('employees.show', $employee) }}" class="btn-secondary btn-sm">Chi tiết</a></div>
                    <dl class="divide-y divide-slate-100 rounded-xl bg-slate-50 px-4 text-sm dark:divide-slate-700 dark:bg-slate-800/50">
                        @foreach(['Giới tính' => ['male' => 'Nam', 'female' => 'Nữ', 'other' => 'Khác'][$profile?->gender ?? ''] ?? null, 'Ngày sinh' => $profile?->date_of_birth?->format('d/m/Y'), 'Dân tộc' => $profile?->ethnicity, 'Quê quán' => $profile?->hometown, 'Địa chỉ' => $profile?->address, 'Trình độ' => $profile?->education_level, 'Chức danh' => $employee->position?->name, 'Phòng ban' => $employee->team?->name] as $label => $value)
                            <div class="grid grid-cols-2 gap-3 py-3"><dt class="text-slate-500 dark:text-slate-400">{{ $label }}</dt><dd class="break-words font-medium text-slate-800 dark:text-slate-100">{{ $value ?: 'Chưa cập nhật' }}</dd></div>
                        @endforeach
                    </dl>
                </section>
                @endif
            </div>

            @if($canFiles || auth()->user()->can('view-employee-contracts'))
            <section class="card p-5 sm:p-6"><h2 class="font-bold">Kho lưu trữ</h2><p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Truy cập tệp hồ sơ và hợp đồng theo quyền của bạn.</p><div class="mt-4 grid gap-3 sm:grid-cols-2">
                @if($canFiles)<a href="{{ route('employees.show', ['employee' => $employee, 'tab' => 'files']) }}" class="flex items-center gap-3 rounded-xl border border-pcrm-100 bg-pcrm-50/60 p-4 text-pcrm-800 transition hover:border-pcrm-300 hover:bg-pcrm-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-pcrm-600 dark:border-slate-700 dark:bg-slate-800 dark:text-pcrm-200"><i class="bi bi-folder2-open text-xl" aria-hidden="true"></i><span class="font-semibold">Hồ sơ giấy tờ</span></a>@endif
                @can('view-employee-contracts') @if($canProfile)<a href="{{ route('employees.show', ['employee' => $employee, 'tab' => 'contracts']) }}" class="flex items-center gap-3 rounded-xl border border-pcrm-100 bg-pcrm-50/60 p-4 text-pcrm-800 transition hover:border-pcrm-300 hover:bg-pcrm-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-pcrm-600 dark:border-slate-700 dark:bg-slate-800 dark:text-pcrm-200"><i class="bi bi-folder2-open text-xl" aria-hidden="true"></i><span class="font-semibold">Hợp đồng</span></a>@endif @endcan
            </div></section>
            @endif
            @can('view-assets')
            <section class="card p-5 sm:p-6"><div class="flex flex-wrap items-center justify-between gap-3"><div><h2 class="font-bold">Thiết bị, tài sản đang sử dụng</h2><p class="mt-1 text-xs text-slate-500">{{ $employee->openAssetAssignments->count() }} tài sản đang bàn giao</p></div><a href="{{ route('assets.index', ['tab' => 'holders', 'employee_id' => $employee->id]) }}" class="btn-secondary btn-sm">Xem tài sản</a></div><ul class="mt-4 divide-y divide-slate-100 text-sm dark:divide-slate-700">@forelse($employee->openAssetAssignments as $assignment)<li class="flex justify-between gap-3 py-3"><span>{{ $assignment->asset?->name ?? 'Tài sản không còn tồn tại' }}</span><span class="text-xs text-slate-500">Từ {{ $assignment->assigned_on?->format('d/m/Y') ?? '—' }}</span></li>@empty<li class="py-3 text-slate-500">Chưa có tài sản đang bàn giao.</li>@endforelse</ul></section>
            @endcan
            @if($canProfile)
            <section class="card p-5 sm:p-6"><h2 class="font-bold">Quá trình công tác</h2><p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Các thay đổi công việc đã ghi nhận.</p><ol class="mt-5 space-y-4 border-l-2 border-pcrm-100 pl-4 text-sm dark:border-slate-700">@forelse($employee->assignments->sortByDesc('effective_from') as $assignment)<li><p class="font-semibold">{{ $assignment->position?->name ?? 'Chưa có chức danh' }} · {{ $assignment->team?->name ?? 'Chưa có phòng ban' }}</p><p class="mt-1 text-xs text-slate-500">{{ $assignment->branch?->name }} · {{ $assignment->effective_from?->timezone(config('app.timezone'))->format('d/m/Y') ?? '—' }} → {{ $assignment->effective_to?->timezone(config('app.timezone'))->format('d/m/Y') ?? 'Hiện tại' }}</p>@if($assignment->reason)<p class="mt-1 text-xs text-slate-500">{{ $assignment->reason }}</p>@endif</li>@empty<li class="text-slate-500">Chưa ghi nhận quá trình công tác.</li>@endforelse</ol></section>
            @endif
            @can('view-employee-contracts')
            <section class="card p-5 sm:p-6"><div class="flex flex-wrap items-center justify-between gap-3"><div><h2 class="font-bold">Hợp đồng</h2><p class="mt-1 text-xs text-slate-500">{{ $employee->contracts->count() }} hợp đồng đã ghi nhận</p></div>@if($canProfile)<a href="{{ route('employees.show', ['employee' => $employee, 'tab' => 'contracts']) }}" class="btn-secondary btn-sm">Xem hợp đồng</a>@endif</div><ul class="mt-4 divide-y divide-slate-100 text-sm dark:divide-slate-700">@forelse($employee->contracts as $contract)<li class="flex flex-wrap justify-between gap-2 py-3"><span class="font-medium">{{ $contract->typeLabel() }}</span><span class="text-xs text-slate-500">{{ $contract->starts_on?->format('d/m/Y') ?? '—' }} · {{ $contract->statusLabel() }}</span></li>@empty<li class="py-3 text-slate-500">Chưa có hợp đồng.</li>@endforelse</ul></section>
            @endcan
        @else
            <div class="card"><x-empty-state mascot title="Chọn nhân viên để xem hồ sơ" hint="Chọn một nhân viên trong danh sách để xem giấy tờ và thông tin liên quan." /></div>
        @endif
    </div>
</div>
