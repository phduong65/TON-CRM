@php
    $sidebarUser = auth()->user();
    $sidebarUnread = \App\Models\Notification::where('user_id', $sidebarUser->id)->whereNull('read_at')->count();
@endphp
<details class="sidebar-account relative shrink-0 border-t border-slate-200 p-2 dark:border-slate-700">
    <summary class="flex cursor-pointer list-none items-center gap-2 rounded-lg p-2 hover:bg-slate-100 dark:hover:bg-slate-700" aria-label="Tài khoản {{ $sidebarUser->name }}">
        @if($sidebarUser->avatar)
            <img src="{{ asset($sidebarUser->avatar) }}" alt="" class="h-9 w-9 shrink-0 rounded-full object-cover">
        @else
            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-pcrm-100 text-sm font-bold text-pcrm-700 dark:bg-pcrm-900/50 dark:text-pcrm-400">{{ mb_strtoupper(mb_substr($sidebarUser->name, 0, 2)) }}</span>
        @endif
        <span class="sidebar-account-label min-w-0 flex-1">
            <span class="block truncate text-xs font-semibold text-slate-800 dark:text-slate-200">{{ $sidebarUser->name }}</span>
            <span class="block truncate text-[11px] text-slate-500 dark:text-slate-400">{{ $sidebarUser->email }}</span>
        </span>
        @if($sidebarUnread > 0)<span class="rounded-full bg-red-600 px-1.5 text-[10px] font-bold text-white">{{ $sidebarUnread > 99 ? '99+' : $sidebarUnread }}</span>@endif
        <i class="sidebar-account-label bi bi-chevron-up text-xs text-slate-400" aria-hidden="true"></i>
    </summary>
    <div class="account-popover absolute bottom-full left-2 z-50 mb-2 w-60 rounded-2xl border border-slate-200 bg-white p-2 text-sm shadow-xl dark:border-slate-700 dark:bg-slate-800">
        <div class="account-popover-header">
            @if($sidebarUser->avatar)
                <img src="{{ asset($sidebarUser->avatar) }}" alt="" class="account-popover-avatar object-cover">
            @else
                <span class="account-popover-avatar">{{ mb_strtoupper(mb_substr($sidebarUser->name, 0, 2)) }}</span>
            @endif
            <span class="min-w-0"><strong class="block truncate">{{ $sidebarUser->name }}</strong><span class="block truncate">{{ $sidebarUser->email }}</span></span>
        </div>
        <a href="{{ route('profile.show') }}" class="flex items-center gap-3 rounded-lg px-3 py-2 text-slate-700 hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-slate-700"><i class="bi bi-person"></i> Hồ sơ của tôi</a>
        <a href="{{ route('notifications.index') }}" class="flex items-center gap-3 rounded-lg px-3 py-2 text-slate-700 hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-slate-700"><i class="bi bi-bell"></i> Thông báo @if($sidebarUnread > 0)<span class="ml-auto text-xs text-red-600">{{ $sidebarUnread }}</span>@endif</a>
        @can('checkin-attendance')
            <a href="{{ route('profile.settings') }}" class="flex items-center gap-3 rounded-lg px-3 py-2 text-slate-700 hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-slate-700"><i class="bi bi-gear"></i> Cài đặt cá nhân</a>
        @endcan
        @can('manage-settings')
            <a href="{{ route('settings.index') }}" class="flex items-center gap-3 rounded-lg px-3 py-2 text-slate-700 hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-slate-700"><i class="bi bi-sliders"></i> Cài đặt hệ thống</a>
        @endcan
        @can('view-activity-log')
            <a href="{{ route('activity.log') }}" class="flex items-center gap-3 rounded-lg px-3 py-2 text-slate-700 hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-slate-700"><i class="bi bi-clipboard-data"></i> Nhật ký hoạt động</a>
        @endcan
        <form class="account-popover-divider" action="{{ route('theme.toggle') }}" method="POST">@csrf<button type="submit" class="flex w-full items-center gap-3 rounded-lg px-3 py-2 text-left text-slate-700 hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-slate-700"><i class="bi {{ $sidebarUser->theme === 'dark' ? 'bi-sun' : 'bi-moon' }}"></i> {{ $sidebarUser->theme === 'dark' ? 'Giao diện sáng' : 'Giao diện tối' }}</button></form>
        @if($accountVariant === 'desktop')
            <button id="pushEnableBtn" onclick="enablePushNotifications()" class="hidden w-full items-center gap-3 rounded-lg px-3 py-2 text-left text-slate-700 hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-slate-700"><i class="bi bi-bell-slash"></i> Bật thông báo trình duyệt</button>
        @endif
        <form class="account-popover-divider account-popover-logout" action="{{ route('logout') }}" method="POST">@csrf<button type="submit" class="flex w-full items-center gap-3 rounded-lg px-3 py-2 text-left text-red-600 hover:bg-red-50 dark:text-red-400 dark:hover:bg-red-900/20"><i class="bi bi-box-arrow-right"></i> Đăng xuất</button></form>
    </div>
</details>
