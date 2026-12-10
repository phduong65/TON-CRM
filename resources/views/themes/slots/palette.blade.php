{{--
    Ghi đè bảng màu thương hiệu theo theme lễ đang chạy để màu áp dụng TOÀN BỘ giao diện,
    không chỉ vài nút đọc --theme-accent:
      - Thang màu Tailwind pcrm-* / blue-* (→ colors.accent) và indigo-* (→ colors.accentSecondary)
      - Các mã hex thương hiệu viết thẳng trong class (bg-[#12296A], from-[#0B1F5C], ...)
    Chỉ render khi có theme lễ (không phải default) → giao diện mặc định giữ nguyên.
--}}
@php
    $pTheme = $activeTheme ?? null;
    $pIsDefault = $pTheme && ($pTheme['slug'] ?? 'default') === 'default';
    // Theme lễ luôn ghi đè; theme mặc định chỉ ghi đè khi admin đã chọn màu khác màu gốc.
    $pCustomDefault = $pIsDefault
        && strcasecmp((string) ($pTheme['colors']['accent'] ?? ''), \App\Services\Theme\ThemeResolverService::DEFAULT_ACCENT) !== 0;
    $pOn = $pTheme && ((!empty($pTheme['id']) && !$pIsDefault) || $pCustomDefault);
@endphp
@if ($pOn)
    @php
        $hex = fn($v, $d) => preg_match('/^#[0-9a-fA-F]{3,8}$/', (string) $v) ? $v : $d;
        $acc = $hex($pTheme['colors']['accent'] ?? null, '#12296A');
        $sec = $hex($pTheme['colors']['accentSecondary'] ?? null, $acc);
        $deep = $hex($pTheme['colors']['bannerBg'] ?? null, "color-mix(in srgb, $acc 35%, black)");
        $scale = fn($c) => [
            50 => "color-mix(in srgb, $c 7%, white)",
            100 => "color-mix(in srgb, $c 13%, white)",
            200 => "color-mix(in srgb, $c 26%, white)",
            300 => "color-mix(in srgb, $c 44%, white)",
            400 => "color-mix(in srgb, $c 68%, white)",
            500 => "color-mix(in srgb, $c 86%, white)",
            600 => $c,
            700 => "color-mix(in srgb, $c 84%, black)",
            800 => "color-mix(in srgb, $c 68%, black)",
            900 => "color-mix(in srgb, $c 52%, black)",
            950 => "color-mix(in srgb, $c 36%, black)",
        ];
        // Mã hex thương hiệu viết thẳng trong view → màu tương ứng của theme
        // (dùng cho class arbitrary bg-[#...] và biến --hx-XXXX mà CSS tự viết tham chiếu: var(--hx-XXXX, #XXXX))
        $a = $scale($acc);
        $s2 = $scale($sec);
        $hexMap = [
            '12296A' => $acc, '2563EB' => $acc, '3B82F6' => $a[500], '5C81F6' => $a[500], '60A5FA' => $a[400],
            '93C5FD' => $a[300], 'BFDBFE' => $a[200], 'C7D7FE' => $a[200], 'DBEAFE' => $a[100], 'E9EEFF' => $a[100],
            'EFF6FF' => $a[50], 'EFF4FF' => $a[50], '1D4ED8' => $a[700], '0E2158' => $a[700], '1E40AF' => $a[800],
            '1E3A8A' => $a[800], '0B1F5C' => $deep, '4F46E5' => $s2[600], '6366F1' => $s2[500],
        ];
        $props = ['bg' => 'background-color', 'text' => 'color', 'border' => 'border-color', 'fill' => 'fill', 'stroke' => 'stroke', 'ring' => '--tw-ring-color'];
    @endphp
    <style id="theme-palette">
        :root {
            @foreach ($scale($acc) as $k => $v)--color-pcrm-{{ $k }}: {{ $v }}; --color-blue-{{ $k }}: {{ $v }};
            @endforeach
            @foreach ($scale($sec) as $k => $v)--color-indigo-{{ $k }}: {{ $v }};
            @endforeach
            @foreach ($hexMap as $h => $c)--hx-{{ $h }}: {{ $c }};
            @endforeach
        }
        @php $tint = $hex($pTheme['colors']['bgTint'] ?? null, null); @endphp
        {{-- Nền trang: chỉ ngả theo theme ở giao diện sáng; giao diện tối luôn giữ nền tối --}}
        @if ($tint)
            html:not(.dark) body, html:not(.dark) .bg-\[\#EAF3FF\], html:not(.dark) .bg-\[\#F5F7FB\] { background-color: color-mix(in srgb, {{ $tint }} 75%, #F8FAFC) !important; }
        @endif
        @unless ($pIsDefault)
        html.dark body { background-color: var(--color-slate-900) !important; }
        @endunless

        {{-- Giao diện sáng: đổi toàn bộ class hex thương hiệu --}}
        @foreach ($hexMap as $h => $c)
            @foreach ($props as $u => $prop)
                html:not(.dark) .{{ $u }}-\[\#{{ $h }}\], html:not(.dark) .hover\:{{ $u }}-\[\#{{ $h }}\]:hover { {{ $prop }}: {{ $c }} !important; }
            @endforeach
            html:not(.dark) .from-\[\#{{ $h }}\] { --tw-gradient-from: {{ $c }} !important; }
            html:not(.dark) .via-\[\#{{ $h }}\] { --tw-gradient-via: {{ $c }} !important; }
            html:not(.dark) .to-\[\#{{ $h }}\] { --tw-gradient-to: {{ $c }} !important; }
        @endforeach

        {{-- Giao diện tối: chỉ đổi màu nhấn đậm (nút, viền, icon nền). Không đụng chữ / nền nhạt / navy đậm để
             các biến thể dark: của Tailwind vẫn có hiệu lực. Không dùng !important. --}}
        @foreach (['12296A', '2563EB', '3B82F6', '5C81F6', '1D4ED8', '0E2158', '4F46E5', '6366F1'] as $h)
            html.dark .bg-\[\#{{ $h }}\]:not([class*="dark:bg-"]) { background-color: {{ $hexMap[$h] }}; }
            html.dark .border-\[\#{{ $h }}\]:not([class*="dark:border-"]) { border-color: {{ $hexMap[$h] }}; }
            html.dark .from-\[\#{{ $h }}\]:not([class*="dark:from-"]) { --tw-gradient-from: {{ $hexMap[$h] }}; }
            html.dark .to-\[\#{{ $h }}\]:not([class*="dark:to-"]) { --tw-gradient-to: {{ $hexMap[$h] }}; }
        @endforeach
    </style>
@endif
