import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

// File UMD trong public/js: nạp mã nguồn và chạy với `module` giả (giống tests/js/page-tabs-core.test.mjs).
const load = (name) => {
    const sandbox = { exports: {} };
    new Function('module', 'self', readFileSync(new URL('../../public/js/' + name, import.meta.url), 'utf8'))(sandbox, undefined);
    return sandbox.exports;
};const T = load('contract-editor-table.js');

test('create giới hạn 1..50 hàng, 1..20 cột và sinh HTML hợp lệ với bộ lọc', () => {
    const m = T.create(2, 3);
    assert.equal(m.cells.length, 6);
    assert.equal(T.toHtml(m), '<table><tbody><tr><td><br></td><td><br></td><td><br></td></tr><tr><td><br></td><td><br></td><td><br></td></tr></tbody></table>');
    const big = T.create(99, 99);
    assert.equal(big.rows, 50);
    assert.equal(big.cols, 20);
    assert.equal(T.create(0, 'x').rows, 1);
});

test('thêm/xóa hàng và cột', () => {
    let m = T.create(2, 2);
    m = T.insertRow(m, 1);
    assert.equal(m.rows, 3);
    assert.deepEqual(m.cells.map((c) => [c.r, c.c]), [[0, 0], [0, 1], [1, 0], [1, 1], [2, 0], [2, 1]]);
    m = T.insertCol(m, 0);
    assert.equal(m.cols, 3);
    assert.equal(m.cells.length, 9);
    m = T.deleteRow(T.deleteCol(m, 2), 0);
    assert.equal(m.rows, 2);
    assert.equal(m.cols, 2);
    assert.equal(m.cells.length, 4);
    const one = T.create(1, 1);
    assert.equal(T.deleteRow(one, 0), one);
    assert.equal(T.deleteCol(one, 0), one);
});

test('gộp ô sang phải, xuống dưới; nội dung nối bằng <br>; thêm hàng qua ô gộp thì kéo dài ô', () => {
    let m = T.create(2, 3);
    m.cells[0].html = 'A';
    m.cells[1].html = 'B';
    m = T.mergeRight(m, 0, 0);
    assert.equal(m.cells.length, 5);
    assert.equal(m.cells[0].cs, 2);
    assert.equal(m.cells[0].html, 'A<br>B');
    assert.equal(T.toHtml(m).startsWith('<table><tbody><tr><td colspan="2">A<br>B</td><td><br></td></tr>'), true);
    let d = T.mergeDown(T.create(3, 2), 0, 1);
    assert.equal(d.cells.find((c) => c.r === 0 && c.c === 1).rs, 2);
    d = T.insertRow(d, 1);
    assert.equal(d.cells.find((c) => c.r === 0 && c.c === 1).rs, 3);
    assert.equal(d.cells.filter((c) => c.r === 1).length, 1);
    assert.equal(T.occupancy(d).flat().includes(-1), false);
});

test('không gộp được khi lệch số hàng/cột gộp; xóa hàng của ô gộp dọc thu ngắn ô', () => {
    let m = T.mergeDown(T.create(2, 2), 0, 0);
    assert.equal(T.mergeRight(m, 0, 0), m);
    m = T.deleteRow(m, 1);
    assert.equal(m.rows, 1);
    assert.equal(m.cells[0].rs, 1);
    assert.equal(T.occupancy(m).flat().includes(-1), false);
    const last = T.create(1, 2);
    assert.equal(T.mergeRight(last, 0, 1), last);
});
