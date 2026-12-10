/*
 * Trình soạn mẫu hợp đồng — bảng: chèn, thêm/xóa hàng/cột, gộp ô (sang phải, xuống dưới), xóa bảng.
 * Phần thuần (kiểm thử Node) làm việc trên mô hình lưới:
 *   { rows, cols, cells: [{ r, c, rs, cs, html, tag, style }] }  (r,c = góc trên-trái; rs/cs = rowspan/colspan)
 *   create, occupancy, fillGaps, insertRow, deleteRow, insertCol, deleteCol, mergeRight, mergeDown, toHtml.
 * Mọi hàm thuần trả về mô hình MỚI. Phần DOM: parse, render, currentCell, insertTable, apply.
 */
(function (root, factory) {
    if (typeof module === 'object' && module.exports) {
        module.exports = factory();
    } else {
        root.ContractEditorTable = factory();
    }
})(typeof self !== 'undefined' ? self : this, function () {
    'use strict';

    var MAX_ROWS = 50;
    var MAX_COLS = 20;
    var EMPTY = '<br>';

    function clamp(n, min, max) {
        n = parseInt(n, 10);
        if (isNaN(n)) {
            n = min;
        }
        return Math.max(min, Math.min(max, n));
    }

    function cell(r, c, extra) {
        var out = { r: r, c: c, rs: 1, cs: 1, html: EMPTY, tag: 'td', style: '' };
        if (extra) {
            Object.keys(extra).forEach(function (k) { out[k] = extra[k]; });
        }
        return out;
    }

    function clone(model) {
        return {
            rows: model.rows,
            cols: model.cols,
            cells: model.cells.map(function (x) { return cell(x.r, x.c, x); }),
        };
    }

    function create(rows, cols) {
        var R = clamp(rows, 1, MAX_ROWS);
        var C = clamp(cols, 1, MAX_COLS);
        var cells = [];
        for (var r = 0; r < R; r++) {
            for (var c = 0; c < C; c++) {
                cells.push(cell(r, c));
            }
        }
        return { rows: R, cols: C, cells: cells };
    }

    /** Lưới rows×cols: mỗi ô chứa chỉ số cell phủ nó, hoặc -1. */
    function occupancy(model) {
        var grid = [];
        for (var r = 0; r < model.rows; r++) {
            grid.push(new Array(model.cols).fill(-1));
        }
        model.cells.forEach(function (x, i) {
            for (var r = x.r; r < Math.min(model.rows, x.r + x.rs); r++) {
                for (var c = x.c; c < Math.min(model.cols, x.c + x.cs); c++) {
                    grid[r][c] = i;
                }
            }
        });
        return grid;
    }

    function sorted(cells) {
        return cells.slice().sort(function (a, b) { return a.r - b.r || a.c - b.c; });
    }

    /** Thêm ô trống vào mọi vị trí chưa được phủ (giữ bảng luôn là lưới đầy đủ). */
    function fillGaps(model) {
        var out = clone(model);
        var grid = occupancy(out);
        for (var r = 0; r < out.rows; r++) {
            for (var c = 0; c < out.cols; c++) {
                if (grid[r][c] === -1) {
                    out.cells.push(cell(r, c));
                    grid[r][c] = out.cells.length - 1;
                }
            }
        }
        out.cells = sorted(out.cells);
        return out;
    }

    function find(model, r, c) {
        var grid = occupancy(model);
        var i = grid[r] ? grid[r][c] : -1;
        return i === undefined || i < 0 ? -1 : i;
    }

    /** Chèn hàng mới tại chỉ số `at` (0..rows). Ô gộp dọc đi qua `at` được kéo dài thêm. */
    function insertRow(model, at) {
        if (model.rows >= MAX_ROWS) {
            return model;
        }
        var pos = clamp(at, 0, model.rows);
        var out = clone(model);
        var covered = {};
        out.cells.forEach(function (x) {
            if (x.r >= pos) {
                x.r++;
            } else if (x.r + x.rs > pos) {
                x.rs++;
                for (var c = x.c; c < x.c + x.cs; c++) {
                    covered[c] = true;
                }
            }
        });
        out.rows++;
        for (var c = 0; c < out.cols; c++) {
            if (!covered[c]) {
                out.cells.push(cell(pos, c));
            }
        }
        out.cells = sorted(out.cells);
        return out;
    }

    function deleteRow(model, at) {
        if (model.rows <= 1 || at < 0 || at >= model.rows) {
            return model;
        }
        var out = clone(model);
        out.cells = out.cells.filter(function (x) {
            return !(x.r === at && x.rs === 1);
        });
        out.cells.forEach(function (x) {
            if (x.r > at) {
                x.r--;
            } else if (x.r + x.rs > at) {
                x.rs--;
            }
        });
        out.rows--;
        return fillGaps(out);
    }

    function insertCol(model, at) {
        if (model.cols >= MAX_COLS) {
            return model;
        }
        var pos = clamp(at, 0, model.cols);
        var out = clone(model);
        var covered = {};
        out.cells.forEach(function (x) {
            if (x.c >= pos) {
                x.c++;
            } else if (x.c + x.cs > pos) {
                x.cs++;
                for (var r = x.r; r < x.r + x.rs; r++) {
                    covered[r] = true;
                }
            }
        });
        out.cols++;
        for (var r = 0; r < out.rows; r++) {
            if (!covered[r]) {
                out.cells.push(cell(r, pos));
            }
        }
        out.cells = sorted(out.cells);
        return out;
    }

    function deleteCol(model, at) {
        if (model.cols <= 1 || at < 0 || at >= model.cols) {
            return model;
        }
        var out = clone(model);
        out.cells = out.cells.filter(function (x) {
            return !(x.c === at && x.cs === 1);
        });
        out.cells.forEach(function (x) {
            if (x.c > at) {
                x.c--;
            } else if (x.c + x.cs > at) {
                x.cs--;
            }
        });
        out.cols--;
        return fillGaps(out);
    }

    function isBlank(html) {
        return String(html).replace(/<br\s*\/?>/gi, '').replace(/&nbsp;/g, '').trim() === '';
    }

    function joinHtml(a, b) {
        if (isBlank(b)) {
            return a;
        }
        if (isBlank(a)) {
            return b;
        }
        return a + '<br>' + b;
    }

    /** Gộp ô (r,c) với ô kề bên phải; chỉ khi hai ô cùng hàng bắt đầu và cùng số hàng gộp. */
    function mergeRight(model, r, c) {
        var i = find(model, r, c);
        if (i < 0) {
            return model;
        }
        var a = model.cells[i];
        var j = find(model, a.r, a.c + a.cs);
        if (j < 0 || j === i) {
            return model;
        }
        var b = model.cells[j];
        if (b.r !== a.r || b.rs !== a.rs) {
            return model;
        }
        var out = clone(model);
        out.cells[i].cs = a.cs + b.cs;
        out.cells[i].html = joinHtml(a.html, b.html);
        out.cells.splice(j, 1);
        return out;
    }

    function mergeDown(model, r, c) {
        var i = find(model, r, c);
        if (i < 0) {
            return model;
        }
        var a = model.cells[i];
        var j = find(model, a.r + a.rs, a.c);
        if (j < 0 || j === i) {
            return model;
        }
        var b = model.cells[j];
        if (b.c !== a.c || b.cs !== a.cs) {
            return model;
        }
        var out = clone(model);
        out.cells[i].rs = a.rs + b.rs;
        out.cells[i].html = joinHtml(a.html, b.html);
        out.cells.splice(j, 1);
        return out;
    }

    function toHtml(model) {
        var rows = [];
        for (var r = 0; r < model.rows; r++) {
            rows.push([]);
        }
        sorted(model.cells).forEach(function (x) {
            var attrs = (x.rs > 1 ? ' rowspan="' + x.rs + '"' : '') + (x.cs > 1 ? ' colspan="' + x.cs + '"' : '')
                + (x.style ? ' style="' + String(x.style).replace(/"/g, '') + '"' : '');
            rows[x.r].push('<' + x.tag + attrs + '>' + (x.html === '' ? EMPTY : x.html) + '</' + x.tag + '>');
        });
        return '<table><tbody>' + rows.map(function (cells) { return '<tr>' + cells.join('') + '</tr>'; }).join('') + '</tbody></table>';
    }

    // ── DOM ─────────────────────────────────────────────────────────────

    /** Đọc <table> thành mô hình; trả về { model, map } với map: phần tử ô → chỉ số cell. */
    function parse(table) {
        var cells = [];
        var taken = {};
        var map = new Map();
        var rows = Array.prototype.slice.call(table.rows);
        var cols = 0;
        rows.forEach(function (tr, r) {
            var c = 0;
            Array.prototype.slice.call(tr.cells).forEach(function (td) {
                while (taken[r + ':' + c]) {
                    c++;
                }
                var rs = clamp(td.getAttribute('rowspan') || 1, 1, MAX_ROWS);
                var cs = clamp(td.getAttribute('colspan') || 1, 1, MAX_COLS);
                for (var i = 0; i < rs; i++) {
                    for (var j = 0; j < cs; j++) {
                        taken[(r + i) + ':' + (c + j)] = true;
                    }
                }
                map.set(td, cells.length);
                cells.push(cell(r, c, { rs: rs, cs: cs, html: td.innerHTML, tag: td.nodeName.toLowerCase() === 'th' ? 'th' : 'td', style: td.getAttribute('style') || '' }));
                cols = Math.max(cols, c + cs);
                c += cs;
            });
        });
        var model = { rows: Math.max(1, rows.length), cols: Math.max(1, cols), cells: cells };
        cells.forEach(function (x) {
            x.rs = Math.min(x.rs, model.rows - x.r);
        });
        return { model: fillGaps(model), map: map };
    }

    /** Dựng phần tử <table> từ mô hình bằng DOMParser (tài liệu trơ) rồi importNode — không gán innerHTML vào trang. */
    function build(doc, model) {
        var parsed = new DOMParser().parseFromString('<body>' + toHtml(model) + '</body>', 'text/html');
        return doc.importNode(parsed.body.firstChild, true);
    }

    function render(table, model) {
        var next = build(table.ownerDocument, model);
        table.parentNode.replaceChild(next, table);
        return next;
    }

    function currentCell(page) {
        var selection = page.ownerDocument.getSelection();
        if (!selection || selection.rangeCount === 0) {
            return null;
        }
        var node = selection.getRangeAt(0).startContainer;
        var el = node.nodeType === 1 ? node : node.parentElement;
        var td = el ? el.closest('td,th') : null;
        return td && page.contains(td) ? td : null;
    }

    function focusCell(td) {
        var doc = td.ownerDocument;
        var range = doc.createRange();
        range.selectNodeContents(td);
        range.collapse(true);
        var selection = doc.getSelection();
        selection.removeAllRanges();
        selection.addRange(range);
    }

    /** Chèn bảng rows×cols vào sau khối cấp trên cùng đang chứa con trỏ (hoặc cuối trang). */
    function insertTable(page, rows, cols, range) {
        var doc = page.ownerDocument;
        var table = build(doc, create(rows, cols));
        var anchor = range ? range.startContainer : null;
        var top = anchor && page.contains(anchor) ? (anchor.nodeType === 1 ? anchor : anchor.parentElement) : null;
        while (top && top.parentNode !== page) {
            top = top.parentNode;
        }
        var after = doc.createElement('p');
        after.appendChild(doc.createElement('br'));
        if (top && top !== page) {
            page.insertBefore(table, top.nextSibling);
        } else {
            page.appendChild(table);
        }
        page.insertBefore(after, table.nextSibling);
        focusCell(table.querySelector('td'));
        return table;
    }

    function cellAt(table, model, r, c) {
        var i = find(model, r, c);
        if (i < 0) {
            return null;
        }
        var target = sorted(model.cells).indexOf(model.cells[i]);
        return table.querySelectorAll('td,th')[target] || null;
    }

    /**
     * Thực hiện thao tác bảng tại ô đang có con trỏ. action: row-above, row-below, col-left, col-right,
     * row-delete, col-delete, merge-right, merge-down, table-delete. Trả về true nếu bảng thay đổi.
     */
    function apply(page, action) {
        var td = currentCell(page);
        if (!td) {
            return false;
        }
        var table = td.closest('table');
        if (action === 'table-delete') {
            var p = page.ownerDocument.createElement('p');
            p.appendChild(page.ownerDocument.createElement('br'));
            table.parentNode.replaceChild(p, table);
            focusCell(p);
            return true;
        }
        var parsed = parse(table);
        var x = parsed.model.cells[parsed.map.get(td)];
        var next;
        var focus = { r: x.r, c: x.c };
        switch (action) {
            case 'row-above': next = insertRow(parsed.model, x.r); focus.r = x.r; break;
            case 'row-below': next = insertRow(parsed.model, x.r + x.rs); focus.r = x.r + x.rs; break;
            case 'col-left': next = insertCol(parsed.model, x.c); focus.c = x.c; break;
            case 'col-right': next = insertCol(parsed.model, x.c + x.cs); focus.c = x.c + x.cs; break;
            case 'row-delete':
                if (parsed.model.rows === 1) { return apply(page, 'table-delete'); }
                next = deleteRow(parsed.model, x.r); focus.r = Math.min(x.r, next.rows - 1); break;
            case 'col-delete':
                if (parsed.model.cols === 1) { return apply(page, 'table-delete'); }
                next = deleteCol(parsed.model, x.c); focus.c = Math.min(x.c, next.cols - 1); break;
            case 'merge-right': next = mergeRight(parsed.model, x.r, x.c); break;
            case 'merge-down': next = mergeDown(parsed.model, x.r, x.c); break;
            default: return false;
        }
        if (next === parsed.model) {
            return false;
        }
        var fresh = render(table, next);
        var target = cellAt(fresh, next, focus.r, focus.c);
        if (target) {
            focusCell(target);
        }
        return true;
    }

    return {
        MAX_ROWS: MAX_ROWS,
        MAX_COLS: MAX_COLS,
        create: create,
        occupancy: occupancy,
        fillGaps: fillGaps,
        insertRow: insertRow,
        deleteRow: deleteRow,
        insertCol: insertCol,
        deleteCol: deleteCol,
        mergeRight: mergeRight,
        mergeDown: mergeDown,
        toHtml: toHtml,
        parse: parse,
        render: render,
        currentCell: currentCell,
        insertTable: insertTable,
        cellAt: cellAt,
        apply: apply,
    };
});
