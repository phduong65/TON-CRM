@php $isThis = old('_modal') === 'editMappingModal'; @endphp
<x-modal id="editMappingModal" title="Sửa ánh xạ lý do → team" sub="Team phải thuộc đúng chi nhánh" icon="bi-pencil-square"
         method="PUT" form-id="editMappingForm" submit="Cập nhật">
    <input type="hidden" name="_edit_id" value="{{ $isThis ? old('_edit_id') : '' }}">
    <div class="space-y-3">
        <div>
            <label for="editMappingBranch" class="form-label">Chi nhánh <span class="text-red-500">*</span></label>
            <select id="editMappingBranch" name="branch_id" class="form-input" required>
                @foreach($branches as $b)
                    <option value="{{ $b->id }}">{{ $b->name }}</option>
                @endforeach
            </select>
            @if($isThis) @error('branch_id') <p class="form-error">{{ $message }}</p> @enderror @endif
        </div>
        <div>
            <label for="editMappingReason" class="form-label">Lý do <span class="text-red-500">*</span></label>
            <select id="editMappingReason" name="reason_category" class="form-input" required>
                @foreach($reasonLabels as $k => $label)
                    <option value="{{ $k }}">{{ $label }}</option>
                @endforeach
            </select>
            @if($isThis) @error('reason_category') <p class="form-error">{{ $message }}</p> @enderror @endif
        </div>
        <div>
            <label for="editMappingTeam" class="form-label">Team chịu điểm <span class="text-red-500">*</span></label>
            <select id="editMappingTeam" name="team_id" class="form-input" required>
                <option value="">— Chọn —</option>
                @foreach($teams as $t)
                    <option value="{{ $t->id }}" data-branch="{{ $t->branch_id }}">{{ $t->name }}</option>
                @endforeach
            </select>
            @if($isThis) @error('team_id') <p class="form-error">{{ $message }}</p> @enderror @endif
        </div>
    </div>
</x-modal>
