import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

// File UMD trong public/js: nạp mã nguồn và chạy với `module` giả (giống tests/js/page-tabs-core.test.mjs).
const load = (name) => {
    const sandbox = { exports: {} };
    new Function('module', 'self', readFileSync(new URL('../../public/js/' + name, import.meta.url), 'utf8'))(sandbox, undefined);
    return sandbox.exports;
};const P = load('contract-editor-paste.js');
const F = load('contract-editor-fields.js');
const C = F.buildCatalog({ groups: { employee: 'Người lao động' }, fields: [{ key: 'ho_ten', label: 'Họ và tên', group: 'employee', aliases: ['employee_name'] }] });

test('cleanStyle giữ đúng thuộc tính như ContractHtmlSanitizer::cleanStyle()', () => {
    assert.equal(P.cleanStyle('TEXT-ALIGN: Center; color:red; font-size: 13pt; font-family: Arial'), 'text-align:center;font-size:13pt;font-family:Arial');
    assert.equal(P.cleanStyle('font-family: Comic Sans MS'), '', 'font ngoài danh sách bị bỏ');
    assert.equal(P.cleanStyle('font-size:40pt;font-size:7pt;width:50%;text-indent:1cm;margin-left:7cm;line-height:1.5'), 'width:50%;text-indent:1cm;line-height:1.5');
    assert.equal(P.cleanStyle('background:url(javascript:alert(1))'), '');
    assert.equal(P.cleanStyle(''), '');
});

test('textToHtml giống ContractTextToHtml phía PHP', () => {
    assert.equal(P.textToHtml('A\n\nB  ', C), '<p>A</p><p><br></p><p>B</p>');
    assert.equal(P.textToHtml('Ông {{ EMPLOYEE_NAME }} & <b>', C), '<p>Ông <span data-field="ho_ten" contenteditable="false">Họ và tên</span> &amp; &lt;b&gt;</p>');
    assert.equal(P.textToHtml('{{hack}}', C), '<p>{{hack}}</p>');
    assert.equal(P.lineToHtml('<script>x</script>', C), '&lt;script&gt;x&lt;/script&gt;');
    assert.equal(P.textToHtml('a\r\nb', null), '<p>a</p><p>b</p>');
});

test('danh sách thẻ cho phép khớp PHP và luôn bỏ ảnh/phương tiện', () => {
    assert.deepEqual(P.TAGS, ['p', 'br', 'strong', 'b', 'em', 'i', 'u', 'span', 'div', 'h1', 'h2', 'h3', 'h4', 'ul', 'ol', 'li', 'table', 'thead', 'tbody', 'tr', 'td', 'th', 'colgroup', 'col']);
    for (const tag of ['script', 'style', 'iframe', 'img', 'svg', 'video']) assert.ok(P.DROP.includes(tag), tag);
});
