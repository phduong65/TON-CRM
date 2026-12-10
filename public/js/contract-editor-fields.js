/*
 * Trình soạn mẫu hợp đồng — thẻ trường: danh mục, tìm kiếm, chèn, đổi/xóa, kéo thả, gõ {{key}}.
 * Phần thuần (kiểm thử Node): fold, buildCatalog, resolve, filter, tokenBefore.
 * Phần DOM (chỉ chạy trong trình duyệt): decorateChip, createChip, decorate, placeCaretAfter, insertNode,
 *   convertTypedToken, rangeFromPoint, bindDragAndDrop, positionNear, fillFieldSelect, bindChipMenu.
 * Thẻ trường trong trang: <span data-field="ho_ten" contenteditable="false" class="cf-chip" draggable="true">Họ và tên</span>
 * (class/draggable/title chỉ dùng khi soạn, bị bỏ khi lưu).
 */
(function (root, factory) {
    if (typeof module === 'object' && module.exports) {
        module.exports = factory();
    } else {
        root.ContractEditorFields = factory();
    }
})(typeof self !== 'undefined' ? self : this, function () {
    'use strict';

    var KEY_PATTERN = /^[a-z][a-z0-9_]*$/;
    var TOKEN_END = /\{\{\s*([A-Za-z][A-Za-z0-9_]*)\s*\}\}$/;
    var FIELD_TYPE = 'application/x-contract-field';

    function fold(value) {
        return String(value == null ? '' : value)
            .normalize('NFD').replace(/[̀-ͯ]/g, '')
            .replace(/[đĐ]/g, 'd').toLowerCase().trim();
    }

    /** data = { groups: {company: 'Công ty', ...}, fields: [{key, label, group, aliases, sensitive}] } */
    function buildCatalog(data) {
        var byKey = {};
        var alias = {};
        var order = [];
        var fields = data && Array.isArray(data.fields) ? data.fields : [];
        fields.forEach(function (field) {
            if (!field || typeof field.key !== 'string' || !KEY_PATTERN.test(field.key) || byKey[field.key]) {
                return;
            }
            var aliases = Array.isArray(field.aliases) ? field.aliases.map(function (a) { return String(a).toLowerCase(); }) : [];
            byKey[field.key] = {
                key: field.key,
                label: String(field.label || field.key),
                group: String(field.group || ''),
                sensitive: field.sensitive === true,
                aliases: aliases,
            };
            order.push(field.key);
            aliases.forEach(function (a) {
                if (!alias[a]) {
                    alias[a] = field.key;
                }
            });
        });
        var labels = data && data.groups && typeof data.groups === 'object' ? data.groups : {};
        var groups = Object.keys(labels).map(function (id) {
            return { id: id, label: String(labels[id]), keys: order.filter(function (k) { return byKey[k].group === id; }) };
        });
        return { byKey: byKey, alias: alias, groups: groups };
    }

    function resolve(catalog, key) {
        var k = String(key == null ? '' : key).trim().toLowerCase();
        if (Object.prototype.hasOwnProperty.call(catalog.byKey, k)) {
            return k;
        }
        return Object.prototype.hasOwnProperty.call(catalog.alias, k) ? catalog.alias[k] : null;
    }

    function filter(catalog, term) {
        var t = fold(term);
        return catalog.groups.map(function (group) {
            var fields = group.keys.map(function (k) { return catalog.byKey[k]; }).filter(function (f) {
                return !t || fold(f.label).indexOf(t) !== -1 || f.key.indexOf(t) !== -1
                    || f.aliases.some(function (a) { return a.indexOf(t) !== -1; });
            });
            return { id: group.id, label: group.label, fields: fields };
        }).filter(function (group) { return group.fields.length > 0; });
    }

    /** Tìm {{key}} kết thúc đúng tại offset (vị trí con trỏ) trong một đoạn chữ. */
    function tokenBefore(text, offset) {
        var head = String(text == null ? '' : text).slice(0, offset);
        var match = TOKEN_END.exec(head);
        return match ? { start: head.length - match[0].length, end: head.length, key: match[1] } : null;
    }

    // ── DOM ─────────────────────────────────────────────────────────────

    function decorateChip(span, catalog, key) {
        var def = catalog.byKey[key];
        span.setAttribute('data-field', key);
        span.setAttribute('contenteditable', 'false');
        span.setAttribute('draggable', 'true');
        span.className = def.sensitive ? 'cf-chip is-sensitive' : 'cf-chip';
        span.title = '{{' + key + '}}';
        if (span.textContent !== def.label) {
            span.textContent = def.label;
        }
        return span;
    }

    function createChip(doc, catalog, key) {
        var k = resolve(catalog, key);
        return k ? decorateChip(doc.createElement('span'), catalog, k) : null;
    }

    function decorate(root, catalog) {
        Array.prototype.slice.call(root.querySelectorAll('span[data-field]')).forEach(function (span) {
            var k = resolve(catalog, span.getAttribute('data-field'));
            if (k) {
                decorateChip(span, catalog, k);
            } else {
                span.parentNode.replaceChild(span.ownerDocument.createTextNode(span.textContent), span);
            }
        });
    }

    function placeCaretAfter(node) {
        var doc = node.ownerDocument;
        var range = doc.createRange();
        range.setStartAfter(node);
        range.collapse(true);
        var selection = doc.getSelection();
        selection.removeAllRanges();
        selection.addRange(range);
        return range;
    }

    function chipOf(node) {
        var el = node && node.nodeType === 1 ? node : (node ? node.parentElement : null);
        return el && el.closest ? el.closest('span[data-field]') : null;
    }

    function insertNode(range, node) {
        var startChip = chipOf(range.startContainer);
        if (startChip && startChip !== node) {
            range.setStartAfter(startChip);
            range.collapse(true);
        }
        range.deleteContents();
        range.insertNode(node);
        var next = node.nextSibling;
        if (!next || next.nodeType !== 3) {
            node.parentNode.insertBefore(node.ownerDocument.createTextNode(' '), next);
        }
        return placeCaretAfter(node);
    }

    /** Gọi trong sự kiện input: nếu ngay trước con trỏ là {{key}} hợp lệ thì thay bằng thẻ trường. */
    function convertTypedToken(page, catalog) {
        var doc = page.ownerDocument;
        var selection = doc.getSelection();
        if (!selection || selection.rangeCount === 0 || !selection.isCollapsed) {
            return false;
        }
        var node = selection.anchorNode;
        if (!node || node.nodeType !== 3 || !page.contains(node)) {
            return false;
        }
        var hit = tokenBefore(node.data, selection.anchorOffset);
        var chip = hit ? createChip(doc, catalog, hit.key) : null;
        if (!chip) {
            return false;
        }
        var range = doc.createRange();
        range.setStart(node, hit.start);
        range.setEnd(node, hit.end);
        insertNode(range, chip);
        return true;
    }

    function rangeFromPoint(doc, x, y) {
        if (typeof doc.caretRangeFromPoint === 'function') {
            return doc.caretRangeFromPoint(x, y);
        }
        if (typeof doc.caretPositionFromPoint === 'function') {
            var position = doc.caretPositionFromPoint(x, y);
            if (!position) {
                return null;
            }
            var range = doc.createRange();
            range.setStart(position.offsetNode, position.offset);
            range.collapse(true);
            return range;
        }
        return null;
    }

    function hasType(event, type) {
        return !!event.dataTransfer && Array.prototype.indexOf.call(event.dataTransfer.types || [], type) !== -1;
    }

    function bindDragAndDrop(page, catalog, onChange) {
        var dragging = null;
        page.addEventListener('dragstart', function (event) {
            var chip = chipOf(event.target);
            if (!chip || !page.contains(chip)) {
                return;
            }
            dragging = chip;
            event.dataTransfer.effectAllowed = 'move';
            event.dataTransfer.setData(FIELD_TYPE, chip.getAttribute('data-field'));
        });
        page.addEventListener('dragend', function () {
            dragging = null;
        });
        page.addEventListener('dragover', function (event) {
            if (!hasType(event, FIELD_TYPE)) {
                return;
            }
            event.preventDefault();
            event.dataTransfer.dropEffect = dragging ? 'move' : 'copy';
        });
        page.addEventListener('drop', function (event) {
            // Không cho thả HTML/tệp từ ngoài vào trang: nội dung ngoài chỉ vào qua "dán" (có bộ lọc).
            event.preventDefault();
            var key = event.dataTransfer ? event.dataTransfer.getData(FIELD_TYPE) : '';
            var range = key ? rangeFromPoint(page.ownerDocument, event.clientX, event.clientY) : null;
            if (!range || !page.contains(range.startContainer)) {
                dragging = null;
                return;
            }
            if (dragging && (dragging === range.startContainer || dragging.contains(range.startContainer))) {
                dragging = null;
                return;
            }
            var node = dragging || createChip(page.ownerDocument, catalog, key);
            dragging = null;
            if (!node) {
                return;
            }
            insertNode(range, node);
            onChange();
        });
    }

    function positionNear(popover, anchor) {
        var rect = anchor.getBoundingClientRect();
        var view = popover.ownerDocument.defaultView;
        popover.style.position = 'fixed';
        popover.classList.remove('hidden');
        var left = Math.max(8, Math.min(rect.left, view.innerWidth - popover.offsetWidth - 8));
        var top = rect.bottom + 6;
        if (top + popover.offsetHeight > view.innerHeight - 8) {
            top = Math.max(8, rect.top - popover.offsetHeight - 6);
        }
        popover.style.left = left + 'px';
        popover.style.top = top + 'px';
    }

    function fillFieldSelect(select, catalog, withEmpty) {
        var doc = select.ownerDocument;
        select.textContent = '';
        if (withEmpty) {
            var empty = doc.createElement('option');
            empty.value = '';
            empty.textContent = '— Chọn trường —';
            select.appendChild(empty);
        }
        catalog.groups.forEach(function (group) {
            var optgroup = doc.createElement('optgroup');
            optgroup.label = group.label;
            group.keys.forEach(function (key) {
                var option = doc.createElement('option');
                option.value = key;
                option.textContent = catalog.byKey[key].label;
                optgroup.appendChild(option);
            });
            select.appendChild(optgroup);
        });
    }

    /** Bấm vào thẻ trường → menu đổi sang trường khác hoặc xóa. */
    function bindChipMenu(page, menu, catalog, onChange) {
        var search = menu.querySelector('[data-chip-search]');
        var results = menu.querySelector('[data-chip-results]');
        var current = null;

        function render() {
            results.textContent = '';
            var groups = filter(catalog, search.value);
            if (!groups.length) {
                var empty = results.ownerDocument.createElement('p');
                empty.className = 'ce-empty';
                empty.textContent = 'Không tìm thấy trường phù hợp.';
                results.appendChild(empty);
                return;
            }
            groups.forEach(function (group) {
                var heading = results.ownerDocument.createElement('p');
                heading.className = 'ce-group-title';
                heading.textContent = group.label;
                results.appendChild(heading);
                group.fields.forEach(function (field) {
                    var button = results.ownerDocument.createElement('button');
                    button.type = 'button';
                    button.className = 'ce-chip-result' + (current && current.getAttribute('data-field') === field.key ? ' is-selected' : '');
                    var name = results.ownerDocument.createElement('span');
                    name.textContent = field.label;
                    var code = results.ownerDocument.createElement('code');
                    code.textContent = '{{' + field.key + '}}';
                    button.appendChild(name);
                    button.appendChild(code);
                    button.addEventListener('click', function () {
                        var chip = current;
                        close();
                        if (chip) { decorateChip(chip, catalog, field.key); onChange(); }
                    });
                    results.appendChild(button);
                });
            });
        }

        function close() {
            menu.classList.add('hidden');
            if (current) {
                current.classList.remove('is-active');
            }
            current = null;
        }

        function open(chip) {
            if (current) {
                current.classList.remove('is-active');
            }
            current = chip;
            chip.classList.add('is-active');
            search.value = '';
            render();
            positionNear(menu, chip);
            search.focus();
        }

        page.addEventListener('click', function (event) {
            var chip = chipOf(event.target);
            if (!chip || !page.contains(chip)) {
                return;
            }
            event.preventDefault();
            open(chip);
        });
        search.addEventListener('input', render);
        menu.querySelector('[data-chip-remove]').addEventListener('click', function () {
            var chip = current;
            close();
            if (chip && chip.parentNode) {
                chip.parentNode.removeChild(chip);
                onChange();
            }
        });
        menu.querySelector('[data-chip-cancel]').addEventListener('click', close);

        return {
            open: open,
            close: close,
            isOpen: function () { return !menu.classList.contains('hidden'); },
        };
    }

    return {
        FIELD_TYPE: FIELD_TYPE,
        fold: fold,
        buildCatalog: buildCatalog,
        resolve: resolve,
        filter: filter,
        tokenBefore: tokenBefore,
        decorateChip: decorateChip,
        createChip: createChip,
        decorate: decorate,
        placeCaretAfter: placeCaretAfter,
        insertNode: insertNode,
        convertTypedToken: convertTypedToken,
        rangeFromPoint: rangeFromPoint,
        bindDragAndDrop: bindDragAndDrop,
        positionNear: positionNear,
        fillFieldSelect: fillFieldSelect,
        bindChipMenu: bindChipMenu,
    };
});
