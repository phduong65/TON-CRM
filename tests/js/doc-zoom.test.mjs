import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const sandbox = { exports: {} };
new Function('module', 'self', readFileSync(new URL('../../public/js/doc-zoom.js', import.meta.url), 'utf8'))(sandbox, undefined);
const Z = sandbox.exports;

test('mức thu phóng bị kẹp trong 40%–200%', () => {
    assert.equal(Z.clamp(0.1), 0.4);
    assert.equal(Z.clamp(5), 2);
    assert.equal(Z.clamp(1.234), 1.23);
});

test('vừa chiều rộng: làm tròn xuống bội 5%, tối đa 125%, khung ẩn thì null', () => {
    assert.equal(Z.fitZoom(0), null);
    assert.equal(Z.fitZoom(1500), 1.25);
    assert.equal(Z.fitZoom(700), 0.8);
    assert.equal(Z.fitZoom(100), 0.4);
});

test('giấy rộng tuỳ chọn (phiếu lương 576px): vừa chiều rộng theo paperPx', () => {
    assert.equal(Z.fitZoom(608, 576), 1);
    assert.equal(Z.fitZoom(400, 576), 0.6);
    assert.equal(Z.fitZoom(700, undefined), Z.fitZoom(700));
    assert.equal(Z.fitZoom(0, 576), null);
});
