<div class="{{ $wide ?? '' }}">
    <label class="form-label" for="{{ $modalId }}-{{ $field }}">{{ $label }}</label>
    <input id="{{ $modalId }}-{{ $field }}" name="{{ $field }}" class="form-input" type="{{ ($type ?? '') === 'number' ? 'text' : ($type ?? 'text') }}" value="{{ ($type ?? '') === 'number' && is_numeric($values[$field] ?? 0) ? number_format((float)($values[$field] ?? 0), 0, ',', '.') : ($values[$field] ?? '') }}" @if($required ?? false) required @endif @if(($type ?? '') === 'number') inputmode="numeric" pattern="[0-9.]+" data-contract-money @else maxlength="255" @endif>
</div>
