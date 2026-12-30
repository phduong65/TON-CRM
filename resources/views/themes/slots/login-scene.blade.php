@php
    use App\Support\HolidayScene;
    use App\Support\NewYearSaigonScene;

    // $holiday: kết quả HolidayScene::for(); null nghĩa là cảnh pháo hoa Sài Gòn dịp Tết Dương lịch
    $holiday = $holiday ?? null;
    [$dir, $scripts] = $holiday ? ['holiday-scene', HolidayScene::SCRIPTS] : ['new-year-saigon', NewYearSaigonScene::SCRIPTS];
    $image = $holiday['image'] ?? NewYearSaigonScene::POSTER;
    [$focusX, $focusY] = $holiday['focus'] ?? [50, 72];
@endphp
{{-- Cảnh động trang đăng nhập: ảnh tĩnh nằm dưới, canvas phủ lên khi chạy được.
     Trang có hai khung (cột trái máy bàn, đầu trang điện thoại); login-scene.js chỉ chạy khung đang hiện. --}}
@once
    <style>
        .login-scene { background: var(--theme-accent, #0f1d42); overflow: hidden; }
        .login-scene > img, .login-scene > canvas { position: absolute; inset: 0; width: 100%; height: 100%; }
        .login-scene > img { object-fit: cover; }
        .login-scene > canvas { touch-action: pan-y; }
        .login-scene > [hidden] { display: none; }
        .login-scene-pause {
            position: absolute; right: 20px; bottom: 20px; z-index: 2; min-width: 44px; height: 44px; padding: 0 16px;
            display: inline-flex; align-items: center; justify-content: center; gap: 8px; cursor: pointer;
            font-size: 14px; font-weight: 600; color: #fff; background: #101c3ce6; border: 1px solid #c99a42; border-radius: 10px;
        }
        .login-scene-pause:hover { background: #1b2d5c; }
        .login-scene-pause:focus-visible { outline: 3px solid #f4c977; outline-offset: 3px; }
    </style>
@endonce
@foreach([...array_map(fn ($s) => "js/{$dir}/{$s}.js", $scripts), 'js/login-scene.js'] as $script)
    @pushOnce('login-scene-scripts', $script)
        <script src="{{ asset($script) }}?v={{ @filemtime(public_path($script)) }}" defer></script>
    @endPushOnce
@endforeach
<div class="login-scene {{ $sceneClass }}" data-login-scene="{{ $holiday['name'] ?? 'new-year-saigon' }}" data-focus="{{ $focusX }},{{ $focusY }}" @unless($holiday) data-year="{{ NewYearSaigonScene::year($activeTheme) }}" @endunless>
    <img src="{{ asset($image) }}" alt="" loading="lazy" style="object-position: {{ $focusX }}% {{ $focusY }}%;">
    <button type="button" class="login-scene-pause" aria-label="Dừng hình" hidden>
        <i class="bi bi-pause-fill" aria-hidden="true"></i><span>Dừng hình</span>
    </button>
</div>
