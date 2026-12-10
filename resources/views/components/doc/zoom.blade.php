{{-- Nhóm thu phóng trang A4 dùng chung. Logic: public/js/doc-zoom.js (gắn theo [data-doczoom] bao quanh thanh + khung). --}}
<div {{ $attributes->merge(['class' => 'doc-zoom']) }} role="group" aria-label="Thu phóng văn bản">
    <button type="button" class="ce-tool" data-doczoom-act="out" title="Thu nhỏ" aria-label="Thu nhỏ"><i class="bi bi-zoom-out" aria-hidden="true"></i></button>
    <span class="doc-zoom-label" data-doczoom-label aria-live="polite">100%</span>
    <button type="button" class="ce-tool" data-doczoom-act="in" title="Phóng to" aria-label="Phóng to"><i class="bi bi-zoom-in" aria-hidden="true"></i></button>
    <button type="button" class="ce-tool" data-doczoom-act="fit" title="Vừa chiều rộng khung" aria-label="Vừa chiều rộng khung"><i class="bi bi-arrows-angle-expand" aria-hidden="true"></i><span class="hidden xl:inline">Vừa khung</span></button>
    <button type="button" class="ce-tool" data-doczoom-act="100" title="Cỡ thật (100%)" aria-label="Cỡ thật 100%">100%</button>
</div>
