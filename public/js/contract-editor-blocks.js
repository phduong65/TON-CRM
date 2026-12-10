/*
 * Trình soạn mẫu hợp đồng — định dạng khối: kiểu đoạn (p/h1/h2/h3), căn lề, cỡ chữ, đoạn điều kiện (data-if).
 * Phần thuần (kiểm thử Node): FONT_SIZES, BLOCK_TAGS, ALIGNS, fontSizeStyle, isBlockTag, normalizeAlign.
 * Phần DOM dùng Selection/Range trực tiếp (không dùng execCommand) để HTML ra luôn nằm trong danh sách cho phép
 * của ContractHtmlSanitizer: thẻ p/h1-h3/li/td/th/div, style text-align và font-size (pt).
 */
(function (root, factory) {
    if (typeof module === 'object' && module.exports) {
        module.exports = factory();
    } else {
        root.ContractEditorBlocks = factory();
    }
})(typeof self !== 'undefined' ? self : this, function () {
    'use strict';

    var FONT_SIZES = [10, 11, 12, 13, 14, 16, 18, 20, 24, 28];
    var FONT_FAMILIES = ['Times New Roman', 'Arial', 'Calibri', 'Cambria', 'Tahoma', 'Verdana'];
    var BLOCK_TAGS = ['p', 'h1', 'h2', 'h3'];
    var ALIGNS = ['left', 'center', 'right', 'justify'];
    var LEAF = 'p,h1,h2,h3,li,td,th';

    function fontSizeStyle(size) {
        var n = parseInt(size, 10);
        return FONT_SIZES.indexOf(n) === -1 ? '' : 'font-size:' + n + 'pt';
    }

    /** Tên font đầu tiên trong danh sách CSS (bỏ nháy), khớp không phân biệt hoa thường với FONT_FAMILIES; ngoài danh sách → ''. */
    function normalizeFont(value) {
        var first = String(value || '').split(',')[0].replace(/^[\s"']+|[\s"']+$/g, '').toLowerCase();
        for (var i = 0; i < FONT_FAMILIES.length; i++) {
            if (FONT_FAMILIES[i].toLowerCase() === first) {
                return FONT_FAMILIES[i];
            }
        }
        return '';
    }

    function fontFamilyStyle(name) {
        var font = normalizeFont(name);
        return font ? 'font-family:' + font : '';
    }

    function isBlockTag(tag) {
        return BLOCK_TAGS.indexOf(String(tag || '').toLowerCase()) !== -1;
    }

    function normalizeAlign(value) {
        var v = String(value || '').toLowerCase().trim();
        return ALIGNS.indexOf(v) === -1 ? 'left' : v;
    }

    // ── DOM ─────────────────────────────────────────────────────────────

    /** Bọc chữ/thẻ inline nằm trực tiếp dưới trang vào <p> để mọi nội dung đều thuộc một khối. */
    function ensureParagraphs(page) {
        var doc = page.ownerDocument;
        var pending = null;
        Array.prototype.slice.call(page.childNodes).forEach(function (node) {
            var block = node.nodeType === 1 && /^(P|H1|H2|H3|H4|DIV|UL|OL|TABLE)$/.test(node.nodeName);
            if (block) {
                pending = null;
                return;
            }
            if (node.nodeType === 3 && !node.data.trim() && !pending) {
                page.removeChild(node);
                return;
            }
            if (!pending) {
                pending = doc.createElement('p');
                page.insertBefore(pending, node);
            }
            pending.appendChild(node);
        });
        if (!page.firstChild) {
            var p = doc.createElement('p');
            p.appendChild(doc.createElement('br'));
            page.appendChild(p);
        }
    }

    function selectionRange(page) {
        var selection = page.ownerDocument.getSelection();
        if (!selection || selection.rangeCount === 0) {
            return null;
        }
        var range = selection.getRangeAt(0);
        return page.contains(range.commonAncestorContainer) ? range : null;
    }

    function elementOf(node) {
        return node && node.nodeType === 1 ? node : (node ? node.parentElement : null);
    }

    /** Phần tử chứa ký tự đầu tiên của vùng chọn (đi xuống thẻ con nếu vùng chọn bắt đầu ở mép một phần tử); con trỏ thì lấy nơi đặt con trỏ. */
    function startElement(range) {
        if (!range) {
            return null;
        }
        var node = range.startContainer;
        if (!range.collapsed) {
            while (node.nodeType === 1 && node.childNodes[node === range.startContainer ? range.startOffset : 0]) {
                node = node.childNodes[node === range.startContainer ? range.startOffset : 0];
            }
        }
        return elementOf(node);
    }

    /** Các khối lá (p/h/li/td/th) giao với vùng chọn, theo thứ tự tài liệu. */
    function leafBlocks(page, range) {
        if (!range) {
            return [];
        }
        var startLeaf = elementOf(range.startContainer).closest(LEAF);
        var all = Array.prototype.slice.call(page.querySelectorAll(LEAF)).filter(function (el) {
            return !el.querySelector(LEAF) && range.intersectsNode(el);
        });
        if (all.length === 0 && startLeaf && page.contains(startLeaf)) {
            all = [startLeaf];
        }
        return all;
    }

    /** Con trực tiếp của trang chứa vùng chọn (dùng cho đoạn điều kiện bọc nhiều khối). */
    function topLevel(page, range) {
        if (!range) {
            return [];
        }
        return Array.prototype.slice.call(page.children).filter(function (el) {
            return range.intersectsNode(el);
        });
    }

    function placeCaretAtEnd(el) {
        var doc = el.ownerDocument;
        var range = doc.createRange();
        range.selectNodeContents(el);
        range.collapse(false);
        var selection = doc.getSelection();
        selection.removeAllRanges();
        selection.addRange(range);
    }

    function isEmptyBlock(el) {
        return !el.textContent.trim() && !el.querySelector('span[data-field],table');
    }

    function rename(el, tag) {
        if (el.nodeName.toLowerCase() === tag) {
            return el;
        }
        var next = el.ownerDocument.createElement(tag);
        Array.prototype.slice.call(el.attributes).forEach(function (attr) {
            next.setAttribute(attr.name, attr.value);
        });
        while (el.firstChild) {
            next.appendChild(el.firstChild);
        }
        el.parentNode.replaceChild(next, el);
        return next;
    }

    /** Đổi kiểu đoạn cho các khối p/h đang chọn (bỏ qua li/td/th). Trả về số khối đã đổi. */
    function setBlockType(page, tag) {
        if (!isBlockTag(tag)) {
            return 0;
        }
        var range = selectionRange(page);
        var changed = 0;
        var last = null;
        leafBlocks(page, range).forEach(function (el) {
            if (isBlockTag(el.nodeName)) {
                last = rename(el, tag);
                changed++;
            }
        });
        if (last) {
            placeCaretAtEnd(last);
        }
        return changed;
    }

    function setStyle(el, name, value) {
        el.style.setProperty(name, value);
        if (name === 'text-align' && value === 'left') {
            el.style.removeProperty('text-align');
        }
        if (!el.getAttribute('style')) {
            el.removeAttribute('style');
        }
    }

    function setAlign(page, value) {
        var align = normalizeAlign(value);
        var blocks = leafBlocks(page, selectionRange(page));
        blocks.forEach(function (el) {
            setStyle(el, 'text-align', align);
        });
        return blocks.length;
    }

    function currentLeaf(page) {
        var range = selectionRange(page);
        var el = range ? elementOf(range.startContainer) : null;
        el = el ? el.closest(LEAF) : null;
        return el && page.contains(el) ? el : null;
    }

    function currentAlign(page) {
        var el = currentLeaf(page);
        return el ? normalizeAlign(el.style.textAlign) : 'left';
    }

    function currentBlockTag(page) {
        var el = currentLeaf(page);
        var tag = el ? el.nodeName.toLowerCase() : 'p';
        return isBlockTag(tag) ? tag : 'p';
    }

    /**
     * Cỡ chữ (pt) tại vùng chọn/con trỏ. Ưu tiên style inline nằm trong danh sách; nếu chữ chưa được chỉnh riêng
     * thì lấy cỡ thực tế hiển thị (computed style, px → pt) để ô "Cỡ chữ" luôn cho biết đang chọn cỡ bao nhiêu.
     */
    function currentFontSize(page) {
        var range = selectionRange(page);
        var start = startElement(range);
        var el = start;
        while (el && el !== page) {
            var size = parseFloat(el.style && el.style.fontSize);
            if (size > 0 && /pt\s*$/.test(el.style.fontSize)) {
                return String(Math.round(size * 10) / 10).replace(/\.0$/, '');
            }
            el = el.parentElement;
        }
        if (start && page.contains(start)) {
            var view = page.ownerDocument.defaultView;
            var px = view ? parseFloat(view.getComputedStyle(start).fontSize) : 0;
            if (px > 0) {
                var zoom = parseFloat(page.style && page.style.zoom) || 1;
                // Một số trình duyệt trả cỡ đã nhân với CSS zoom của trang: quy về cỡ thật trước khi đổi sang pt.
                var pt = px * 0.75;
                var candidates = [pt, pt / zoom];
                for (var i = 0; i < candidates.length; i++) {
                    var rounded = Math.round(candidates[i] * 2) / 2;
                    if (rounded >= 8 && rounded <= 36 && (FONT_SIZES.indexOf(rounded) !== -1 || i === candidates.length - 1)) {
                        return String(rounded).replace(/\.0$/, '');
                    }
                }
            }
        }
        return '';
    }

    /** Tên font tại vùng chọn/con trỏ: style inline trong danh sách, ngược lại font hiển thị thực tế nếu thuộc danh sách, ngược lại ''. */
    function currentFontFamily(page) {
        var range = selectionRange(page);
        var start = startElement(range);
        var el = start;
        while (el && el !== page) {
            var inline = el.style && el.style.fontFamily ? normalizeFont(el.style.fontFamily) : '';
            if (inline) {
                return inline;
            }
            el = el.parentElement;
        }
        if (start && page.contains(start)) {
            var view = page.ownerDocument.defaultView;
            return view ? normalizeFont(view.getComputedStyle(start).fontFamily) : '';
        }
        return '';
    }

    /** Chọn đúng giá trị trong <select>; nếu giá trị chưa có trong danh sách (cỡ lạ) thì thêm tạm một mục để vẫn hiển thị. */
    function syncSelect(select, value, label) {
        if (!select) {
            return;
        }
        Array.prototype.slice.call(select.querySelectorAll('option[data-extra]')).forEach(function (o) {
            o.parentNode.removeChild(o);
        });
        if (value && !Array.prototype.some.call(select.options, function (o) { return o.value === value; })) {
            var option = select.ownerDocument.createElement('option');
            option.value = value;
            option.textContent = label ? label(value) : value;
            option.setAttribute('data-extra', '');
            select.appendChild(option);
        }
        select.value = value || '';
    }

    /**
     * Đặt cỡ chữ: vùng chọn rỗng → áp cho cả khối hiện tại; có chọn → bọc phần chọn trong từng khối bằng
     * <span style="font-size:Npt">. Mép vùng chọn nằm trong thẻ trường được đẩy ra ngoài thẻ (không cắt đôi thẻ).
     */
    function setFontSize(page, size) {
        return applyInline(page, fontSizeStyle(size));
    }

    function setFontFamily(page, name) {
        return applyInline(page, fontFamilyStyle(name));
    }

    /** Một khai báo style inline ('prop:value') áp cho vùng chọn theo đúng cách của cỡ chữ. */
    function applyInline(page, style) {
        var range = selectionRange(page);
        if (!style || !range) {
            return 0;
        }
        var prop = style.split(':')[0];
        var value = style.slice(prop.length + 1);
        if (range.collapsed) {
            var leaf = currentLeaf(page);
            if (!leaf) {
                return 0;
            }
            setStyle(leaf, prop, value);
            return 1;
        }
        var startChip = elementOf(range.startContainer).closest('span[data-field]');
        if (startChip) {
            range.setStartBefore(startChip);
        }
        var endChip = elementOf(range.endContainer).closest('span[data-field]');
        if (endChip) {
            range.setEndAfter(endChip);
        }
        var doc = page.ownerDocument;
        var count = 0;
        leafBlocks(page, range).forEach(function (block) {
            var part = doc.createRange();
            part.selectNodeContents(block);
            if (block.contains(range.startContainer) || block === range.startContainer) {
                part.setStart(range.startContainer, range.startOffset);
            }
            if (block.contains(range.endContainer) || block === range.endContainer) {
                part.setEnd(range.endContainer, range.endOffset);
            }
            if (part.collapsed) {
                return;
            }
            var span = doc.createElement('span');
            span.setAttribute('style', style);
            span.appendChild(part.extractContents());
            Array.prototype.slice.call(span.querySelectorAll('span[style]')).forEach(function (inner) {
                inner.style.removeProperty(prop);
                if (!inner.getAttribute('style')) {
                    while (inner.firstChild) {
                        inner.parentNode.insertBefore(inner.firstChild, inner);
                    }
                    inner.parentNode.removeChild(inner);
                }
            });
            part.insertNode(span);
            count++;
        });
        return count;
    }

    /** Trường điều kiện của vùng chọn (đoạn/khối gần nhất có data-if), hoặc ''. */
    var COLOR_PROPS = ['color', 'background-color'];

    /** '#rgb' / '#rrggbb' → '#rrggbb' chữ thường; 'transparent' cho nền; ngược lại ''. */
    function normalizeColor(value) {
        var v = String(value == null ? '' : value).trim().toLowerCase();
        if (v === 'transparent') {
            return v;
        }
        var m = /^#([0-9a-f]{3}|[0-9a-f]{6})$/.exec(v);
        if (!m) {
            return '';
        }
        return m[1].length === 3 ? '#' + m[1].split('').map(function (c) { return c + c; }).join('') : v;
    }

    function colorStyle(prop, value) {
        var color = normalizeColor(value);
        return COLOR_PROPS.indexOf(prop) === -1 || !color || (color === 'transparent' && prop === 'color') ? '' : prop + ':' + color;
    }

    function setColor(page, prop, value) {
        return applyInline(page, colorStyle(prop, value));
    }

    function rgbToHex(rgb) {
        var m = /^rgba?\((\d+),\s*(\d+),\s*(\d+)/.exec(String(rgb || ''));
        if (!m) {
            return normalizeColor(rgb);
        }
        return '#' + [m[1], m[2], m[3]].map(function (n) { return ('0' + Math.min(255, parseInt(n, 10)).toString(16)).slice(-2); }).join('');
    }

    function currentColor(page, prop) {
        var el = startElement(selectionRange(page));
        var camel = prop === 'color' ? 'color' : 'backgroundColor';
        while (el && el !== page) {
            var raw = el.style && el.style[camel];
            if (raw) {
                return rgbToHex(raw) || '';
            }
            el = el.parentElement;
        }
        return '';
    }

    function conditionOf(page) {
        var range = selectionRange(page);
        var el = range ? elementOf(range.startContainer) : null;
        el = el ? el.closest('[data-if]') : null;
        return el && page.contains(el) ? el.getAttribute('data-if') : '';
    }

    /**
     * Gắn điều kiện: vùng chọn nằm trong một khối p/h → đặt data-if lên khối đó;
     * nhiều khối → bọc các khối cấp trên cùng vào <div data-if>. Trả về phần tử mang data-if.
     */
    function applyCondition(page, key) {
        var range = selectionRange(page);
        if (!range || !key) {
            return null;
        }
        var existing = elementOf(range.startContainer).closest('[data-if]');
        if (existing && page.contains(existing) && existing.contains(elementOf(range.endContainer))) {
            existing.setAttribute('data-if', key);
            return existing;
        }
        var blocks = topLevel(page, range);
        if (blocks.length === 1 && isBlockTag(blocks[0].nodeName)) {
            blocks[0].setAttribute('data-if', key);
            return blocks[0];
        }
        if (blocks.length === 0) {
            return null;
        }
        var wrap = page.ownerDocument.createElement('div');
        wrap.setAttribute('data-if', key);
        page.insertBefore(wrap, blocks[0]);
        blocks.forEach(function (el) {
            wrap.appendChild(el);
        });
        return wrap;
    }

    function removeCondition(page) {
        var range = selectionRange(page);
        var el = range ? elementOf(range.startContainer).closest('[data-if]') : null;
        if (!el || !page.contains(el)) {
            return false;
        }
        if (el.nodeName === 'DIV') {
            while (el.firstChild) {
                el.parentNode.insertBefore(el.firstChild, el);
            }
            el.parentNode.removeChild(el);
        } else {
            el.removeAttribute('data-if');
        }
        return true;
    }

    return {
        FONT_SIZES: FONT_SIZES,
        FONT_FAMILIES: FONT_FAMILIES,
        normalizeFont: normalizeFont,
        fontFamilyStyle: fontFamilyStyle,
        BLOCK_TAGS: BLOCK_TAGS,
        ALIGNS: ALIGNS,
        fontSizeStyle: fontSizeStyle,
        isBlockTag: isBlockTag,
        normalizeAlign: normalizeAlign,
        ensureParagraphs: ensureParagraphs,
        leafBlocks: leafBlocks,
        topLevel: topLevel,
        placeCaretAtEnd: placeCaretAtEnd,
        isEmptyBlock: isEmptyBlock,
        setBlockType: setBlockType,
        setAlign: setAlign,
        currentAlign: currentAlign,
        currentBlockTag: currentBlockTag,
        currentFontSize: currentFontSize,
        setFontSize: setFontSize,
        setFontFamily: setFontFamily,
        currentFontFamily: currentFontFamily,
        syncSelect: syncSelect,
        normalizeColor: normalizeColor,
        colorStyle: colorStyle,
        setColor: setColor,
        currentColor: currentColor,
        conditionOf: conditionOf,
        applyCondition: applyCondition,
        removeCondition: removeCondition,
    };
});
