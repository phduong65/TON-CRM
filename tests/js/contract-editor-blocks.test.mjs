import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

// File UMD trong public/js: nạp mã nguồn và chạy với `module` giả (giống tests/js/page-tabs-core.test.mjs).
const load = (name) => {
    const sandbox = { exports: {} };
    new Function('module', 'self', readFileSync(new URL('../../public/js/' + name, import.meta.url), 'utf8'))(sandbox, undefined);
    return sandbox.exports;
};const B = load('contract-editor-blocks.js');

test('cỡ chữ chỉ nhận danh sách cho phép (đơn vị pt, nằm trong giới hạn 8–36 của bộ lọc PHP)', () => {
    assert.deepEqual(B.FONT_SIZES, [10, 11, 12, 13, 14, 16, 18, 20, 24, 28]);
    assert.equal(B.fontSizeStyle(13), 'font-size:13pt');
    assert.equal(B.fontSizeStyle('16'), 'font-size:16pt');
    assert.equal(B.fontSizeStyle(15), '');
    assert.equal(B.fontSizeStyle('abc'), '');
    assert.ok(B.FONT_SIZES.every((n) => n >= 8 && n <= 36));
});

test('kiểu đoạn và căn lề', () => {
    assert.deepEqual(B.BLOCK_TAGS, ['p', 'h1', 'h2', 'h3']);
    assert.equal(B.isBlockTag('H2'), true);
    assert.equal(B.isBlockTag('li'), false);
    assert.equal(B.normalizeAlign('CENTER'), 'center');
    assert.equal(B.normalizeAlign('justify'), 'justify');
    assert.equal(B.normalizeAlign('start'), 'left');
    assert.equal(B.normalizeAlign(undefined), 'left');
});

test('màu chữ / màu nền: chỉ nhận #rrggbb (rút gọn #rgb được mở rộng), nền thêm "transparent"', () => {
    assert.equal(B.normalizeColor('#F00'), '#ff0000');
    assert.equal(B.normalizeColor('#1A2b3C'), '#1a2b3c');
    assert.equal(B.normalizeColor('red'), '');
    assert.equal(B.normalizeColor('javascript:alert(1)'), '');
    assert.equal(B.colorStyle('color', '#336699'), 'color:#336699');
    assert.equal(B.colorStyle('background-color', 'transparent'), 'background-color:transparent');
    assert.equal(B.colorStyle('color', 'transparent'), '', 'chữ không có "transparent"');
    assert.equal(B.colorStyle('font-size', '#ff0000'), '', 'chỉ color / background-color');
});

test('font chữ: chỉ nhận font trong danh sách, không phân biệt hoa thường và bỏ nháy', () => {
    assert.equal(B.normalizeFont('"Times New Roman", serif'), 'Times New Roman');
    assert.equal(B.normalizeFont("arial"), 'Arial');
    assert.equal(B.normalizeFont('Comic Sans MS'), '');
    assert.equal(B.fontFamilyStyle('Calibri'), 'font-family:Calibri');
    assert.equal(B.fontFamilyStyle('Papyrus'), '');
});
