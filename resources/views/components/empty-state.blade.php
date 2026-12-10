{{--
    Trạng thái rỗng. Slot mặc định = nút hành động (tuỳ chọn).
    Props: icon (bi-*), title, hint, compact (dùng trong ô bảng — gọn hơn).
    Ví dụ:
      <x-empty-state icon="bi-inbox" title="Chưa có phiếu phạt" hint="Phiếu mới sẽ hiện ở đây">
          <a href="#" class="btn-primary">Tạo phiếu</a>
      </x-empty-state>
--}}
@props(['icon' => 'bi-inbox', 'title' => 'Chưa có dữ liệu', 'hint' => null, 'compact' => false, 'mascot' => false])

<div {{ $attributes->merge(['class' => 'flex flex-col items-center justify-center text-center ' . ($compact ? 'py-6 px-4' : 'py-12 px-6')]) }}>
    @if ($mascot)
        <x-mascot pose="search" class="h-24 w-24" />
    @else
        <span class="icon-chip icon-chip-neutral rounded-full {{ $compact ? '' : 'icon-chip-lg' }}" aria-hidden="true">
            <i class="bi {{ $icon }}"></i>
        </span>
    @endif
    <p class="mt-3 text-sm font-medium text-slate-800 dark:text-slate-100">{{ $title }}</p>
    @if ($hint)
        <p class="mt-1 text-xs text-slate-500 dark:text-slate-400 max-w-xs">{{ $hint }}</p>
    @endif
    @if (! $slot->isEmpty())
        <div class="{{ $compact ? 'mt-3' : 'mt-4' }} flex flex-wrap items-center justify-center gap-2">{{ $slot }}</div>
    @endif
</div>
