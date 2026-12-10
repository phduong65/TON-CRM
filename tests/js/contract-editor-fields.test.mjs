import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

// File UMD trong public/js: nạp mã nguồn và chạy với `module` giả (giống tests/js/page-tabs-core.test.mjs).
const load = (name) => {
    const sandbox = { exports: {} };
    new Function('module', 'self', readFileSync(new URL('../../public/js/' + name, import.meta.url), 'utf8'))(sandbox, undefined);
    return sandbox.exports;
};const F = load('contract-editor-fields.js');
const DATA = {
    groups: { company: 'Công ty', employee: 'Người lao động', contract: 'Hợp đồng' },
    fields: [
        { key: 'ten_cong_ty', label: 'Tên công ty', group: 'company', aliases: ['company_name'], sensitive: false },
        { key: 'ho_ten', label: 'Họ và tên', group: 'employee', aliases: ['employee_name'], sensitive: false },
        { key: 'so_cccd', label: 'Số CCCD', group: 'employee', aliases: ['identity_number'], sensitive: true },
        { key: 'Bad-Key', label: 'x', group: 'employee' },
        { key: 'ho_ten', label: 'trùng', group: 'employee' },
    ],
};

test('buildCatalog bỏ key sai/trùng, giữ thứ tự nhóm và trường', () => {
    const c = F.buildCatalog(DATA);
    assert.deepEqual(Object.keys(c.byKey), ['ten_cong_ty', 'ho_ten', 'so_cccd']);
    assert.equal(c.byKey.ho_ten.label, 'Họ và tên');
    assert.equal(c.byKey.so_cccd.sensitive, true);
    assert.deepEqual(c.groups.map((g) => [g.id, g.keys]), [['company', ['ten_cong_ty']], ['employee', ['ho_ten', 'so_cccd']], ['contract', []]]);
    assert.deepEqual(F.buildCatalog(null).groups, []);
});

test('resolve nhận key chuẩn, bí danh tiếng Anh, không phân biệt hoa thường', () => {
    const c = F.buildCatalog(DATA);
    assert.equal(F.resolve(c, 'ho_ten'), 'ho_ten');
    assert.equal(F.resolve(c, ' EMPLOYEE_NAME '), 'ho_ten');
    assert.equal(F.resolve(c, 'hack'), null);
    assert.equal(F.resolve(c, '__proto__'), null);
    assert.equal(F.resolve(c, null), null);
});

test('filter tìm theo nhãn không dấu, key, bí danh và bỏ nhóm rỗng', () => {
    const c = F.buildCatalog(DATA);
    assert.deepEqual(F.filter(c, 'ho va').map((g) => g.fields.map((f) => f.key)), [['ho_ten']]);
    assert.deepEqual(F.filter(c, 'CCCD').map((g) => g.id), ['employee']);
    assert.deepEqual(F.filter(c, 'company_name').map((g) => g.fields[0].key), ['ten_cong_ty']);
    assert.equal(F.filter(c, '').length, 2);
    assert.equal(F.filter(c, 'không có').length, 0);
    assert.equal(F.fold('Đốm Sáng'), 'dom sang');
});

test('tokenBefore chỉ khớp {{key}} kết thúc ngay tại con trỏ', () => {
    assert.deepEqual(F.tokenBefore('Ông {{ho_ten}}', 14), { start: 4, end: 14, key: 'ho_ten' });
    assert.deepEqual(F.tokenBefore('A {{ Employee_Name }}x', 21), { start: 2, end: 21, key: 'Employee_Name' });
    assert.equal(F.tokenBefore('Ông {{ho_ten}} x', 16), null);
    assert.equal(F.tokenBefore('{{1abc}}', 8), null);
    assert.equal(F.tokenBefore('{{ho_ten}', 9), null);
    assert.equal(F.FIELD_TYPE, 'application/x-contract-field');
});
