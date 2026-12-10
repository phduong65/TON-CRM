@extends('layouts.admin')

@section('title', 'Phiếu lương')
@section('page-title', 'Phiếu lương')
@section('page-subtitle', 'Phát phiếu trên ứng dụng HR, gửi email và theo dõi phản hồi của nhân viên')
@section('breadcrumb', 'Nhân sự / Phiếu lương')

@section('content')
@php
    $amount = fn ($value) => number_format((float) $value, 0, ',', '.');
    $activePublished = (int) ($selectedPeriod?->published_count ?? 0);
    $availableCount = (int) ($selectedPeriod?->lines_count ?? 0);
@endphp

<section class="card relative z-20 mb-4 !overflow-visible p-4 sm:p-5" aria-label="Chọn kỳ phiếu lương">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div><h2 class="text-lg font-bold text-slate-900 dark:text-white">Quản lý phiếu lương</h2><p class="mt-1 text-[13px] text-slate-500">@if($selectedPeriod)Phiếu lương tháng {{ $selectedPeriod->periodLabel() }} · {{ $selectedPeriod->branch?->name }} @if($selectedPeriod->approved_at)· Đã duyệt {{ $selectedPeriod->approved_at->format('d/m/Y H:i') }}@endif @else Chọn chi nhánh và bảng lương đã duyệt để quản lý phiếu. @endif</p></div>
        @if($selectedPeriod)
        <div class="flex flex-wrap gap-2">
            <a class="btn-secondary" href="{{ route('payroll.show', ['period' => $selectedPeriod, 'tab' => 'payslips']) }}"><i class="bi bi-table" aria-hidden="true"></i> Bảng lương</a>
            <a class="btn-secondary" href="{{ route('payslips.print-period', $selectedPeriod) }}" target="_blank" rel="noopener"><i class="bi bi-printer" aria-hidden="true"></i> In / lưu PDF</a>
            <form method="POST" action="{{ route('payslips.email', $selectedPeriod) }}" onsubmit="return confirm('Gửi email thông báo cho các phiếu đã phát nhưng chưa gửi email của kỳ này?')">@csrf<input type="hidden" name="return_to" value="payslips"><button class="btn-secondary" type="submit" @disabled($activePublished === 0) title="{{ $activePublished ? 'Gửi email cho các phiếu đã phát chưa gửi' : 'Phát phiếu trên HR trước khi gửi email' }}"><i class="bi bi-envelope" aria-hidden="true"></i> Gửi email</button></form>
            <form method="POST" action="{{ route('payslips.publish', $selectedPeriod) }}" onsubmit="return confirm('Phát phiếu lương trên ứng dụng HR cho nhân viên trong kỳ này?')">@csrf<input type="hidden" name="return_to" value="payslips"><button class="btn-primary" type="submit" @disabled($availableCount === 0)><i class="bi bi-send" aria-hidden="true"></i> Phát trên ứng dụng HR</button></form>
        </div>
        @endif
    </div>
    <div class="mt-4 flex flex-wrap items-end gap-3 border-t border-slate-100 pt-4 dark:border-slate-700">
        <div class="flex flex-wrap gap-2" role="group" aria-label="Chi nhánh">@foreach($availableBranches as $branch)<form method="GET" action="{{ route('payslips.index') }}"><input type="hidden" name="branch_id" value="{{ $branch->id }}"><button type="submit" class="{{ (int) $selectedBranchId === (int) $branch->id ? 'btn-primary' : 'btn-secondary' }}" @if((int) $selectedBranchId === (int) $branch->id) aria-current="true" @endif><i class="bi {{ (int) $selectedBranchId === (int) $branch->id ? 'bi-record-circle' : 'bi-circle' }}" aria-hidden="true"></i> {{ $branch->name }}</button></form>@endforeach</div>
        <div class="relative w-full sm:w-64" id="payslip-period-dropdown">
            <button type="button" class="form-input flex w-full items-center justify-between gap-3 text-left" id="payslip-period-trigger" aria-haspopup="listbox" aria-expanded="false" aria-controls="payslip-period-options" @disabled($availablePeriods->isEmpty())>
                <span class="truncate">{{ $selectedPeriod ? 'Tháng '.$selectedPeriod->periodLabel().' · '.$selectedPeriod->statusLabel() : 'Chưa có kỳ lương' }}</span><i class="bi bi-chevron-down shrink-0 text-slate-500" aria-hidden="true"></i>
            </button>
            <div id="payslip-period-options" class="absolute left-0 top-full z-30 mt-2 hidden max-h-64 w-full overflow-y-auto rounded-xl border border-slate-200 bg-white p-1.5 shadow-lg dark:border-slate-700 dark:bg-slate-800" role="listbox" aria-label="Chọn kỳ lương">
                @foreach($availablePeriods as $period)
                    <form method="GET" action="{{ route('payslips.index') }}"><input type="hidden" name="period_id" value="{{ $period->id }}"><button type="submit" role="option" aria-selected="{{ $selectedPeriod?->id === $period->id ? 'true' : 'false' }}" class="flex w-full items-center justify-between gap-2 rounded-lg px-3 py-2.5 text-left text-[13px] transition-colors hover:bg-slate-100 focus:bg-slate-100 focus:outline-none dark:hover:bg-slate-700 {{ $selectedPeriod?->id === $period->id ? 'bg-pcrm-50 font-semibold text-pcrm-800 dark:bg-slate-700 dark:text-white' : 'text-slate-700 dark:text-slate-200' }}"><span>Tháng {{ $period->periodLabel() }} · {{ $period->statusLabel() }}</span>@if($selectedPeriod?->id === $period->id)<i class="bi bi-check-lg text-pcrm-700" aria-hidden="true"></i>@endif</button></form>
                @endforeach
            </div>
        </div>
        
    </div>
    @if($selectedPeriod)<p class="mt-3 text-xs text-slate-500"><i class="bi bi-info-circle" aria-hidden="true"></i> Phát trên HR tạo phiếu trong tài khoản nhân viên. Email được gửi riêng cho các phiếu đã phát và chưa gửi email. Hạn đặt câu hỏi: {{ $questionDays }} ngày sau khi phát.</p>@endif
