@if($canSend)
<div class="mb-4 flex flex-wrap gap-2">
    @if($period->allowsPayslips())
    <form method="POST" action="{{ route('payslips.publish', $period) }}" onsubmit="return confirm('Phát phiếu lương cho toàn bộ nhân viên của kỳ này?')">@csrf<button class="btn-primary" type="submit"><i class="bi bi-send" aria-hidden="true"></i> Phát phiếu lương</button></form>
    <form method="POST" action="{{ route('payslips.email', $period) }}" onsubmit="return confirm('Gửi email thông báo cho các phiếu chưa gửi?')">@csrf<button class="btn-secondary" type="submit"><i class="bi bi-envelope" aria-hidden="true"></i> Gửi email</button></form>
    @else
    <p class="text-sm text-slate-500">Chỉ phát phiếu lương khi bảng lương đã được duyệt.</p>
    @endif
    @if($period->allowsPayslips())
    <a class="btn-secondary" href="{{ route('payslips.print-period', $period) }}" target="_blank" rel="noopener"><i class="bi bi-printer" aria-hidden="true"></i> In tất cả phiếu</a>
    @endif
</div>
@endif
@if($lines->isNotEmpty())
<section class="mb-5 overflow-hidden rounded-2xl border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-800" aria-label="Xem trước phiếu lương">
    <header class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-5 py-4 dark:border-slate-700">
        <div class="flex items-center gap-3"><span class="flex h-10 w-10 items-center justify-center rounded-xl bg-pcrm-50 text-pcrm-700 dark:bg-slate-700 dark:text-pcrm-200"><i class="bi bi-file-earmark-person" aria-hidden="true"></i></span><div><h2 class="text-sm font-bold text-slate-900 dark:text-white">Xem trước phiếu lương</h2><p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ $period->branch?->name }} · {{ $period->periodLabel() }} · {{ $lines->count() }} nhân viên</p></div></div>
        <div class="flex flex-wrap items-center gap-2">
            <span class="rounded-full bg-amber-50 px-3 py-1.5 text-xs font-semibold text-amber-800 dark:bg-amber-950 dark:text-amber-200">Bản xem trước</span>
            <a href="#payroll-guide" id="payslip-guide-link" class="btn-secondary"><i class="bi bi-question-circle" aria-hidden="true"></i> Hướng dẫn</a>
            @if($canCalculate)
            <a class="btn-secondary" href="{{ route('payroll.import-template', $period) }}"><i class="bi bi-download" aria-hidden="true"></i> Tải mẫu nhập</a>
            <button type="button" class="btn-primary" onclick="openModal('import-payroll')"><i class="bi bi-upload" aria-hidden="true"></i> Nhập Excel khoản lương</button>
            @endif
        </div>
    </header>
    <div class="grid md:grid-cols-[280px_minmax(0,1fr)]">
        <aside class="border-b border-slate-200 bg-slate-50 p-3 dark:border-slate-700 dark:bg-slate-900/40 md:border-b-0 md:border-r">
            <label for="payslip-company" class="form-label">Tên công ty trên phiếu</label>
            <input id="payslip-company" class="form-input mb-4 w-full" type="text" value="{{ $period->branch?->name }}" maxlength="150">
            <p class="-mt-2 mb-4 text-xs text-slate-500 dark:text-slate-400">Tên này chỉ áp dụng cho bản xem trước và bản in.</p>
            <label for="payslip-preview-search" class="sr-only">Tìm nhân viên</label>
            <div class="relative"><i class="bi bi-search pointer-events-none absolute left-3 top-3 text-slate-400" aria-hidden="true"></i><input id="payslip-preview-search" type="search" class="form-input w-full pl-9" placeholder="Tìm tên, mã nhân viên..."></div>
            <div class="mt-4 flex items-center justify-between px-2 text-xs font-semibold text-slate-500 dark:text-slate-400"><span>Nhân viên</span><span>Thực lĩnh</span></div>
            <div class="mt-2 max-h-80 space-y-1 overflow-y-auto md:max-h-[650px]" id="payslip-preview-list">
                @foreach($lines as $line)
                <button type="button" data-payslip-select="{{ $line->id }}" data-search="{{ mb_strtolower($line->employee_name.' '.$line->employee_code) }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}" class="flex w-full items-center justify-between gap-3 rounded-xl border px-3 py-3 text-left {{ $loop->first ? 'border-pcrm-400 bg-white dark:border-pcrm-400 dark:bg-slate-800' : 'border-transparent hover:bg-white dark:hover:bg-slate-800' }}">
                    <span class="min-w-0"><span class="block truncate text-sm font-semibold text-slate-900 dark:text-white">{{ $line->employee_name }}</span><span class="mt-1 block truncate text-xs text-slate-500 dark:text-slate-400">{{ $line->employee_code }}{{ $line->team_name ? ' · '.$line->team_name : '' }}</span></span><span class="shrink-0 text-sm font-bold tabular-nums {{ $line->money('net') < 0 ? 'text-rose-700 dark:text-rose-400' : 'text-slate-800 dark:text-white' }}">{{ number_format((float) $line->net, 0, ',', '.') }}</span>
                </button>
                @endforeach
                <p id="payslip-preview-empty" class="hidden px-3 py-5 text-center text-sm text-slate-500">Không tìm thấy nhân viên.</p>
            </div>
        </aside>
        <div id="payslip-preview-stage" class="flex min-w-0 flex-col bg-slate-200 px-4 py-6 dark:bg-slate-900" data-doczoom data-doczoom-paper-px="576">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-3"><p class="text-xs text-slate-500 dark:text-slate-400">Xem trước từ bảng lương hiện tại · Chưa tự phát phiếu</p><div class="flex flex-wrap items-center gap-2"><x-doc.zoom class="rounded-full border border-slate-200 bg-white px-1 py-0.5 dark:border-slate-700 dark:bg-slate-800" /><button type="button" id="payslip-print" class="btn-secondary"><i class="bi bi-printer" aria-hidden="true"></i> In / Lưu PDF</button></div></div>
            <div class="max-h-[85vh] min-h-0 overflow-auto" data-doczoom-stage>
            @foreach($lines as $line)
            <div data-payslip-preview="{{ $line->id }}" data-doczoom-paper @if(!$loop->first) hidden @endif class="mx-auto w-[576px] shrink-0 shadow-sm">
                @include('payroll.partials.payslip-preview-paper', ['line' => $line])
            </div>
            @endforeach
            </div>
        </div>
    </div>
