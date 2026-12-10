@extends('layouts.admin')
@section('title', 'Nhập vi phạm chấm công')
@section('page-title', 'Nhập vi phạm chấm công')
@section('breadcrumb', 'Hệ thống / Nhập và xuất dữ liệu')
@section('page-subtitle', 'Tải file đi trễ, về sớm để xem trước và tạo phiếu phạt')
@section('page-actions')
    <a href="{{ route('attendance-import.index') }}" class="btn-secondary"><i class="bi bi-arrow-left"></i> Nhập / xuất dữ liệu</a>
    <a href="{{ route('attendance-import.rules.index') }}" class="btn-secondary"><i class="bi bi-sliders"></i> Ngưỡng phạt</a>
@endsection
@section('content')
@if ($errors->any())
    <div class="alert alert-danger mb-4 flex gap-2.5 items-start" role="alert">
        <i class="bi bi-exclamation-triangle-fill mt-0.5 shrink-0" aria-hidden="true"></i>
        <ul class="text-sm space-y-1">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

{{-- ── SECTION 2: Upload + Sidebar ─────────────────────────────────────── --}}
<div class="grid grid-cols-1 lg:grid-cols-3 gap-5">

    {{-- Upload form --}}
    <div class="lg:col-span-2">
        <div class="card h-full flex flex-col">
            <div class="card-header">
                <div class="flex items-center gap-3">
                    <span class="icon-chip icon-chip-primary icon-chip-sm" aria-hidden="true"><i class="bi bi-cloud-upload"></i></span>
                    <h2>Tải lên file chấm công</h2>
                </div>
            </div>

            <form action="{{ route('attendance-import.preview') }}" method="POST"
                  enctype="multipart/form-data" class="p-6 space-y-5 flex-1 flex flex-col">
                @csrf

                @if(!$hasRules)
                <div class="alert alert-warning flex gap-2.5 items-start" role="alert">
                    <i class="bi bi-exclamation-triangle shrink-0 mt-0.5" aria-hidden="true"></i>
                    <p class="text-sm">Chưa có ngưỡng phạt đang hoạt động. <a href="{{ route('attendance-import.rules.index') }}" class="font-semibold underline">Thiết lập ngưỡng phạt</a> trước khi import.</p>
                </div>
                @endif

                {{-- Drop zone --}}
                <div class="flex-1">
                    <label for="fileInput" class="form-label">
                        File Excel / CSV <span class="text-red-600 dark:text-red-400">*</span>
                    </label>
                    <div id="dropZone"
                         class="relative rounded-xl border-2 border-dashed border-slate-300 dark:border-slate-600
                                cursor-pointer min-h-[210px] overflow-hidden
                                hover:border-pcrm-500 hover:bg-slate-50 dark:hover:bg-slate-800/50
                                focus-within:outline-2 focus-within:outline-offset-2 focus-within:outline-pcrm-600"
                         onclick="document.getElementById('fileInput').click()">

                        {{-- Empty state --}}
                        <div id="dzEmpty" class="flex flex-col items-center justify-center gap-4 py-12 px-6 min-h-[210px]">
                            <span class="icon-chip icon-chip-lg icon-chip-primary" aria-hidden="true">
                                <i class="bi bi-file-earmark-spreadsheet"></i>
                            </span>
                            <div class="text-center">
                                <p class="text-sm font-medium text-slate-900 dark:text-slate-100">
                                    Kéo thả file vào đây
                                </p>
                                <p class="text-sm text-slate-500 dark:text-slate-400 mt-0.5">
                                    hoặc <span class="text-pcrm-700 dark:text-pcrm-300 font-semibold">nhấn để chọn</span>
                                </p>
                            </div>
                            <div class="flex items-center gap-2 flex-wrap justify-center">
                                <span class="badge badge-neutral font-mono">.xlsx</span>
                                <span class="badge badge-neutral font-mono">.xls</span>
                                <span class="badge badge-neutral font-mono">.csv</span>
                                <span class="text-slate-400 select-none" aria-hidden="true">·</span>
                                <span class="text-xs text-slate-500 dark:text-slate-400">tối đa 5 MB</span>
                            </div>
                        </div>

                        {{-- File selected state --}}
                        <div id="dzSelected" class="hidden flex-col items-center justify-center gap-4 py-12 px-6 min-h-[210px]">
                            <span class="icon-chip icon-chip-lg icon-chip-success" aria-hidden="true">
                                <i class="bi bi-file-earmark-check"></i>
                            </span>
                            <div class="text-center">
                                <p id="fileNameDisplay" class="text-sm font-semibold text-slate-900 dark:text-slate-100 max-w-[220px] truncate"></p>
                                <p id="fileSizeDisplay" class="text-xs text-slate-500 dark:text-slate-400 mt-0.5"></p>
                                <p class="text-xs text-pcrm-700 dark:text-pcrm-300 mt-2">Nhấn để thay đổi file</p>
                            </div>
                        </div>

                    </div>
                    <input type="file" id="fileInput" name="file" accept=".xlsx,.xls,.csv" required class="sr-only"
                           onchange="showFileName(this)">
                </div>

                <div class="flex justify-end">
                    <button type="submit" id="previewBtn" class="btn-primary" disabled>
                        <i class="bi bi-eye"></i>
                        Xem trước dữ liệu
                    </button>
                </div>
            </form>
        </div>
    </div>

    {{-- Guide sidebar --}}
    <div>
        <div class="card overflow-hidden">

            {{-- Process timeline --}}
            <div class="px-5 pt-5 pb-4 border-b border-slate-100 dark:border-slate-700">
                <p class="text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-4">Quy trình</p>
                <div class="relative">
                    {{-- Connecting vertical line --}}
                    <div class="absolute left-[13px] top-6 bottom-2 w-px bg-slate-200 dark:bg-slate-700" aria-hidden="true"></div>
                    <ol class="space-y-4 relative">
                        @foreach([
                            ['Cấu hình ngưỡng phạt',  'Thêm ít nhất một ngưỡng',       $hasRules],
                            ['Tải file Excel / CSV',   'Xuất từ phần mềm chấm công',     false],
                            ['Xem trước & chọn dòng', 'Hệ thống tự khớp ngưỡng',        false],
                            ['Xác nhận tạo phiếu',    'Phiếu chờ duyệt theo workflow',  false],
                        ] as $si => [$stitle, $sdesc, $sdone])
                        <li class="flex items-start gap-3">
                            <div class="relative z-10 w-7 h-7 rounded-full flex items-center justify-center text-xs font-semibold shrink-0 tabular-nums
                                        {{ $sdone
                                            ? 'bg-pcrm-600 text-white'
                                            : 'bg-white dark:bg-slate-800 border border-slate-300 dark:border-slate-600 text-slate-500 dark:text-slate-400' }}">
                                @if($sdone) <i class="bi bi-check-lg text-xs" aria-hidden="true"></i>
                                @else {{ $si + 1 }} @endif
                            </div>
                            <div class="pt-0.5">
                                <p class="text-sm font-medium leading-tight
                                          {{ $sdone ? 'text-slate-900 dark:text-slate-100' : 'text-slate-600 dark:text-slate-300' }}">
                                    {{ $stitle }}
                                </p>
                                <p class="text-xs text-slate-500 dark:text-slate-400 mt-1 leading-tight">{{ $sdesc }}</p>
                            </div>
                        </li>
                        @endforeach
                    </ol>
                </div>
            </div>

            {{-- Required columns --}}
            <div class="px-5 py-4">
                <p class="text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-3">Cột trong file</p>
                <div class="space-y-2">
                    @foreach([
                        ['Mã nhân viên',  true,  'badge-danger'],
                        ['Tên',           false, 'badge-neutral'],
                        ['Ngày',          false, 'badge-neutral'],
                        ['Ca làm',        false, 'badge-neutral'],
                        ['Phút đi muộn',  false, 'badge-warning'],
                        ['Phút về sớm',   false, 'badge-info'],
                    ] as [$col, $req, $cbadge])
                    <div class="flex items-center justify-between gap-2">
                        <code class="badge {{ $cbadge }} font-mono">{{ $col }}</code>
                        <span class="text-xs shrink-0 {{ $req ? 'text-red-600 dark:text-red-400 font-medium' : 'text-slate-500 dark:text-slate-400' }}">
                            {{ $req ? 'Bắt buộc' : 'Tùy chọn' }}
                        </span>
                    </div>
                    @endforeach
                </div>
            </div>

        </div>
    </div>

