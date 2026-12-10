{{--
    Hộp thoại chuẩn (modal-first). Dựng đúng markup của users/partials/create-modal để tương thích
    modal-layout.js / modal-keys.js (overlay `fixed inset-0` có id > .pcrm-dialog > head + form).

    Props:
      - id:        id overlay (dùng cho openModal/closeModal)             [bắt buộc]
      - title:     tiêu đề
      - sub:       mô tả ngắn dưới tiêu đề
      - icon:      class bootstrap-icons, vd "bi-person-plus"
      - size:      md (mặc định) | lg | xl
      - modal-key: giá trị input ẩn `_modal` (mặc định = id) để mở lại modal khi validate lỗi
      - action / method / form-id: thuộc tính form. method PUT|PATCH|DELETE được spoof qua @method.
                   Bỏ trống action nếu JS gán action lúc mở (modal Sửa/Xoá).
      - submit:    nhãn nút gửi mặc định khi không truyền slot footer (mặc định "Lưu")
    Slots: default = body; `footer` = thay thế cặp nút mặc định (Hủy + Lưu).
    Ví dụ:
      <x-modal id="createBranchModal" title="Thêm chi nhánh" icon="bi-building" :action="route('branches.store')">...fields...</x-modal>
--}}
@props([
    'id',
    'title' => '',
    'sub' => null,
    'icon' => null,
    'size' => 'md',
    'modalKey' => null,
    'action' => null,
    'method' => 'POST',
    'formId' => null,
    'submit' => 'Lưu',
])

@php
    $sizeClass = match ($size) {
        'xl' => 'max-w-5xl',
        'lg' => 'max-w-3xl',
        default => 'max-w-lg',
    };
    $verb = strtoupper($method);
    $titleId = $id . 'Title';
@endphp

<div id="{{ $id }}" {{ $attributes->merge(['class' => 'hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-2 sm:p-4']) }}
     onclick="if(event.target===this)closeModal('{{ $id }}')">
    <div class="pcrm-dialog {{ $sizeClass }}" role="dialog" aria-modal="true" aria-labelledby="{{ $titleId }}">
        <div class="pcrm-dialog-head">
            @if ($icon)
                <span class="pcrm-dialog-icon icon-chip-primary" aria-hidden="true"><i class="bi {{ $icon }}"></i></span>
            @endif
            <div class="min-w-0 flex-1">
                <h3 id="{{ $titleId }}" class="pcrm-dialog-title">{{ $title }}</h3>
                @if ($sub)
                    <p class="pcrm-dialog-sub">{{ $sub }}</p>
                @endif
            </div>
            <button type="button" onclick="closeModal('{{ $id }}')" class="pcrm-dialog-close" aria-label="Đóng">
                <i class="bi bi-x-lg" aria-hidden="true"></i>
            </button>
        </div>

        <form @if ($action !== null) action="{{ $action }}" @endif method="{{ $verb === 'GET' ? 'GET' : 'POST' }}"
              @if ($formId) id="{{ $formId }}" @endif class="pcrm-dialog-form">
            @if ($verb !== 'GET')
                @csrf
                @if (! in_array($verb, ['GET', 'POST'], true))
                    @method($verb)
                @endif
            @endif
            <input type="hidden" name="_modal" value="{{ $modalKey ?? $id }}">

            <div class="pcrm-dialog-body">
                {{ $slot }}
            </div>

            <div class="pcrm-dialog-foot justify-end">
                @if (isset($footer) && $footer->isNotEmpty())
                    {{ $footer }}
                @else
                    <div class="flex items-center gap-2">
                        <button type="button" onclick="closeModal('{{ $id }}')" class="btn-secondary">Hủy</button>
                        <button type="submit" class="btn-primary"><i class="bi bi-check2" aria-hidden="true"></i> {{ $submit }}</button>
                    </div>
                @endif
            </div>
        </form>
    </div>
</div>
