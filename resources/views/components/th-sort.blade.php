{{--
    Tiêu đề cột sort được (design system bảng). Dùng trong <thead><tr>:
        <x-th-sort column="name" label="Tên chi nhánh" />
        <x-th-sort column="employees_count" label="Nhân viên" class="text-center" />
    `column` phải nằm trong whitelist TableSort::apply() của controller. Bấm lần 1 = tăng dần, lần 2 = giảm dần.
    Giữ nguyên các tham số lọc/tìm kiếm; về trang 1 khi đổi sort. Thuộc tính thêm (data-mcard-title...) áp lên <th>.
--}}
@props(['column', 'label', 'class' => ''])
@php
    $state = request()->attributes->get('table_sort') ?? ['sort' => request()->query('sort'), 'dir' => request()->query('dir') === 'desc' ? 'desc' : 'asc'];
    $active = ($state['sort'] ?? null) === $column;
    $dir = $active ? $state['dir'] : null;
    $next = $active && $dir === 'asc' ? 'desc' : 'asc';
    $url = request()->fullUrlWithQuery(['sort' => $column, 'dir' => $next, 'page' => null]);
    $center = str_contains($class, 'text-center');
    $right = str_contains($class, 'text-right');
@endphp
<th {{ $attributes->merge(['class' => 'table-th '.$class]) }} aria-sort="{{ $active ? ($dir === 'desc' ? 'descending' : 'ascending') : 'none' }}">
    <a href="{{ $url }}" class="th-sort-link {{ $active ? 'is-active' : '' }} {{ $center ? 'justify-center' : ($right ? 'justify-end' : '') }}" title="Sắp xếp theo {{ \Illuminate\Support\Str::lower($label) }}">
        <span>{{ $label }}</span>
        <i class="bi {{ $active ? ($dir === 'desc' ? 'bi-arrow-down' : 'bi-arrow-up') : 'bi-arrow-down-up' }} th-sort-icon" aria-hidden="true"></i>
    </a>
</th>
