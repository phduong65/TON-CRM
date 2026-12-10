{{-- Phiếu thu hồi cho một nhân viên. $employee, $assignments --}}
@php
    $modalId = 'return-'.$employee->id;
    $isOld = old('_modal') === $modalId;
    $oldIds = $isOld ? array_map('intval', (array) old('assignment_ids', [])) : $assignments->pluck('id')->all();
@endphp
@include('hr.partials.modal-start', ['modalId' => $modalId, 'modalTitle' => 'Lập phiếu thu hồi tài sản', 'modalWidth' => 'max-w-5xl'])
<div class="pcrm-modal-body" data-modal-body>
    <form id="{{ $modalId }}-form" method="POST" enctype="multipart/form-data" action="{{ route('asset-returns.store') }}" class="space-y-5" data-employee="{{ $employee->name }}" data-company="{{ $employee->branch?->name }}">
        @csrf<input type="hidden" name="_modal" value="{{ $modalId }}"><input type="hidden" name="employee_id" value="{{ $employee->id }}"><input type="hidden" name="condition_in" value="Tốt"><input type="hidden" name="print_after" value="0">
        <p class="text-sm text-slate-500">{{ $employee->branch?->name }} · Ghi hiện trạng, tải ảnh từng tài sản, xem trước rồi lưu / in để hai bên ký.</p>
        @if($errors->any() && $isOld)
            <div class="rounded-lg bg-red-50 p-3 text-sm text-red-800 dark:bg-red-950 dark:text-red-200" role="alert">@foreach($errors->all() as $message)<p>{{ $message }}</p>@endforeach</div>
        @endif
        <div><label class="form-label" for="{{ $modalId }}-employee">Thu hồi từ</label><input class="form-input" id="{{ $modalId }}-employee" value="{{ $employee->name }} · {{ $employee->code }} · {{ $employee->team?->name }}" readonly></div>
        <div class="grid gap-4 sm:grid-cols-2">
            <div><label class="form-label" for="{{ $modalId }}-date">Ngày thu hồi</label><input class="form-input" type="date" id="{{ $modalId }}-date" name="returned_on" required max="{{ today()->toDateString() }}" value="{{ $isOld ? old('returned_on') : today()->toDateString() }}"></div>
            <div><label class="form-label" for="{{ $modalId }}-note">Ghi chú chung</label><input class="form-input" id="{{ $modalId }}-note" name="note" maxlength="500" placeholder="Ví dụ: nghỉ việc, đổi máy" value="{{ $isOld ? old('note') : '' }}"></div>
        </div>
        <fieldset>
            <legend class="form-label">Tài sản đang sử dụng – ghi hiện trạng và ảnh từng tài sản</legend>
            <div class="space-y-3">
                @foreach($assignments as $a)
                    @php($original = (float) ($a->asset?->original_value ?? 0))
                    @php($residual = $a->asset?->residualValue() ?? 0)
                    <div class="rounded-xl border border-pcrm-200 bg-pcrm-50/40 p-4 dark:border-slate-600 dark:bg-slate-900/30" data-return-item data-code="{{ $a->asset?->code }}" data-name="{{ $a->asset?->name }}" data-category="{{ $a->asset?->category?->name }}" data-serial="{{ $a->asset?->serial_no }}" data-original="{{ $original }}" data-residual="{{ $residual }}" data-purchase="{{ $a->asset?->purchase_date?->format('d/m/Y') }}">
                        <label class="flex cursor-pointer items-start gap-2 text-sm"><input type="checkbox" class="mt-1" name="assignment_ids[]" value="{{ $a->id }}" @checked(in_array($a->id, $oldIds, true))>
                        <span><strong>{{ $a->asset?->code }} {{ $a->asset?->name }}</strong> <span class="badge badge-neutral">{{ $a->asset?->isDigital() ? 'Phần mềm' : 'Vật lý' }}</span><span class="mt-1 block text-xs text-slate-500">{{ $a->asset?->category?->name }} · S/N {{ $a->asset?->serial_no ?: '—' }} · Nguyên giá {{ $money($original) }} đ · Hiện tại {{ $money($residual) }} đ · Sử dụng từ {{ $a->assigned_on->format('d/m/Y') }}</span></span></label>
                        <div class="mt-3 grid gap-3 sm:grid-cols-[180px_90px_1fr]"><div><label class="form-label" for="{{ $modalId }}-condition-{{ $a->id }}">Tình trạng</label><select class="form-input" id="{{ $modalId }}-condition-{{ $a->id }}" name="conditions[{{ $a->id }}]">@foreach(\App\Models\Asset::CONDITIONS as $c)<option @selected(($isOld ? old('conditions.'.$a->id, 'Tốt') : 'Tốt') === $c)>{{ $c }}</option>@endforeach</select></div><div><label class="form-label" for="{{ $modalId }}-percent-{{ $a->id }}">% còn lại</label><input class="form-input" id="{{ $modalId }}-percent-{{ $a->id }}" type="number" min="0" max="100" name="percentages[{{ $a->id }}]" value="{{ $isOld ? old('percentages.'.$a->id, 100) : 100 }}"></div><div><label class="form-label" for="{{ $modalId }}-description-{{ $a->id }}">Hiện trạng tài sản</label><input class="form-input" id="{{ $modalId }}-description-{{ $a->id }}" name="descriptions[{{ $a->id }}]" maxlength="500" placeholder="Ví dụ: máy chạy tốt, trầy nhẹ góc trái" value="{{ $isOld ? old('descriptions.'.$a->id) : '' }}"></div></div>
                        <div class="mt-4 rounded-lg border border-dashed border-slate-300 bg-white p-3 dark:border-slate-600 dark:bg-slate-800" data-return-photo>
                            <div class="flex flex-wrap items-center gap-3">
                                <div class="grid h-14 w-14 shrink-0 place-items-center overflow-hidden rounded-lg bg-slate-100 text-pcrm-700 dark:bg-slate-700 dark:text-pcrm-200"><i class="bi bi-image text-xl" data-photo-placeholder aria-hidden="true"></i><img class="hidden h-full w-full object-cover" data-photo-preview alt="Ảnh xem trước hiện trạng {{ $a->asset?->name }}"></div>
                                <div class="min-w-0 flex-1"><p class="text-sm font-semibold" data-photo-name>Ảnh hiện trạng</p><p class="mt-1 text-xs text-slate-500" data-photo-info>JPG, PNG hoặc WebP · ảnh trên 5 MB sẽ được nén tự động</p><p class="mt-1 hidden text-xs text-red-700 dark:text-red-300" data-photo-error role="alert"></p></div>
                                <label class="btn-secondary btn-sm cursor-pointer"><i class="bi bi-upload" aria-hidden="true"></i> <span data-photo-action>Chọn ảnh</span><input class="sr-only" type="file" name="photos[{{ $a->id }}]" accept="image/jpeg,image/png,image/webp" data-photo-input></label>
                                <button type="button" class="btn-danger btn-sm hidden" data-photo-remove aria-label="Xóa ảnh hiện trạng"><i class="bi bi-trash" aria-hidden="true"></i> Xóa</button>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        </fieldset>
        <div class="sm:max-w-64"><label class="form-label" for="{{ $modalId }}-after">Sau thu hồi</label>
                <select class="form-input" id="{{ $modalId }}-after" name="status_after">@foreach(['stock' => 'Về kho', 'repair' => 'Đưa đi sửa', 'lost' => 'Báo mất'] as $key => $label)<option value="{{ $key }}" @selected(($isOld ? old('status_after') : 'stock') === $key)>{{ $label }}</option>@endforeach</select></div>
        <p class="text-xs italic text-slate-500">Phiếu ghi: Nếu nhân sự làm mất, hư hỏng thì có trách nhiệm bồi thường theo giá trị tài sản, thiết bị.</p>
    </form>
</div>
<footer class="pcrm-modal-footer" data-modal-footer><button type="button" class="btn-secondary" onclick="closeModal('{{ $modalId }}')">Huỷ</button><button type="button" class="btn-secondary" onclick="previewAssetReturn('{{ $modalId }}')"><i class="bi bi-eye" aria-hidden="true"></i> Xem trước</button><button class="btn-secondary" type="submit" form="{{ $modalId }}-form" onclick="this.form.elements.print_after.value='0'">Lưu phiếu</button><button class="btn-primary" type="submit" form="{{ $modalId }}-form" onclick="this.form.elements.print_after.value='1'"><i class="bi bi-printer" aria-hidden="true"></i> Lưu và in</button></footer>
@include('hr.partials.modal-end')
