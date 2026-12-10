/*
 * Trình soạn mẫu hợp đồng — bộ lọc phía trình duyệt cho nội dung dán vào / nạp vào trang soạn.
 * Bám đúng danh sách cho phép của App\Services\Hr\ContractHtmlSanitizer (máy chủ vẫn lọc lại khi lưu/xem trước):
 *   thẻ: p br strong b em i u span div h1-h4 ul ol li table thead tbody tr td th colgroup col
 *   thuộc tính: data-field data-if colspan rowspan(td/th, 1..20) style(lọc) contenteditable(chỉ thẻ trường)
 * Phần thuần (kiểm thử Node): TAGS, DROP, cleanStyle, escapeHtml, lineToHtml, textToHtml.
 * Phần DOM: sanitizeHtml (DOMParser → tài liệu trơ, không chạy script/không tải ảnh), handlePaste.
 */
(function (root, factory) {
    if (typeof module === 'object' && module.exports) {
        module.exports = factory();
    } else {
        root.ContractEditorPaste = factory();
    }
})(typeof self !== 'undefined' ? self : this, function () {
    'use strict';

    var TAGS = ['p', 'br', 'strong', 'b', 'em', 'i', 'u', 'span', 'div', 'h1', 'h2', 'h3', 'h4', 'ul', 'ol', 'li', 'table', 'thead', 'tbody', 'tr', 'td', 'th', 'colgroup', 'col'];
    var DROP = ['script', 'style', 'iframe', 'object', 'embed', 'link', 'meta', 'form', 'input', 'button', 'textarea', 'select', 'svg', 'math', 'template', 'head', 'title', 'img', 'video', 'audio', 'picture', 'canvas'];
    var TOKEN = /\{\{\s*([A-Za-z][A-Za-z0-9_]*)\s*\}\}/g;

    /** '#rgb' / '#rrggbb' / 'rgb(r,g,b)' → '#rrggbb'; 'transparent' giữ nguyên; còn lại trả về nguyên văn. */
    function hexColor(value) {
        var v = String(value || '').trim().toLowerCase();
        var m = /^rgba?\((\d{1,3})\s*,\s*(\d{1,3})\s*,\s*(\d{1,3})/.exec(v);
        if (m) {
            return '#' + [m[1], m[2], m[3]].map(function (n) { return ('0' + Math.min(255, parseInt(n, 10)).toString(16)).slice(-2); }).join('');
        }
        m = /^#([0-9a-f]{3})$/.exec(v);
        return m ? '#' + m[1].split('').map(function (c) { return c + c; }).join('') : v;
    }

    var FONT_FAMILIES = ['Times New Roman', 'Arial', 'Calibri', 'Cambria', 'Tahoma', 'Verdana'];

    /** Tên font đầu tiên của danh sách CSS nếu nằm trong danh sách cho phép (không phân biệt hoa thường), ngược lại ''. */
    function fontFamily(value) {
        var first = String(value || '').split(',')[0].replace(/^[\s"']+|[\s"']+$/g, '').toLowerCase();
        for (var i = 0; i < FONT_FAMILIES.length; i++) {
            if (FONT_FAMILIES[i].toLowerCase() === first) { return FONT_FAMILIES[i]; }
        }
        return '';
    }

    function cleanStyle(style) {
        var keep = {};
        var order = [];
        String(style || '').split(';').forEach(function (decl) {
            var i = decl.indexOf(':');
            if (i === -1) {
                return;
            }
            var prop = decl.slice(0, i).trim().toLowerCase();
            var raw = decl.slice(i + 1).trim();
            var value = raw.toLowerCase();
            var m;
            var ok = false;
            switch (prop) {
                case 'text-align': ok = ['left', 'center', 'right', 'justify'].indexOf(value) !== -1; break;
                case 'font-weight': ok = ['normal', 'bold', '400', '700'].indexOf(value) !== -1; break;
                case 'font-style': ok = ['normal', 'italic'].indexOf(value) !== -1; break;
                case 'text-decoration': ok = ['none', 'underline'].indexOf(value) !== -1; break;
                case 'font-family':
                    value = fontFamily(raw);
                    ok = value !== '';
                    break;
                case 'font-size':
                    m = /^(\d{1,2}(\.\d)?)pt$/.exec(value);
                    ok = !!m && parseFloat(m[1]) >= 8 && parseFloat(m[1]) <= 36;
                    break;
                case 'line-height':
                    ok = /^\d(\.\d{1,2})?$/.test(value) && parseFloat(value) >= 1 && parseFloat(value) <= 2.5;
                    break;
                case 'margin-left':
                case 'text-indent':
                    ok = /^\d(\.\d{1,2})?cm$/.test(value) && parseFloat(value) <= 6;
                    break;
                case 'width':
                    ok = /^\d{1,3}(\.\d)?%$/.test(value) && parseFloat(value) <= 100;
                    break;
                case 'color':
                case 'background-color':
                    value = hexColor(value);
                    ok = /^#[0-9a-f]{6}$/.test(value) || (prop === 'background-color' && value === 'transparent');
                    break;
            }
            if (ok) {
                if (!Object.prototype.hasOwnProperty.call(keep, prop)) {
                    order.push(prop);
                }
                keep[prop] = value;
            }
        });
        return order.map(function (p) { return p + ':' + keep[p]; }).join(';');
    }

    function escapeHtml(value) {
        return String(value == null ? '' : value).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    }

    function chipHtml(catalog, key) {
        return '<span data-field="' + key + '" contenteditable="false">' + escapeHtml(catalog.byKey[key].label) + '</span>';
    }

    function resolveKey(catalog, raw) {
        var k = String(raw).trim().toLowerCase();
        if (Object.prototype.hasOwnProperty.call(catalog.byKey, k)) {
            return k;
        }
        return Object.prototype.hasOwnProperty.call(catalog.alias, k) ? catalog.alias[k] : null;
    }

    /** Một dòng chữ → HTML inline: escape + {{key}} hợp lệ thành thẻ trường (giống ContractTextToHtml phía PHP). */
    function lineToHtml(line, catalog) {
        var out = '';
        var last = 0;
        var text = String(line);
        TOKEN.lastIndex = 0;
        var m;
        while ((m = TOKEN.exec(text)) !== null) {
            out += escapeHtml(text.slice(last, m.index));
            var key = catalog ? resolveKey(catalog, m[1]) : null;
            out += key ? chipHtml(catalog, key) : escapeHtml(m[0]);
            last = m.index + m[0].length;
        }
        return out + escapeHtml(text.slice(last));
    }

    /** Văn bản nhiều dòng → các <p>; dòng trống → <p><br></p>. */
    function textToHtml(text, catalog) {
        return String(text == null ? '' : text).replace(/\r\n?/g, '\n').split('\n').map(function (line) {
            line = line.replace(/\s+$/, '');
            return line === '' ? '<p><br></p>' : '<p>' + lineToHtml(line, catalog) + '</p>';
        }).join('');
    }

    // ── DOM ─────────────────────────────────────────────────────────────

    function unwrap(el) {
        var parent = el.parentNode;
        while (el.firstChild) {
            parent.insertBefore(el.firstChild, el);
        }
        parent.removeChild(el);
    }

    function cleanElement(el, catalog) {
        var tag = el.nodeName.toLowerCase();
        Array.prototype.slice.call(el.attributes).forEach(function (attr) {
            if (['data-field', 'data-if', 'colspan', 'rowspan', 'style', 'contenteditable'].indexOf(attr.name) === -1) {
                el.removeAttribute(attr.name);
            }
        });
        if (el.hasAttribute('data-field')) {
            var key = catalog ? resolveKey(catalog, el.getAttribute('data-field')) : null;
            if (!key || tag !== 'span') {
                return false;
            }
            el.setAttribute('data-field', key);
            el.setAttribute('contenteditable', 'false');
        } else {
            el.removeAttribute('contenteditable');
        }
        if (el.hasAttribute('data-if')) {
            var cond = catalog ? resolveKey(catalog, el.getAttribute('data-if')) : null;
            if (cond) {
                el.setAttribute('data-if', cond);
            } else {
                el.removeAttribute('data-if');
            }
        }
        ['colspan', 'rowspan'].forEach(function (a) {
            if (!el.hasAttribute(a)) {
                return;
            }
            var n = parseInt(el.getAttribute(a), 10);
            if ((tag === 'td' || tag === 'th') && n >= 1 && n <= 20) {
                el.setAttribute(a, String(n));
            } else {
                el.removeAttribute(a);
            }
        });
        if (el.hasAttribute('style')) {
            var style = cleanStyle(el.getAttribute('style'));
            if (style) {
                el.setAttribute('style', style);
            } else {
                el.removeAttribute('style');
            }
        }
        return true;
    }

    function walk(node, catalog) {
        Array.prototype.slice.call(node.childNodes).forEach(function (child) {
            if (child.nodeType === 8 || child.nodeType === 7 || child.nodeType === 4) {
                node.removeChild(child);
                return;
            }
            if (child.nodeType !== 1) {
                return;
            }
            var tag = child.nodeName.toLowerCase();
            if (DROP.indexOf(tag) !== -1) {
                node.removeChild(child);
                return;
            }
            walk(child, catalog);
            if (TAGS.indexOf(tag) === -1 || !cleanElement(child, catalog)) {
                unwrap(child);
            }
        });
    }

    /** Lọc HTML, trả về chuỗi HTML an toàn. doc: document đích (để importNode). */
    function sanitizeHtml(html, catalog) {
        var parsed = new DOMParser().parseFromString('<body>' + String(html || '') + '</body>', 'text/html');
        walk(parsed.body, catalog);
        return parsed.body.innerHTML.trim();
    }

    /** Chuyển chuỗi HTML đã lọc thành DocumentFragment thuộc tài liệu đích (không qua innerHTML của trang). */
    function toFragment(doc, safeHtml) {
        var parsed = new DOMParser().parseFromString('<body>' + safeHtml + '</body>', 'text/html');
        var fragment = doc.createDocumentFragment();
        Array.prototype.slice.call(parsed.body.childNodes).forEach(function (node) {
            fragment.appendChild(doc.importNode(node, true));
        });
        return fragment;
    }

    /**
     * HTML xem trước do máy chủ dựng (ContractRenderer PREVIEW, đã lọc + escape giá trị) → DocumentFragment.
     * Vẫn phòng thủ: bỏ thẻ nguy hiểm, mọi thuộc tính on*, và chỉ giữ class cf-filled/cf-missing.
     */
    function previewFragment(doc, html) {
        var parsed = new DOMParser().parseFromString('<body>' + String(html || '') + '</body>', 'text/html');
        Array.prototype.slice.call(parsed.body.querySelectorAll(DROP.join(','))).forEach(function (el) {
            el.parentNode.removeChild(el);
        });
        Array.prototype.slice.call(parsed.body.querySelectorAll('*')).forEach(function (el) {
            Array.prototype.slice.call(el.attributes).forEach(function (attr) {
                var name = attr.name.toLowerCase();
                if (name.indexOf('on') === 0 || name === 'href' || name === 'src' || (name === 'class' && !/^cf-(filled|missing)$/.test(attr.value))) {
                    el.removeAttribute(attr.name);
                }
            });
        });
        var fragment = doc.createDocumentFragment();
        Array.prototype.slice.call(parsed.body.childNodes).forEach(function (node) {
            fragment.appendChild(doc.importNode(node, true));
        });
        return fragment;
    }

    /**
     * Xử lý sự kiện paste: chặn mặc định, lọc và trả về { html, block } để trình soạn chèn.
     * - Có text/html → lọc HTML (block = có thẻ khối).
     * - Chỉ có chữ một dòng → chèn inline; nhiều dòng → các đoạn <p>.
     */
    function handlePaste(event, catalog) {
        var data = event.clipboardData;
        event.preventDefault();
        if (!data) {
            return null;
        }
        var html = data.getData('text/html');
        if (html) {
            var clean = sanitizeHtml(html.replace(/^[\s\S]*<!--StartFragment-->|<!--EndFragment-->[\s\S]*$/g, ''), catalog);
            return { html: clean, block: /<(p|div|h[1-4]|ul|ol|table)[\s>]/i.test(clean) };
        }
        var text = data.getData('text/plain');
        if (!text) {
            return null;
        }
        if (text.replace(/\r\n?/g, '\n').indexOf('\n') === -1) {
            return { html: lineToHtml(text, catalog), block: false };
        }
        return { html: textToHtml(text, catalog), block: true };
    }

    return {
        TAGS: TAGS,
        DROP: DROP,
        cleanStyle: cleanStyle,
        escapeHtml: escapeHtml,
        lineToHtml: lineToHtml,
        textToHtml: textToHtml,
        sanitizeHtml: sanitizeHtml,
        toFragment: toFragment,
        previewFragment: previewFragment,
        handlePaste: handlePaste,
    };
});
