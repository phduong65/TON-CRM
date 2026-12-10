@php $isThis = old('_modal') === 'createMappingModal'; @endphp
<x-modal id="createMappingModal" title="Thêm ánh xạ lý do → team" sub="Mỗi chi nhánh chỉ có một team cho mỗi lý do" icon="bi-diagram-3"
         :action="route('review-settings.mappings.store')" submit="Thêm">
    <div class="space-y-3">
        <div>
            <label for="createMappingBranch" class="form-label">Chi nhánh <span class="text-red-500">*</span></label>
            <select id="createMappingBranch" name="branch_id" class="form-input" required>
                <option value="">— Chọn —</option>
                @foreach($branches as $b)
                    <option value="{{ $b->id }}" @selected($isThis && (string) old('branch_id') === (string) $b->id)>{{ $b->name }}</option>
                @endforeach
            </select>
            @if($isThis) @error('branch_id') <p class="form-error">{{ $message }}</p> @enderror @endif
        </div>
        <div>
            <label for="createMappingReason" class="form-label">Lý do <span class="text-red-500">*</span></label>
            <select id="createMappingReason" name="reason_category" class="form-input" required>
                <option value="">— Chọn —</option>
                @foreach($reasonLabels as $k => $label)
                    <option value="{{ $k }}" @selected($isThis && old('reason_category') === $k)>{{ $label }}</option>
                @endforeach
            </select>
            @if($isThis) @error('reason_category') <p class="form-error">{{ $message }}</p> @enderror @endif
        </div>
        <div>
            <label for="createMappingTeam" class="form-label">Team chịu điểm <span class="text-red-500">*</span></label>
            <select id="createMappingTeam" name="team_id" class="form-input" required>
                <option value="">— Chọn —</option>
                @foreach($teams as $t)
                    <option value="{{ $t->id }}" data-branch="{{ $t->branch_id }}" @selected($isThis && (string) old('team_id') === (string) $t->id)>{{ $t->name }}</option>
                @endforeach
            </select>
            @if($isThis) @error('team_id') <p class="form-error">{{ $message }}</p> @enderror @endif
        </div>
    </div>
</x-modal>
