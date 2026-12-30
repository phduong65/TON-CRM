@php
    $theme = $activeTheme ?? null;
    if (!$theme || empty($theme['id']) || empty($theme['visual'])) {
        return;
    }
    $visual = $theme['visual'];
    $colors = $theme['colors'] ?? [];
    $accent = $colors['accent'] ?? '#12296A';
    $slug = $theme['slug'] ?? '';
    $animEnabled = !empty($visual['animation']['enabled']);
@endphp

{{-- Seasonal Decoration Container (Bounded to corner / borders, maximum 15-20% coverage) --}}
<div class="pointer-events-none absolute inset-0 overflow-hidden z-0 select-none opacity-90 transition-opacity duration-500" aria-hidden="true">

    @if(\App\Support\NewYearSaigonScene::replaces($theme, 'login_hero_desktop') || \App\Support\HolidayScene::for($theme, 'login_hero_desktop'))
        {{-- Cảnh động bên cạnh đã là trang trí của ngày lễ --}}
    @elseif($slug === 'tet-duong-lich')
        {{-- Gregorian New Year uses its own stars; Lunar New Year lanterns stay separate. --}}
        <div class="absolute top-4 right-6 flex gap-3 opacity-70" style="color: {{ $colors['accentSecondary'] ?? '#C99A42' }}">
            <span class="text-2xl">✦</span><span class="mt-5 text-sm">✧</span><span class="text-lg">✦</span>
        </div>
    @elseif($slug === 'tet-nguyen-dan')
        {{-- Tết: Delicate line-art apricot blossoms & soft red/gold lantern accent in top-right and bottom-left --}}
        <div class="absolute -top-6 -right-6 w-40 h-40 opacity-70 text-amber-500">
            <svg viewBox="0 0 160 160" fill="none" class="w-full h-full">
                <circle cx="120" cy="40" r="18" fill="rgba(245, 158, 11, 0.08)" stroke="currentColor" stroke-width="1.5" stroke-dasharray="2 2"/>
                <path d="M120 22 C115 28, 115 34, 120 40 C125 34, 125 28, 120 22 Z" fill="#EF4444" opacity="0.65"/>
                <path d="M120 40 C115 46, 115 52, 120 58 C125 52, 125 46, 120 40 Z" fill="#EF4444" opacity="0.65"/>
                <path d="M102 40 C108 35, 114 35, 120 40 C114 45, 108 45, 102 40 Z" fill="#F59E0B" opacity="0.75"/>
                <path d="M120 40 C126 35, 132 35, 138 40 C132 45, 126 45, 120 40 Z" fill="#F59E0B" opacity="0.75"/>
                <circle cx="120" cy="40" r="4" fill="#B45309"/>
                {{-- subtle branches --}}
                <path d="M100 20 Q115 35 140 30" stroke="#D97706" stroke-width="1.5" stroke-linecap="round"/>
                <path d="M120 45 Q125 70 145 80" stroke="#D97706" stroke-width="1.2" stroke-linecap="round"/>
            </svg>
        </div>
        <div class="absolute -bottom-8 -left-8 w-44 h-44 opacity-60 text-rose-500">
            <svg viewBox="0 0 160 160" fill="none" class="w-full h-full">
                <path d="M30 140 Q60 110 80 120" stroke="#E11D48" stroke-width="1.5" stroke-linecap="round"/>
                <circle cx="70" cy="115" r="3" fill="#F59E0B"/>
                <circle cx="45" cy="130" r="2.5" fill="#EF4444"/>
            </svg>
        </div>

    @elseif(str_contains($slug, 'quoc-khanh') || str_contains($slug, '2-9') || str_contains($slug, '30-4'))
        {{-- National Days: Elegant ribbon shape & subtle star corner --}}
        <div class="absolute top-0 right-0 w-32 h-32 overflow-hidden pointer-events-none">
            <div class="absolute transform rotate-45 bg-gradient-to-r from-red-600 via-rose-600 to-amber-500 text-white shadow-xs font-semibold py-1 right-[-45px] top-[22px] w-[150px] text-center text-[9px] tracking-widest uppercase">
                🇻🇳 1945 - {{ now()->year }}
            </div>
        </div>

    @elseif(str_contains($slug, 'noel') || str_contains($slug, 'giang-sinh'))
        {{-- A quiet pine and holly corner; the generated banners carry the main artwork. --}}
        <div class="absolute top-2 right-3 w-28 h-28 opacity-60">
            <svg viewBox="0 0 112 112" fill="none" class="w-full h-full">
                <path d="M108 5 C86 22 71 42 59 73" stroke="#044529" stroke-width="2" stroke-linecap="round"/>
                <path d="M93 19 L73 14 M88 26 L102 32 M80 34 L58 29 M75 42 L94 49 M68 53 L48 48 M63 62 L79 70" stroke="#044529" stroke-width="1.6" stroke-linecap="round"/>
                <path d="M75 35 C60 31 49 36 42 49 C54 48 63 46 75 35Z M72 46 C81 38 91 39 98 48 C89 53 80 53 72 46Z" fill="#044529" fill-opacity=".2" stroke="#044529" stroke-opacity=".55"/>
                <circle cx="68" cy="46" r="4.5" fill="#8f0500"/>
                <circle cx="62" cy="52" r="4" fill="#8f0500"/>
                <circle cx="73" cy="54" r="3.6" fill="#8f0500"/>
            </svg>
        </div>

    @elseif(str_contains($slug, 'halloween'))
        {{-- Halloween: mạng nhện góc trên + dơi bay nhẹ (bí ngô đã có trong banner) --}}
        <div class="absolute -top-2 -right-2 w-36 h-36 opacity-70">
            <svg viewBox="0 0 200 200" fill="none" class="w-full h-full" style="transform: scaleX(-1)">
                <g stroke="#7C3AED" stroke-opacity=".45" stroke-width="1.4">
                    <path d="M0 0 L200 30 M0 0 L170 110 M0 0 L110 170 M0 0 L30 200"/>
                    <path d="M40 6 Q36 20 34 34 Q22 36 6 40"/><path d="M80 12 Q70 42 68 68 Q42 72 12 80"/>
                    <path d="M125 19 Q108 66 102 102 Q66 110 19 125"/>
                </g>
                <path d="M100 98 v24" stroke="#7C3AED" stroke-opacity=".5"/>
                <circle cx="100" cy="128" r="7" fill="#1E1B4B"/><circle cx="100" cy="120" r="4.5" fill="#1E1B4B"/>
            </svg>
        </div>
        @foreach ([['top' => '14%', 'left' => '8%', 'w' => 34, 'd' => '0s'], ['top' => '26%', 'left' => '82%', 'w' => 26, 'd' => '1.2s'], ['top' => '8%', 'left' => '55%', 'w' => 22, 'd' => '2.1s']] as $bat)
            <svg viewBox="0 0 120 50" class="absolute {{ $animEnabled ? 'theme-bat' : '' }}" style="top: {{ $bat['top'] }}; left: {{ $bat['left'] }}; width: {{ $bat['w'] }}px; animation-delay: {{ $bat['d'] }}; opacity: .55">
                <path d="M60 18 C56 10 52 10 50 16 C40 4 22 2 0 10 C12 14 16 22 14 30 C22 24 30 26 34 34 C40 26 48 28 52 34 C54 28 56 26 60 26 C64 26 66 28 68 34 C72 28 80 26 86 34 C90 26 98 24 106 30 C104 22 108 14 120 10 C98 2 80 4 70 16 C68 10 64 10 60 18Z" fill="#1E1B4B"/>
            </svg>
        @endforeach
        @if ($animEnabled)
            <style>
                @keyframes theme-bat-fly { 0%,100% { transform: translate(0,0) rotate(-4deg); } 50% { transform: translate(14px,-10px) rotate(6deg); } }
                .theme-bat { animation: theme-bat-fly 4s ease-in-out infinite; }
                @media (prefers-reduced-motion: reduce) { .theme-bat { animation: none; } }
            </style>
        @endif

    @elseif(str_contains($slug, 'phu-nu') || str_contains($slug, '8-3') || str_contains($slug, '20-10'))
        {{-- Women's Day: Soft floral pastel lines --}}
        <div class="absolute top-3 right-4 text-rose-400/40 w-28 h-28">
            <svg viewBox="0 0 100 100" fill="none" class="w-full h-full">
                <circle cx="50" cy="50" r="20" stroke="currentColor" stroke-width="1.2" stroke-dasharray="3 3"/>
                <path d="M50 20 Q55 40 50 50 Q45 40 50 20 Z" fill="rgba(244, 63, 94, 0.15)"/>
                <path d="M50 80 Q55 60 50 50 Q45 60 50 80 Z" fill="rgba(244, 63, 94, 0.15)"/>
                <path d="M20 50 Q40 55 50 50 Q40 45 20 50 Z" fill="rgba(244, 63, 94, 0.15)"/>
                <path d="M80 50 Q60 55 50 50 Q60 45 80 50 Z" fill="rgba(244, 63, 94, 0.15)"/>
            </svg>
        </div>

    @elseif(str_contains($slug, 'sinh-nhat') || str_contains($slug, 'birthday'))
        {{-- Company Birthday: Minimalist festive confetti shapes --}}
        <div class="absolute top-4 right-6 flex gap-2 opacity-50">
            <span class="w-2 h-2 rounded-full bg-amber-400"></span>
            <span class="w-2.5 h-1 rounded-sm bg-blue-500 transform rotate-45"></span>
            <span class="w-1.5 h-3 rounded-full bg-rose-400 transform -rotate-12"></span>
        </div>
    @endif

</div>