</section>

@if(!$selectedPeriod)
    <div class="card p-10 text-center"><i class="bi bi-file-earmark-text text-3xl text-slate-400" aria-hidden="true"></i><p class="mt-3 font-semibold">Chưa có bảng lương đã duyệt</p><p class="mt-1 text-sm text-slate-500">Duyệt bảng lương trước để phát và theo dõi phiếu lương.</p><a href="{{ route('payroll.index') }}" class="btn-primary mt-4"><i class="bi bi-table" aria-hidden="true"></i> Đến bảng lương</a></div>
@else
    <div class="mb-4 grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-6" aria-label="Tổng quan phiếu lương">
        @foreach([
            ['Số phiếu', $availableCount, 'bi-file-earmark-person', 'bg-slate-800', 'Nhân viên trong kỳ'],
            ['Tổng thực lĩnh', $canViewPayroll ? $amount($lines->sum('net')).' đ' : '—', 'bi-cash-stack', 'bg-emerald-800', 'Theo bảng lương'],
            ['Phát trên HR', $activePublished.'/'.$availableCount, 'bi-phone', 'bg-indigo-800', 'Phiếu đang hiệu lực'],
            ['Đã gửi email', $selectedPeriod->emailed_count, 'bi-envelope-check', 'bg-blue-800', 'Email gửi thành công'],
            ['Nhân viên đã xem', $selectedPeriod->viewed_count, 'bi-eye', 'bg-cyan-800', 'Phiếu đã được mở'],
            ['Câu hỏi chờ trả lời', $openQuestionCount, 'bi-chat-left-text', 'bg-amber-800', 'Trong kỳ đang chọn'],
        ] as [$label, $value, $icon, $tone, $caption])
        <div class="min-w-0 rounded-xl {{ $tone }} p-4 text-white shadow-sm"><div class="flex items-start justify-between gap-2"><span class="text-[13px] font-medium text-white">{{ $label }}</span><span class="grid h-9 w-9 shrink-0 place-items-center rounded-lg bg-white/15 text-white"><i class="bi {{ $icon }}" aria-hidden="true"></i></span></div><p class="mt-2 break-words text-xl font-bold tabular-nums text-white">{{ $value }}</p><p class="mt-1 text-xs text-white/80">{{ $caption }}</p></div>
        @endforeach
    </div>
    <nav class="card mb-4 flex flex-wrap items-center gap-2 p-2" aria-label="Các phần phiếu lương">
        @if($canViewPayroll)<button type="button" class="btn-primary" data-payslip-tab="list" aria-pressed="true"><i class="bi bi-list-ul" aria-hidden="true"></i> Danh sách phiếu</button>@endif
        <button type="button" class="{{ $canViewPayroll ? 'btn-secondary' : 'btn-primary' }}" data-payslip-tab="questions" aria-pressed="{{ $canViewPayroll ? 'false' : 'true' }}"><i class="bi bi-chat-left-text" aria-hidden="true"></i> Câu hỏi <span class="rounded-md bg-slate-100 px-2 py-0.5 text-xs text-slate-700">{{ $openQuestionCount }}</span></button>
    </nav>
    @if(!$canViewPayroll)
        <div class="card p-6 text-sm text-slate-600 dark:text-slate-300">Bạn cần quyền xem bảng lương để xem số tiền và chi tiết từng nhân viên.</div>
    @else
    <section class="card !overflow-visible p-3" data-payslip-panel="list" aria-label="Danh sách phiếu lương">
        <div class="mb-3 flex flex-wrap items-end justify-between gap-3 rounded-lg bg-slate-50 px-4 py-4 dark:bg-slate-900"><div><h2 class="text-sm font-bold">Danh sách phiếu lương</h2><p class="mt-1 text-xs text-slate-500">Theo dõi trạng thái trên HR, email và câu hỏi của từng nhân viên.</p></div><div class="flex flex-wrap items-end gap-2"><div><label class="form-label" for="payslips-search">Tìm nhân viên</label><input id="payslips-search" type="search" class="form-input w-52" placeholder="Tên hoặc mã nhân viên..."></div><div class="relative w-44" id="payslip-team-dropdown"><span class="form-label block" id="payslip-team-label">Bộ phận</span><input type="hidden" id="payslips-team" value=""><button type="button" id="payslip-team-trigger" class="form-input flex w-full items-center justify-between gap-3 text-left" aria-labelledby="payslip-team-label payslip-team-value" aria-haspopup="listbox" aria-expanded="false" aria-controls="payslip-team-options"><span id="payslip-team-value" class="truncate">Tất cả bộ phận</span><i class="bi bi-chevron-down shrink-0 text-slate-500" aria-hidden="true"></i></button><div id="payslip-team-options" class="absolute right-0 top-full z-30 mt-2 hidden max-h-64 w-full overflow-y-auto rounded-xl border border-slate-200 bg-white p-1.5 shadow-lg dark:border-slate-700 dark:bg-slate-800" role="listbox" aria-label="Chọn bộ phận"><button type="button" role="option" aria-selected="true" data-team-option="" class="flex w-full items-center justify-between gap-2 rounded-lg bg-pcrm-50 px-3 py-2.5 text-left text-[13px] font-semibold text-pcrm-800 hover:bg-slate-100 dark:bg-slate-700 dark:text-white"><span>Tất cả bộ phận</span><i class="bi bi-check-lg text-pcrm-700" aria-hidden="true"></i></button>@foreach($lines->pluck('team_name')->filter()->unique()->sort() as $team)<button type="button" role="option" aria-selected="false" data-team-option="{{ $team }}" class="flex w-full items-center justify-between gap-2 rounded-lg px-3 py-2.5 text-left text-[13px] text-slate-700 hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-slate-700"><span>{{ $team }}</span><i class="bi bi-check-lg hidden text-pcrm-700" aria-hidden="true"></i></button>@endforeach</div></div><span id="payslips-count" class="pb-3 text-xs text-slate-500" aria-live="polite">{{ $lines->count() }}/{{ $lines->count() }}</span></div></div>
        <div class="overflow-x-auto"><table class="w-full min-w-[1050px] border-collapse border border-slate-300 text-[13px] [&_td]:border [&_td]:border-slate-300 [&_th]:border [&_th]:border-slate-300 dark:[&_td]:border-slate-700 dark:[&_th]:border-slate-700">
            <thead class="bg-slate-100 text-left text-xs text-pcrm-800 dark:bg-slate-900 dark:text-pcrm-200"><tr><th class="px-4 py-3">STT</th><th class="px-4 py-3">Mã NV</th><th class="px-4 py-3">Họ và tên</th><th class="px-4 py-3">Bộ phận</th><th class="px-4 py-3 text-right">Thực lĩnh</th><th class="px-4 py-3">Ứng dụng HR</th><th class="px-4 py-3">Email</th><th class="px-4 py-3">Nhân viên xem</th><th class="px-4 py-3">Câu hỏi</th><th class="px-4 py-3 text-right">Thao tác</th></tr></thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                @forelse($lines as $line)
                    @php
                        $slip = $line->payslip;
                        $active = $slip && ! $slip->isRevoked();
                    @endphp
                    <tr data-payslip-row data-search="{{ mb_strtolower($line->employee_name.' '.$line->employee_code) }}" data-team="{{ $line->team_name }}" data-net="{{ $line->net }}" class="hover:bg-slate-50 dark:hover:bg-slate-800/60">
                        <td class="px-4 py-3 text-slate-500">{{ $loop->iteration }}</td><td class="px-4 py-3 font-mono text-xs">{{ $line->employee_code }}</td><td class="px-4 py-3 font-semibold text-indigo-800 dark:text-indigo-300">{{ $line->employee_name }}</td><td class="px-4 py-3">{{ $line->team_name ?: '—' }}</td><td class="bg-emerald-50 px-4 py-3 text-right font-bold tabular-nums dark:bg-emerald-950/40">{{ $amount($line->net) }}</td>
                        <td class="px-4 py-3"><span class="badge {{ $active ? 'badge-success' : 'badge-neutral' }}">{{ $active ? 'Đã phát' : ($slip ? 'Đã thu hồi' : 'Chưa phát') }}</span></td>
                        <td class="px-4 py-3">@if(!$active)<span class="text-slate-400">—</span>@elseif($slip->emailed_at)<span class="badge badge-success">Đã gửi</span>@elseif($slip->email_error)<span class="badge badge-danger" title="{{ $slip->email_error }}">Gửi lỗi</span>@else<span class="badge badge-neutral">Chưa gửi</span>@endif</td>
                        <td class="px-4 py-3 text-slate-500">{{ $active && $slip->first_viewed_at ? $slip->first_viewed_at->format('d/m H:i') : 'Chưa xem' }}</td><td class="px-4 py-3">{{ $active ? $slip->open_questions : 0 }}</td>
                        <td class="px-4 py-3 text-right"><div class="inline-flex items-center gap-2"><button type="button" class="btn-secondary btn-sm" data-payslip-preview-button="{{ $line->id }}"><i class="bi bi-eye" aria-hidden="true"></i> Xem phiếu</button>@if($active && $slip->open_questions)<a class="btn-primary btn-sm" href="{{ route('payslips.show', $slip) }}"><i class="bi bi-chat-left-text" aria-hidden="true"></i> Trả lời</a>@endif</div></td>
                    </tr>
                @empty<tr><td colspan="10" class="px-4 py-8 text-center text-slate-500">Kỳ này chưa có dòng lương.</td></tr>@endforelse
            </tbody>
            <tfoot class="border-t border-slate-200 bg-slate-50 font-semibold dark:border-slate-700 dark:bg-slate-900"><tr><td colspan="4" class="px-4 py-3" id="payslips-total-label">Tổng cộng {{ $lines->count() }} người</td><td class="px-4 py-3 text-right tabular-nums" id="payslips-total">{{ $amount($lines->sum('net')) }}</td><td colspan="5"></td></tr></tfoot>
        </table></div>
        <p class="hidden px-4 py-6 text-center text-sm text-slate-500" id="payslips-empty">Không có nhân viên phù hợp với bộ lọc.</p>
    </section>
    @endif

    <section class="card overflow-hidden {{ $canViewPayroll ? 'hidden' : '' }}" data-payslip-panel="questions" aria-label="Câu hỏi chưa trả lời"><div class="flex items-center justify-between gap-3 border-b border-slate-200 px-5 py-4 dark:border-slate-700"><div><h2 class="text-sm font-bold">Câu hỏi chưa trả lời <span class="badge badge-warning">{{ $openQuestionCount }}</span></h2><p class="mt-1 text-xs text-slate-500">Các câu hỏi đang chờ trong kỳ lương đã chọn.</p></div></div><div class="divide-y divide-slate-100 dark:divide-slate-700">
        @forelse($questions as $q)<div class="flex flex-wrap items-center justify-between gap-3 p-4 text-sm"><div><p class="font-semibold">{{ $q->employee?->name }} <span class="text-xs font-normal text-slate-500">{{ $q->employee?->code }} · {{ $q->created_at->format('d/m/Y H:i') }}</span></p><p class="mt-1 text-slate-600 dark:text-slate-300">{{ $q->body }}</p></div>@if($canViewPayroll)<a class="btn-primary btn-sm" href="{{ route('payslips.show', $q->payslip_id) }}"><i class="bi bi-reply" aria-hidden="true"></i> Trả lời</a>@endif</div>@empty<p class="p-6 text-center text-sm text-slate-500">Không có câu hỏi nào đang chờ.</p>@endforelse
    </div></section>
