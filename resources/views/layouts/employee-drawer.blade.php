<!DOCTYPE html>
<html lang="vi" class="{{ auth()->user()?->theme === 'dark' ? 'dark' : '' }}">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}"><title>@yield('title')</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('styles')
</head>
<body class="bg-slate-50 text-slate-900 dark:bg-slate-950 dark:text-slate-100">
    <header class="bg-pcrm-800 px-5 py-5 text-white sm:px-6">
        <div class="flex flex-wrap items-center gap-4"><span class="rounded-full ring-2 ring-white/30"><x-employee-avatar :employee="$employee" size="w-12 h-12" /></span><div class="min-w-0 flex-1"><div class="flex flex-wrap items-center gap-2"><h1 class="text-lg font-bold leading-tight">{{ $employee->name }}</h1><span class="rounded-full bg-white/15 px-2 py-1 text-xs font-semibold">{{ $employee->is_active ? 'Đang làm việc' : 'Đã nghỉ việc' }}</span></div><p class="mt-1.5 text-sm text-white/75">{{ $employee->code }} · {{ $employee->position?->name ?? 'Chưa có chức danh' }} · {{ $employee->branch?->name ?? 'Chưa có chi nhánh' }}</p></div><a href="{{ route('employees.show', $employee) }}" target="_top" class="inline-flex items-center gap-2 rounded-lg border border-white/30 bg-white/10 px-3 py-2 text-xs font-semibold text-white hover:bg-white/20"><i class="bi bi-box-arrow-up-right" aria-hidden="true"></i> Mở hồ sơ đầy đủ</a></div>
    </header>
    <main class="p-4 sm:p-5">@yield('content')</main>
    @stack('modals') @stack('scripts')
</body>
</html>
