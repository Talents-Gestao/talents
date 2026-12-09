import test from 'node:test';
import assert from 'node:assert/strict';
import { normalizeBasePath, stripTenantBase, withTenantBase } from '../../resources/js/utils/tenantPath.js';

test('normaliza o prefixo', () => {
    assert.equal(normalizeBasePath(''), '');
    assert.equal(normalizeBasePath(null), '');
    assert.equal(normalizeBasePath('/'), '');
    assert.equal(normalizeBasePath('passeg'), '/passeg');
    assert.equal(normalizeBasePath('/passeg/'), '/passeg');
});

test('tira o prefixo do caminho atual', () => {
    assert.equal(stripTenantBase('/passeg/admin/x?y=1', '/passeg'), '/admin/x?y=1');
    assert.equal(stripTenantBase('/passeg', '/passeg'), '/');
    assert.equal(stripTenantBase('/passeg?x=1', '/passeg'), '/?x=1');
    assert.equal(stripTenantBase('/passegx/admin', '/passeg'), '/passegx/admin');
    assert.equal(stripTenantBase('/admin/x', ''), '/admin/x');
});

test('põe o prefixo em caminho fixo, sem duplicar', () => {
    assert.equal(withTenantBase('/admin/mapa-proposito', '/passeg'), '/passeg/admin/mapa-proposito');
    assert.equal(withTenantBase('/passeg/admin', '/passeg'), '/passeg/admin');
    assert.equal(withTenantBase('/admin', ''), '/admin');
    assert.equal(withTenantBase('https://x.com/admin', '/passeg'), 'https://x.com/admin');
    assert.equal(withTenantBase('//cdn/x', '/passeg'), '//cdn/x');
});

test('lê o Ziggy declarado como const pelo @routes (não fica em globalThis) e devolve o prefixo', async () => {
    const vm = await import('node:vm');
    const { ziggyBasePath, restoreZiggyBase } = await import('../../resources/js/utils/tenantPath.js');
    // Igual ao <script> do @routes: const no escopo global, sem propriedade em globalThis.
    vm.runInThisContext('const Ziggy = { url: "https://talentsgestao.com/passeg", routes: {} };');
    assert.equal(globalThis.Ziggy, undefined);
    assert.equal(ziggyBasePath(), '/passeg');
    assert.equal(restoreZiggyBase('/admin/companies', 'admin.companies.index', false), '/passeg/admin/companies');
    assert.equal(restoreZiggyBase('/admin/companies', 'admin.companies.index', false, { url: 'https://talentsgestao.com' }), '/admin/companies');
});