@endif
@endsection

@if($selectedPeriod && $canViewPayroll)
@push('modals')
<div id="payslip-preview-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-950/60 p-3" role="dialog" aria-modal="true" aria-labelledby="payslip-preview-heading" onclick="if(event.target === this) closeModal(this.id)">
    <div class="pcrm-modal-panel w-full max-w-3xl rounded-2xl bg-white shadow-xl dark:bg-slate-800"><header class="pcrm-modal-header flex items-center justify-between border-b border-slate-200 p-5 dark:border-slate-700"><h2 id="payslip-preview-heading" class="text-lg font-bold">Xem trước phiếu lương</h2><button type="button" class="btn-secondary btn-sm" onclick="closeModal('payslip-preview-modal')"><i class="bi bi-x-lg" aria-hidden="true"></i> Đóng</button></header><div class="pcrm-modal-body bg-slate-100 p-5 dark:bg-slate-900" data-modal-body id="payslip-preview-body"></div><footer class="pcrm-modal-footer" data-modal-footer><button type="button" class="btn-secondary" onclick="closeModal('payslip-preview-modal')">Đóng</button></footer></div>
</div>
@foreach($lines as $line)<template id="payslip-preview-{{ $line->id }}">@include('payroll.partials.payslip-preview-paper', ['period' => $selectedPeriod, 'line' => $line])</template>@endforeach
@endpush
@push('scripts')
<script>
(() => {
    const rows = Array.from(document.querySelectorAll('[data-payslip-row]'));
    const search = document.getElementById('payslips-search');
    const team = document.getElementById('payslips-team');
    const fold = text => (text || '').toLocaleLowerCase('vi').normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/đ/g, 'd');
    function filter() {
        const query = fold(search.value.trim());
        rows.forEach(row => { row.hidden = !fold(row.dataset.search).includes(query) || (team.value && row.dataset.team !== team.value); });
        const visible = rows.filter(row => !row.hidden);
        document.getElementById('payslips-count').textContent = visible.length + '/' + rows.length;
        document.getElementById('payslips-total-label').textContent = 'Tổng cộng ' + visible.length + ' người';
        document.getElementById('payslips-total').textContent = new Intl.NumberFormat('vi-VN').format(visible.reduce((sum, row) => sum + (Number(row.dataset.net) || 0), 0));
        document.getElementById('payslips-empty').classList.toggle('hidden', visible.length !== 0 || rows.length === 0);
    }
    search.addEventListener('input', filter); team.addEventListener('change', filter);
    const teamRoot = document.getElementById('payslip-team-dropdown');
    const teamTrigger = document.getElementById('payslip-team-trigger');
    const teamOptions = document.getElementById('payslip-team-options');
    const closeTeam = () => { teamOptions.classList.add('hidden'); teamTrigger.setAttribute('aria-expanded', 'false'); };
    teamTrigger.addEventListener('click', () => { const open = !teamOptions.classList.toggle('hidden'); teamTrigger.setAttribute('aria-expanded', String(open)); });
    teamOptions.querySelectorAll('[data-team-option]').forEach(option => option.addEventListener('click', () => {
        team.value = option.dataset.teamOption;
        document.getElementById('payslip-team-value').textContent = option.querySelector('span').textContent;
        teamOptions.querySelectorAll('[data-team-option]').forEach(item => {
            const selected = item === option;
            item.setAttribute('aria-selected', String(selected));
            item.classList.toggle('bg-pcrm-50', selected);
            item.classList.toggle('font-semibold', selected);
            item.classList.toggle('text-pcrm-800', selected);
            item.classList.toggle('dark:bg-slate-700', selected);
            item.classList.toggle('dark:text-white', selected);
            item.querySelector('i').classList.toggle('hidden', !selected);
        });
        closeTeam(); team.dispatchEvent(new Event('change')); teamTrigger.focus();
    }));
    document.addEventListener('click', event => { if (!teamRoot.contains(event.target)) closeTeam(); });
    teamRoot.addEventListener('keydown', event => { if (event.key === 'Escape') { closeTeam(); teamTrigger.focus(); } });
    document.addEventListener('click', event => { const button = event.target.closest('[data-payslip-preview-button]'); if (!button) return; const template = document.getElementById('payslip-preview-' + button.dataset.payslipPreviewButton); if (!template) return; document.getElementById('payslip-preview-body').replaceChildren(template.content.cloneNode(true)); openModal('payslip-preview-modal'); });
})();
</script>
@endpush
@endif

