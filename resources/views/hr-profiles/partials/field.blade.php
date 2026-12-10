<div class="{{ ($wide ?? false) ? 'sm:col-span-2' : '' }}">
    <label for="{{ $modalId }}-{{ $field }}" class="form-label">{{ $label }}</label>
    <input id="{{ $modalId }}-{{ $field }}" name="{{ $field }}" type="{{ $type ?? 'text' }}" class="form-input" value="{{ $values[$field] ?? '' }}" {{ ($required ?? false) ? 'required' : '' }} @if(($type ?? '') === 'number') min="0" max="99" step="1" @else maxlength="{{ $field === 'address' ? 1000 : ($field === 'reason' ? 500 : ($field === 'phone' ? 20 : 255)) }}" @endif>
</div>
