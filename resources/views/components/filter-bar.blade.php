{{--
    Thanh lọc GET chuẩn. Slot mặc định = các field (dùng form-input h-9 text-sm); slot `actions` = nút bên phải
    (mặc định luôn có nút "Lọc"). Props: action (URL, mặc định URL hiện tại).
    Ví dụ:
      <x-filter-bar :action="route('penalties.index')">
          <input type="search" name="search" class="form-input h-9 text-sm" placeholder="Tìm kiếm...">
          <x-slot:actions><a href="{{ route('penalties.index') }}" class="btn-secondary h-9 text-sm">Xóa lọc</a></x-slot:actions>
      </x-filter-bar>
--}}
@props(['action' => null])

<form method="GET" @if ($action) action="{{ $action }}" @endif {{ $attributes->merge(['class' => 'flex flex-wrap items-center gap-2']) }}>
    {{ $slot }}
    <button type="submit" class="btn-secondary h-9 px-3 text-sm"><i class="bi bi-funnel" aria-hidden="true"></i> Lọc</button>
    @if (isset($actions))
        {{ $actions }}
    @endif
</form>