@if($selectedPeriod)
@push('scripts')
<script>
(() => {
    const tabs = document.querySelectorAll('[data-payslip-tab]');
    const panels = document.querySelectorAll('[data-payslip-panel]');
    tabs.forEach(tab => tab.addEventListener('click', () => {
        tabs.forEach(item => { const selected = item === tab; item.classList.toggle('btn-primary', selected); item.classList.toggle('btn-secondary', !selected); item.setAttribute('aria-pressed', String(selected)); });
        panels.forEach(panel => panel.classList.toggle('hidden', panel.dataset.payslipPanel !== tab.dataset.payslipTab));
    }));
})();
</script>
@endpush
@endif

@push('scripts')
<script>
(() => {
    const root = document.getElementById('payslip-period-dropdown');
    const trigger = document.getElementById('payslip-period-trigger');
    const menu = document.getElementById('payslip-period-options');
    if (!root || !trigger || !menu) return;
    const close = () => { menu.classList.add('hidden'); trigger.setAttribute('aria-expanded', 'false'); };
    trigger.addEventListener('click', () => { const open = menu.classList.toggle('hidden') === false; trigger.setAttribute('aria-expanded', String(open)); });
    document.addEventListener('click', event => { if (!root.contains(event.target)) close(); });
    root.addEventListener('keydown', event => { if (event.key === 'Escape') { close(); trigger.focus(); } });
})();
</script>
@endpush

