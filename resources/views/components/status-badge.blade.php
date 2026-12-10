{{--
    Badge trạng thái chuẩn. Props: status (pending|approved|rejected|cancelled|inactive|active|...), label (ghi đè nhãn).
    Trạng thái lạ → badge-neutral với nhãn = chính giá trị status.
    Ví dụ: <x-status-badge :status="$penalty->status" />   hoặc   <x-status-badge status="approved" label="Đã chi" />
--}}
@props(['status' => null, 'label' => null])

@php
    $map = [
        'pending'   => ['Chờ duyệt', 'badge-warning', 'bi-clock'],
        'approved'  => ['Đã duyệt', 'badge-success', 'bi-check-circle-fill'],
        'rejected'  => ['Từ chối', 'badge-danger', 'bi-x-circle-fill'],
        'cancelled' => ['Đã hủy', 'badge-neutral', 'bi-slash-circle'],
        'inactive'  => ['Ngừng hoạt động', 'badge-neutral', 'bi-pause-circle'],
        'active'    => ['Hoạt động', 'badge-success', 'bi-check-circle-fill'],
    ];
    $key = strtolower((string) $status);
    [$text, $class, $icon] = $map[$key] ?? [(string) $status, 'badge-neutral', 'bi-info-circle'];
@endphp
<span {{ $attributes->merge(['class' => $class]) }}><i class="bi {{ $icon }}" aria-hidden="true"></i> {{ $label ?? $text }}</span>