</div>

<script>
function showFileName(input) {
    const empty    = document.getElementById('dzEmpty');
    const selected = document.getElementById('dzSelected');
    const nameEl   = document.getElementById('fileNameDisplay');
    const sizeEl   = document.getElementById('fileSizeDisplay');
    const btn      = document.getElementById('previewBtn');

    if (input.files.length > 0) {
        const file = input.files[0];
        nameEl.textContent = file.name;
        const s = file.size;
        sizeEl.textContent = s < 1024 ? s + ' B'
                           : s < 1048576 ? Math.round(s / 1024) + ' KB'
                           : (s / 1048576).toFixed(1) + ' MB';
        empty.classList.add('hidden');
        selected.classList.remove('hidden');
        selected.classList.add('flex');
        btn.disabled = @json(!$hasRules);
    } else {
        empty.classList.remove('hidden');
        selected.classList.add('hidden');
        selected.classList.remove('flex');
        btn.disabled = true;
    }
}

const dropZone = document.getElementById('dropZone');
const dragClasses = ['border-pcrm-500', 'bg-slate-50', 'dark:bg-slate-800/50'];
dropZone.addEventListener('dragover', e => {
    e.preventDefault();
    dropZone.classList.add(...dragClasses);
});
['dragleave', 'dragend'].forEach(evt =>
    dropZone.addEventListener(evt, () => dropZone.classList.remove(...dragClasses))
);
dropZone.addEventListener('drop', e => {
    e.preventDefault();
    dropZone.classList.remove(...dragClasses);
    const fileInput = document.getElementById('fileInput');
    if (e.dataTransfer.files.length > 0) {
        const dt = new DataTransfer();
        dt.items.add(e.dataTransfer.files[0]);
        fileInput.files = dt.files;
        showFileName(fileInput);
    }
});

</script>
@endsection
