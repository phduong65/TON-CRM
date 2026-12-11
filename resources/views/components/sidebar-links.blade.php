{{-- Danh sách link mục con của một nhóm menu. Tham số: $items (từ SidebarMenu::forUser). Dùng chung cho sidebar-menu (panel mobile) và sidebar desktop (rail + panel). --}}
@foreach ($items as $item)
    <a href="{{ $item['url'] }}" @if($item['newtab']) target="_blank" rel="noopener" @endif @if($item['active']) aria-current="page" @endif
        class="sidebar-link {{ $item['active'] ? 'sidebar-link-active' : 'sidebar-link-inactive' }}">
        <i class="bi {{ $item['icon'] }} text-base" aria-hidden="true"></i>
        <span @class(['flex-1' => $item['badge_type']])>{{ $item['label'] }}</span>
        @if ($item['badge_type'] === 'notifications' && $item['badge'] > 0)
            <span class="inline-flex items-center justify-center min-w-[18px] h-[18px] px-1 text-[10px] font-bold rounded-full bg-red-500 text-white leading-none">{{ $item['badge'] > 99 ? '99+' : $item['badge'] }}</span>
        @elseif ($item['badge_type'] === 'alerts' && $item['badge'] > 0)
            <span class="inline-flex items-center justify-center min-w-[18px] h-[18px] px-1 text-[10px] font-bold rounded-full bg-amber-500 text-white leading-none" aria-label="{{ $item['badge'] }} cảnh báo ca cần xử lý">{{ $item['badge'] > 99 ? '99+' : $item['badge'] }}</span>
        @elseif ($item['badge_type'] === 'redzone' && $item['badge'] > 0)
            <span class="inline-flex items-center justify-center px-1.5 py-0.5 text-[10px] font-bold rounded-full bg-red-500 text-white">{{ $item['badge'] }}</span>
        @endif
    </a>
@endforeach
