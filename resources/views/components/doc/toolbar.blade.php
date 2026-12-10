{{--
    Thanh công cụ văn bản dùng chung (một thiết kế cho trình soạn mẫu, văn bản hợp đồng, bản xem trước...).
    mode: template = đủ nút + "Điều kiện" (cần popover do trang cung cấp); document = soạn văn bản của 1 hợp đồng; view = chỉ thu phóng.
    Logic soạn: public/js/contract-editor.js (trình soạn mẫu) và public/js/contract-doc-editor.js (văn bản hợp đồng).
--}}
@props(['mode' => 'template', 'id' => 'doc'])
@php $edit = $mode !== 'view'; @endphp
@if($edit)
<div class="ce-toolbar" role="toolbar" aria-label="{{ $edit ? 'Định dạng văn bản' : 'Công cụ xem văn bản' }}" @if($edit) data-editor-toolbar @endif {{ $attributes }}>
    <div class="ce-tool-group">
        <button type="button" class="ce-tool" data-cmd="undo" aria-label="Hoàn tác (Ctrl+Z)" title="Hoàn tác (Ctrl+Z)" disabled><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i></button>
        <button type="button" class="ce-tool" data-cmd="redo" aria-label="Làm lại (Ctrl+Y)" title="Làm lại (Ctrl+Y)" disabled><i class="bi bi-arrow-clockwise" aria-hidden="true"></i></button>
    </div>
    <div class="ce-tool-group">
        <label class="sr-only" for="{{ $id }}-block">Kiểu đoạn</label>
        <select class="ce-select" id="{{ $id }}-block" data-block-select>
            <option value="p">Đoạn thường</option>
            <option value="h1">Tiêu đề 1</option>
            <option value="h2">Tiêu đề 2</option>
            <option value="h3">Tiêu đề 3</option>
        </select>
        <label class="sr-only" for="{{ $id }}-font">Font chữ</label>
        <select class="ce-select ce-select-font" id="{{ $id }}-font" data-font-family title="Font chữ">
            <option value="">Font chữ</option>
            @foreach(\App\Services\Hr\ContractHtmlSanitizer::FONT_FAMILIES as $font)<option value="{{ $font }}" style="font-family: '{{ $font }}'">{{ $font }}</option>@endforeach
        </select>
        <label class="sr-only" for="{{ $id }}-size">Cỡ chữ</label>
        <select class="ce-select" id="{{ $id }}-size" data-font-size>
            <option value="">Cỡ chữ</option>
            @foreach([10, 11, 12, 13, 14, 16, 18, 20, 24, 28] as $size)<option value="{{ $size }}">{{ $size }} pt</option>@endforeach
        </select>
    </div>
    <div class="ce-tool-group">
        <button type="button" class="ce-tool" data-cmd="bold" aria-pressed="false" aria-label="In đậm (Ctrl+B)" title="In đậm (Ctrl+B)"><i class="bi bi-type-bold" aria-hidden="true"></i></button>
        <button type="button" class="ce-tool" data-cmd="italic" aria-pressed="false" aria-label="In nghiêng (Ctrl+I)" title="In nghiêng (Ctrl+I)"><i class="bi bi-type-italic" aria-hidden="true"></i></button>
        <button type="button" class="ce-tool" data-cmd="underline" aria-pressed="false" aria-label="Gạch chân (Ctrl+U)" title="Gạch chân (Ctrl+U)"><i class="bi bi-type-underline" aria-hidden="true"></i></button>
    </div>
    <div class="ce-tool-group" role="group" aria-label="Màu sắc">
        <label class="ce-tool ce-color" title="Màu chữ"><i class="bi bi-fonts" aria-hidden="true"></i><span class="ce-color-bar" data-color-bar="color"></span><input type="color" value="#000000" data-color="color" aria-label="Màu chữ"></label>
        <label class="ce-tool ce-color" title="Màu nền (tô sáng)"><i class="bi bi-highlighter" aria-hidden="true"></i><span class="ce-color-bar" data-color-bar="background-color"></span><input type="color" value="#fff59d" data-color="background-color" aria-label="Màu nền chữ"></label>
        <button type="button" class="ce-tool" data-color-reset aria-label="Xóa màu chữ và màu nền" title="Xóa màu chữ / màu nền"><i class="bi bi-eraser" aria-hidden="true"></i></button>
    </div>
    <div class="ce-tool-group">
        <button type="button" class="ce-tool" data-cmd="align" data-arg="left" aria-pressed="false" aria-label="Căn trái" title="Căn trái"><i class="bi bi-text-left" aria-hidden="true"></i></button>
        <button type="button" class="ce-tool" data-cmd="align" data-arg="center" aria-pressed="false" aria-label="Căn giữa" title="Căn giữa"><i class="bi bi-text-center" aria-hidden="true"></i></button>
        <button type="button" class="ce-tool" data-cmd="align" data-arg="right" aria-pressed="false" aria-label="Căn phải" title="Căn phải"><i class="bi bi-text-right" aria-hidden="true"></i></button>
        <button type="button" class="ce-tool" data-cmd="align" data-arg="justify" aria-pressed="false" aria-label="Căn đều hai bên" title="Căn đều hai bên"><i class="bi bi-justify" aria-hidden="true"></i></button>
    </div>
    <div class="ce-tool-group">
        <button type="button" class="ce-tool" data-cmd="insertUnorderedList" aria-pressed="false" aria-label="Danh sách gạch đầu dòng" title="Danh sách gạch đầu dòng"><i class="bi bi-list-ul" aria-hidden="true"></i></button>
        <button type="button" class="ce-tool" data-cmd="insertOrderedList" aria-pressed="false" aria-label="Danh sách đánh số" title="Danh sách đánh số"><i class="bi bi-list-ol" aria-hidden="true"></i></button>
    </div>
    <div class="ce-tool-group">
        @if($mode === 'template')
        <button type="button" class="ce-tool" data-cmd="condition" aria-pressed="false" aria-label="Đoạn điều kiện" title="Đoạn điều kiện: chỉ in khi trường có giá trị"><i class="bi bi-funnel" aria-hidden="true"></i><span class="hidden xl:inline">Điều kiện</span></button>
        @endif
        <button type="button" class="ce-tool" data-cmd="table" aria-label="Chèn bảng" title="Chèn bảng"><i class="bi bi-table" aria-hidden="true"></i><span class="hidden xl:inline">Bảng</span></button>
    </div>
    <div class="ce-tool-group hidden" role="group" aria-label="Thao tác bảng" data-table-tools>
        <button type="button" class="ce-tool" data-table-action="row-above" aria-label="Thêm hàng phía trên" title="Thêm hàng phía trên"><i class="bi bi-arrow-bar-up" aria-hidden="true"></i></button>
        <button type="button" class="ce-tool" data-table-action="row-below" aria-label="Thêm hàng phía dưới" title="Thêm hàng phía dưới"><i class="bi bi-arrow-bar-down" aria-hidden="true"></i></button>
        <button type="button" class="ce-tool" data-table-action="col-left" aria-label="Thêm cột bên trái" title="Thêm cột bên trái"><i class="bi bi-arrow-bar-left" aria-hidden="true"></i></button>
        <button type="button" class="ce-tool" data-table-action="col-right" aria-label="Thêm cột bên phải" title="Thêm cột bên phải"><i class="bi bi-arrow-bar-right" aria-hidden="true"></i></button>
        <button type="button" class="ce-tool" data-table-action="merge-right" aria-label="Gộp với ô bên phải" title="Gộp với ô bên phải"><i class="bi bi-arrows-collapse-vertical" aria-hidden="true"></i></button>
        <button type="button" class="ce-tool" data-table-action="merge-down" aria-label="Gộp với ô bên dưới" title="Gộp với ô bên dưới"><i class="bi bi-arrows-collapse" aria-hidden="true"></i></button>
        <button type="button" class="ce-tool" data-table-action="row-delete" aria-label="Xóa hàng" title="Xóa hàng"><i class="bi bi-dash-square" aria-hidden="true"></i></button>
        <button type="button" class="ce-tool" data-table-action="col-delete" aria-label="Xóa cột" title="Xóa cột"><i class="bi bi-dash-square-dotted" aria-hidden="true"></i></button>
        <button type="button" class="ce-tool text-red-600" data-table-action="table-delete" aria-label="Xóa bảng" title="Xóa bảng"><i class="bi bi-trash" aria-hidden="true"></i></button>
    </div>
</div>
@endif
