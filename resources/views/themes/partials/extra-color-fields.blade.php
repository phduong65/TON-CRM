@php
    $extraColorFields = [
        ['id' => 'Secondary', 'input' => 'accent_secondary_color', 'key' => 'accentSecondary', 'label' => 'Màu phụ (card, điểm nhấn)', 'default' => '#4F46E5'],
        ['id' => 'Contrast', 'input' => 'accent_contrast_color', 'key' => 'accentContrast', 'label' => 'Màu chữ trên nút chính', 'default' => '#FFFFFF'],
        ['id' => 'Tint', 'input' => 'bg_tint', 'key' => 'bgTint', 'label' => 'Màu nền trang', 'default' => 'transparent'],
        ['id' => 'Banner', 'input' => 'banner_bg_color', 'key' => 'bannerBg', 'label' => 'Màu nền banner', 'default' => '#0B1F5C'],
        ['id' => 'BadgeBg', 'input' => 'badge_bg_color', 'key' => 'badgeBg', 'label' => 'Màu nền nhãn sự kiện', 'default' => '#DBEAFE'],
        ['id' => 'BadgeText', 'input' => 'badge_text_color', 'key' => 'badgeText', 'label' => 'Màu chữ nhãn sự kiện', 'default' => '#1E3A8A'],
        ['id' => 'Highlight', 'input' => 'highlight_color', 'key' => 'highlight', 'label' => 'Màu chữ nổi bật trên banner', 'default' => '#FDE68A'],
    ];
@endphp

<div class="mt-4 border-t border-slate-100 dark:border-slate-700/80 pt-4">
    <p class="mb-3 text-xs font-semibold text-slate-600 dark:text-slate-300">Bảng màu chi tiết</p>
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        @foreach ($extraColorFields as $field)
            @php
                $inputId = $mode . $field['id'];
                $value = old($field['input'], $field['default']);
                $pickerValue = preg_match('/^#[0-9a-fA-F]{6}$/', $value) ? $value : '#fffbe9';
            @endphp
            <div>
                <label for="{{ $inputId }}" class="form-label">{{ $field['label'] }}</label>
                <div class="flex items-center gap-3">
                    <input type="color" id="{{ $inputId }}Picker" value="{{ $pickerValue }}"
                           aria-label="Chọn {{ $field['label'] }}"
                           oninput="document.getElementById('{{ $inputId }}').value = this.value"
                           class="w-10 h-10 rounded-xl border border-slate-200 dark:border-slate-700 cursor-pointer p-0.5 bg-white dark:bg-slate-800">
                    <input type="text" name="{{ $field['input'] }}" id="{{ $inputId }}" value="{{ $value }}"
                           data-theme-color-key="{{ $field['key'] }}" data-default="{{ $field['default'] }}"
                           oninput="if (/^#[0-9a-fA-F]{6}$/.test(this.value)) document.getElementById('{{ $inputId }}Picker').value = this.value"
                           class="form-input min-w-0 flex-1 text-sm font-mono" placeholder="{{ $field['default'] }}">
                </div>
                @error($field['input']) <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>
        @endforeach
    </div>
    <p class="mt-2 text-xs text-slate-500 dark:text-slate-400">Nhập mã Hex. Màu nền trang có thể dùng <code>transparent</code>.</p>
</div>
