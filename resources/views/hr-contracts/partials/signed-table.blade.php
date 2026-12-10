<div class="overflow-x-auto">
    <table class="table-base min-w-[760px]">
        <thead><tr><x-th-sort column="number" label="Hợp đồng" scope="col" /><x-th-sort column="employee" label="Nhân viên" scope="col" /><x-th-sort column="signed_on" label="Ngày ký" scope="col" /><th class="table-th" scope="col">Bản ký</th><th class="table-th" scope="col">Tình trạng hợp đồng</th><th class="table-th" scope="col">Thao tác</th></tr></thead>
        <tbody>
        @forelse($contracts as $contract)
            @php($fileCount = $contract->files->count() ?: ($contract->file_path ? 1 : 0))
            <tr class="table-tr-hover">
                <td class="table-td"><span class="font-semibold text-slate-900 dark:text-white">{{ $contract->number }}</span><span class="mt-1 block text-xs text-slate-500">{{ $contract->typeLabel() }}</span></td>
                <td class="table-td"><span class="font-semibold">{{ $contract->employee->name }}</span><span class="mt-1 block text-xs text-slate-500">{{ $contract->employee->code }} · {{ $contract->employee->branch?->name ?? 'Chưa có chi nhánh' }}</span></td>
                <td class="table-td whitespace-nowrap">{{ $contract->signed_on?->format('d/m/Y') ?? 'Chưa cập nhật' }}</td>
                <td class="table-td"><span class="badge {{ $fileCount ? 'badge-success' : 'badge-warning' }}">{{ $fileCount ? $fileCount.' tệp đã lưu' : 'Chưa có bản ký' }}</span></td>
                <td class="table-td"><span class="badge whitespace-nowrap {{ match($contract->statusKey()) {'terminated', 'scheduled' => 'badge-neutral', 'expired' => 'badge-danger', 'expiring' => 'badge-warning', default => 'badge-success'} }}">{{ $contract->statusLabel() }}</span></td>
                <td class="table-td"><button type="button" class="inline-flex items-center gap-1.5 whitespace-nowrap rounded-lg bg-indigo-50 px-3 py-2 text-xs font-semibold text-indigo-800 hover:bg-indigo-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-700 dark:bg-indigo-950 dark:text-indigo-200" onclick="openModal('contract-files-{{ $contract->id }}')"><i class="bi {{ $fileCount ? 'bi-folder2-open' : 'bi-upload' }}" aria-hidden="true"></i> {{ $fileCount ? 'Xem bản ký' : (auth()->user()->can('manage-employee-contracts') ? 'Thêm bản ký' : 'Xem bản ký') }}</button></td>
            </tr>
        @empty
            <tr><td colspan="6"><x-empty-state mascot title="Không tìm thấy hợp đồng phù hợp" hint="Thử thay đổi bộ lọc hoặc tìm kiếm." /></td></tr>
        @endforelse
        </tbody>
    </table>
</div>
