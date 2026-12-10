<section id="setting-appearance" class="card scroll-mt-24 {{ $activeSection === 'appearance' ? '' : 'hidden' }}" aria-labelledby="appearance-title">
    <div class="card-header">
        <h3 id="appearance-title" class="font-semibold text-slate-900 dark:text-white flex items-center gap-2">
            <i class="bi bi-palette text-pcrm-500" aria-hidden="true"></i> Giao diện & nền lễ hội
        </h3>
    </div>
    <form method="POST" action="{{ route('settings.update') }}" class="card-body space-y-5">
        @csrf
        <p class="text-sm text-slate-500 dark:text-slate-400">Áp dụng cho toàn hệ thống. Chọn riêng kiểu hiển thị của từng thành phần; chế độ tối vẫn dùng nền tối tương ứng.</p>
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            @foreach(['cards' => 'Card / thẻ nội dung', 'sidebar' => 'Sidebar / thanh bên', 'topbar' => 'Topbar / thanh trên'] as $surface => $label)
                <div>
                    <label for="appearance-{{ $surface }}" class="form-label">{{ $label }}</label>
                    <select id="appearance-{{ $surface }}" name="settings[appearance_{{ $surface }}]" class="form-input form-select">
                        @foreach(['theme' => 'Theo chủ đề hiện tại', 'solid' => 'Nền trắng / nền thường', 'glass' => 'Glassy / kính mờ'] as $value => $text)
                            <option value="{{ $value }}" {{ old('settings.appearance_'.$surface, $settings->get('appearance_'.$surface)->value ?? 'theme') === $value ? 'selected' : '' }}>{{ $text }}</option>
                        @endforeach
                    </select>
                    @error('settings.appearance_'.$surface)<p class="mt-1 text-xs text-red-600" role="alert">{{ $message }}</p>@enderror
                </div>
            @endforeach
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm text-slate-700">
                <span class="font-semibold">Nền thường</span>
                <p class="mt-1 text-xs">Nền trắng rõ ràng, phù hợp bảng dữ liệu.</p>
            </div>
            <div class="rounded-xl bg-gradient-to-br from-rose-200 via-amber-100 to-emerald-200 p-2">
                <div class="rounded-lg border border-white/70 bg-white/60 p-2 text-slate-800 backdrop-blur-lg shadow-sm">
                    <span class="font-semibold">Glassy</span>
                    <p class="mt-1 text-xs">Kính mờ trong suốt, thấy nhẹ ảnh nền phía sau.</p>
                </div>
            </div>
        </div>
        <div>
            <label for="appearance-background" class="form-label">Nền trang</label>
            <select id="appearance-background" name="settings[appearance_background]" class="form-input form-select" aria-describedby="appearance-background-help">
                @foreach(['color' => 'Nền màu theo chủ đề', 'holiday' => 'Ảnh tự động theo lễ hội đang kích hoạt'] as $value => $label)
                    <option value="{{ $value }}" {{ old('settings.appearance_background', $settings->get('appearance_background')->value ?? 'color') === $value ? 'selected' : '' }}>{{ $label }}</option>
                @endforeach
                <optgroup label="Chọn ảnh lễ hội cố định">
                    @foreach(\App\Services\Theme\AppearanceService::BACKGROUNDS as $value => $background)
                        <option value="{{ $value }}" {{ old('settings.appearance_background', $settings->get('appearance_background')->value ?? 'color') === $value ? 'selected' : '' }}>{{ $background['label'] }}</option>
                    @endforeach
                </optgroup>
            </select>
            <p id="appearance-background-help" class="mt-2 text-xs text-slate-500 dark:text-slate-400">Ảnh tự động thay đổi theo lịch chủ đề. Khi không có lễ hội hoặc thiếu ảnh, hệ thống dùng nền màu. Bật glassy để thấy ảnh qua các thẻ.</p>
            @error('settings.appearance_background')<p class="mt-1 text-xs text-red-600" role="alert">{{ $message }}</p>@enderror
        </div>
        <div class="pt-4 border-t border-slate-200 dark:border-slate-700">
            <button type="submit" class="btn-primary"><i class="bi bi-floppy" aria-hidden="true"></i> Lưu giao diện</button>
        </div>
    </form>
</section>