</section>
@once
@push('scripts')<script src="{{ asset('js/doc-zoom.js') }}?v={{ filemtime(public_path('js/doc-zoom.js')) }}"></script>@endpush
@endonce
@push('scripts')
<script>
(() => {
    const list = document.getElementById('payslip-preview-list');
    const buttons = Array.from(list.querySelectorAll('[data-payslip-select]'));
    const panels = Array.from(document.querySelectorAll('[data-payslip-preview]'));
    const search = document.getElementById('payslip-preview-search');
    const company = document.getElementById('payslip-company');
    company.addEventListener('input', () => {
        panels.forEach((panel) => { panel.querySelector('[data-payslip-company]').textContent = company.value.trim() || @json($period->branch?->name ?? ''); });
    });
    document.getElementById('payslip-guide-link').addEventListener('click', () => { document.getElementById('payroll-guide').open = true; });
    document.getElementById('payslip-print').addEventListener('click', () => {
        const selected = panels.find((panel) => !panel.hidden);
        if (!selected) return;
        const printable = document.createElement('div');
        printable.id = 'payslip-print-document';
        printable.style.display = 'none';
        printable.appendChild(selected.querySelector('article').cloneNode(true));
        document.body.appendChild(printable);
        document.body.classList.add('payslip-preview-print');
        window.print();
    });
    window.addEventListener('afterprint', () => {
        document.body.classList.remove('payslip-preview-print');
        document.getElementById('payslip-print-document')?.remove();
    });
    list.addEventListener('click', (event) => {
        const selected = event.target.closest('[data-payslip-select]');
        if (!selected) return;
        buttons.forEach((button) => {
            const active = button === selected;
            button.setAttribute('aria-pressed', String(active));
            ['border-pcrm-400', 'bg-white', 'dark:border-pcrm-400', 'dark:bg-slate-800'].forEach((name) => button.classList.toggle(name, active));
            ['border-transparent', 'hover:bg-white', 'dark:hover:bg-slate-800'].forEach((name) => button.classList.toggle(name, !active));
        });
        panels.forEach((panel) => { panel.hidden = panel.dataset.payslipPreview !== selected.dataset.payslipSelect; });
    });
    search.addEventListener('input', () => {
        const query = search.value.trim().toLocaleLowerCase('vi');
        let visible = 0;
        buttons.forEach((button) => { const match = button.dataset.search.includes(query); button.hidden = !match; if (match) visible++; });
        document.getElementById('payslip-preview-empty').classList.toggle('hidden', visible > 0);
    });
})();
</script>
@endpush
@endif
<div class="card overflow-hidden">
    <div class="border-b border-slate-200 px-5 py-4 dark:border-slate-700"><h2 class="text-sm font-bold text-slate-900 dark:text-white">Theo dõi phát phiếu</h2><p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Trạng thái phát, gửi email và xem phiếu của nhân viên.</p></div>
    <div class="overflow-x-auto">
        <table class="w-full min-w-[720px] text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase text-slate-500 dark:bg-slate-900"><tr><th class="px-4 py-2">Nhân viên</th><th class="px-4 py-2">Phiên bản</th><th class="px-4 py-2">Trạng thái</th><th class="px-4 py-2">Email</th><th class="px-4 py-2">Đã xem</th><th class="px-4 py-2">Câu hỏi mở</th><th class="px-4 py-2"></th></tr></thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
            @forelse($payslips as $s)
                <tr>
                    <td class="px-4 py-2">{{ $s->employee?->name }} <span class="text-xs text-slate-500">{{ $s->employee?->code }}</span></td>
                    <td class="px-4 py-2 tabular-nums">{{ $s->version }}</td>
                    <td class="px-4 py-2">@if($s->payroll_line_id === null)<span class="badge badge-danger">Đã mất dòng lương</span>@elseif($s->isRevoked())<span class="badge badge-danger">Đã thu hồi</span>@else<span class="badge badge-success">Đã phát</span>@endif</td>
                    <td class="px-4 py-2 text-xs">@if($s->emailed_at){{ $s->emailed_at->format('d/m H:i') }}@elseif($s->email_error)<span class="text-red-600">Lỗi: {{ $s->email_error }}</span>@else — @endif</td>
                    <td class="px-4 py-2 text-xs">{{ $s->first_viewed_at ? $s->first_viewed_at->format('d/m H:i').' ('.$s->view_count.')' : '—' }}</td>
                    <td class="px-4 py-2 tabular-nums">{{ $s->open_questions }}</td>
                    <td class="px-4 py-2 text-right">@if($s->payroll_line_id !== null)<a class="btn-secondary" href="{{ route('payslips.show', $s) }}">Xem</a>@endif</td>
                </tr>
            @empty
                <tr><td colspan="7" class="px-4 py-8 text-center text-slate-500">Chưa phát phiếu lương nào.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
