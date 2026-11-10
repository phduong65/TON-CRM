@props([
    'type' => 'primary', // 'primary' (logo ngang đầy đủ) hoặc 'submark' (chỉ biểu tượng)
    'class' => '',
])

@php
    $base = $type === 'submark' ? 'assets/images/logos/tonhrm-mark' : 'assets/images/logos/tonhrm-logo';
    $default = $type === 'submark' ? 'w-9 h-9' : 'h-9 w-auto';
    // Chỉ dùng kích thước mặc định khi class truyền vào chưa tự đặt chiều cao (h-*)
    $size = trim(preg_match('/(^|\s)h-/', $class) ? $class : $default . ' ' . $class);
@endphp

{{-- Hai bản ảnh: chữ navy cho nền sáng, chữ trắng cho dark mode --}}
<img src="{{ asset($base . '.webp') }}" alt="TonHRM" class="select-none object-contain shrink-0 dark:hidden {{ $size }}" loading="eager" decoding="async">
<img src="{{ asset($base . '-dark.webp') }}" alt="" aria-hidden="true" class="select-none object-contain shrink-0 hidden dark:block {{ $size }}" loading="eager" decoding="async">
