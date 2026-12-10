import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

// File UMD trong public/js: nạp mã nguồn và chạy với `module` giả (giống tests/js/page-tabs-core.test.mjs).
const load = (name) => {
    const sandbox = { exports: {} };
    new Function('module', 'self', readFileSync(new URL('../../public/js/' + name, import.meta.url), 'utf8'))(sandbox, undefined);
    return sandbox.exports;
};const Ed = load('contract-editor.js');

test('bộ đếm chân trang: dấu chấm phân cách hàng nghìn', () => {
    assert.equal(Ed.MODAL_ID, 'contract-template-editor');
    assert.equal(Ed.MAX_TEXT, 100000);
    assert.equal(Ed.formatCounter(3, 12345), '3 trường ghép · 12.345 ký tự');
    assert.equal(Ed.formatCounter(0, 1234567), '0 trường ghép · 1.234.567 ký tự');
    assert.equal(Ed.formatNumber(-5), '0');
});

test('visibleTextLength gộp khoảng trắng và đếm theo ký tự (giống PHP plainText)', () => {
    assert.equal(Ed.visibleTextLength('  Họ   và\n\ttên\u00a0 '), 9);
    assert.equal(Ed.visibleTextLength(''), 0);
    assert.equal(Ed.visibleTextLength(null), 0);
    assert.equal(Ed.visibleTextLength('😀a'), 2);
});

test('urlFor thay __ID__ và mã hóa', () => {
    assert.equal(Ed.urlFor('/contract-templates/__ID__/editor', 12), '/contract-templates/12/editor');
    assert.equal(Ed.urlFor('/x/__ID__', 'a b'), '/x/a%20b');
});

test('firstError lấy lỗi 422 đầu tiên, rồi message, rồi mặc định', () => {
    assert.equal(Ed.firstError({ message: 'M', errors: { html: ['Trường html là bắt buộc.'] } }), 'Trường html là bắt buộc.');
    assert.equal(Ed.firstError({ message: 'Server Error' }), 'Server Error');
    assert.equal(Ed.firstError(null), 'Có lỗi xảy ra, vui lòng thử lại.');
    assert.equal(Ed.firstError({}, 'X'), 'X');
});

test('contentLengthError: bỏ kiểm tra ký tự khi đọc nội dung từ file Word .docx', () => {
    assert.equal(Ed.contentLengthError(0, false), 'Nội dung mẫu đang trống.');
    assert.equal(Ed.contentLengthError(100001, false), 'Nội dung mẫu tối đa 100.000 ký tự chữ.');
    assert.equal(Ed.contentLengthError(10, false), '');
    assert.equal(Ed.contentLengthError(0, true), '');
    assert.equal(Ed.contentLengthError(100001, true), '');
    assert.equal(Ed.hasDocx({ files: [{ name: 'Mau.DOCX' }] }), true);
    assert.equal(Ed.hasDocx({ files: [{ name: 'mau.pdf' }] }), false);
    assert.equal(Ed.hasDocx({ files: [] }), false);
    assert.equal(Ed.hasDocx(null), false);
});
