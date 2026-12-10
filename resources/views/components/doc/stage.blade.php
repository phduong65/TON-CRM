{{-- Khung cuộn + trang A4 dùng chung cho mọi nơi xem/soạn văn bản; nhóm thu phóng nằm nổi ở góc trên bên phải của khung. Thuộc tính truyền vào áp cho trang (data-*, contenteditable, id…). --}}
<div class="doc-stage-wrap">
    <x-doc.zoom class="doc-zoom-float" />
    <div class="ce-scroll contract-a4-stage doc-stage" data-doczoom-stage>
        <div {{ $attributes->merge(['class' => 'contract-a4 contract-paper', 'data-doczoom-paper' => '', 'spellcheck' => 'false']) }}>{{ $slot }}</div>
    </div>
</div>
