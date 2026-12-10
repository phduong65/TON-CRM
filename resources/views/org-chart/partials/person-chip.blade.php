@php $e = $p['employee']; @endphp
<div class="inline-flex items-center gap-2 rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-2.5 py-1.5 {{ $e->is_active ? '' : 'opacity-60' }}">
    <x-employee-avatar :employee="$e" size="w-7 h-7" />
    <div class="leading-tight min-w-0">
        <p class="text-sm font-medium text-slate-800 dark:text-slate-100 truncate">
            @canany(['view-employees', 'view-hr-profiles'])<a href="{{ route('employees.show', $e) }}" data-employee-drawer class="hover:text-pcrm-600 hover:underline">{{ $e->name }}</a>@else{{ $e->name }}@endcanany
            @if($p['badge'])
                <span class="badge badge-info ml-1">{{ $p['badge'] }}</span>
            @endif
            @if(! $e->is_active)
                <span class="badge badge-neutral ml-1">Đã nghỉ{{ $e->resigned_on ? ' '.$e->resigned_on->format('d/m/Y') : '' }}</span>
            @endif
        </p>
        <p class="text-xs text-slate-500 dark:text-slate-400 truncate">{{ $e->code }}@if($p['position']) · {{ $p['position'] }}@endif</p>
    </div>
</div>
