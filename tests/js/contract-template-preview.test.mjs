import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

// File UMD trong public/js: nạp mã nguồn và chạy với `module` giả (giống tests/js/page-tabs-core.test.mjs).
const load = (name) => {
    const sandbox = { exports: {} };
    new Function('module', 'self', readFileSync(new URL('../../public/js/' + name, import.meta.url), 'utf8'))(sandbox, undefined);
    return sandbox.exports;
};const P = load('contract-template-preview.js');

test('payload: người mẫu có hợp đồng → contract_id; chưa có → employee_id; trống → blank', () => {
    const base = { html: '<p>a</p>', templateId: 5, branchId: '2' };
    assert.deepEqual(P.payload({ ...base, mode: 'sample', sample: { contract_id: 9, employee_id: 3 } }), { html: '<p>a</p>', template_id: 5, branch_id: 2, contract_id: 9 });
    assert.deepEqual(P.payload({ ...base, mode: 'sample', sample: { contract_id: null, employee_id: 3 } }), { html: '<p>a</p>', template_id: 5, branch_id: 2, employee_id: 3 });
    assert.deepEqual(P.payload({ ...base, mode: 'blank', sample: { contract_id: 9 } }), { html: '<p>a</p>', template_id: 5, branch_id: 2, blank: true });
    assert.deepEqual(P.payload({ mode: 'sample', sample: null }), { html: '', template_id: null, branch_id: null, blank: true });
});

test('missingText', () => {
    assert.equal(P.missingText(['Địa chỉ', 'Điện thoại']), 'Thiếu: Địa chỉ, Điện thoại.');
    assert.equal(P.missingText([]), '');
    assert.equal(P.missingText(undefined), '');
});

test('chỉ cho tải bản đang xem khi có hợp đồng và chi nhánh mẫu khớp', () => {
    const sample = { contract_id: 9, branch_id: 2 };
    assert.equal(P.canDownloadCurrent({ branch_id: null }, sample, 'sample'), true);
    assert.equal(P.canDownloadCurrent({ branch_id: 2 }, sample, 'sample'), true);
    assert.equal(P.canDownloadCurrent({ branch_id: 3 }, sample, 'sample'), false);
    assert.equal(P.canDownloadCurrent({ branch_id: null }, sample, 'blank'), false);
    assert.equal(P.canDownloadCurrent({ branch_id: null }, { contract_id: null, branch_id: 2 }, 'sample'), false);
    assert.equal(P.currentDownloadUrl('/contract-templates/__ID__/preview', 4, 9), '/contract-templates/4/preview?contract_id=9&download=1');
    assert.equal(P.currentDownloadUrl('/p?x=1', 4, 9), '/p?x=1&contract_id=9&download=1');
});
