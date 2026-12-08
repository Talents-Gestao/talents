import test from 'node:test';
import assert from 'node:assert/strict';
import { restoreZiggyBase, ziggyBasePath } from '../../resources/js/utils/tenantPath.js';

test('prefixo do inquilino a partir da URL base do Ziggy', () => {
    assert.equal(ziggyBasePath({ url: 'https://talentsgestao.com' }), '');
    assert.equal(ziggyBasePath({ url: 'https://talentsgestao.com/passeg' }), '/passeg');
    assert.equal(ziggyBasePath({ url: 'https://talentsgestao.com/passeg/' }), '/passeg');
    assert.equal(ziggyBasePath(undefined), '');
});

test('rota relativa do Ziggy recupera o prefixo do inquilino', () => {
    const passeg = { url: 'https://talentsgestao.com/passeg' };
    const talents = { url: 'https://talentsgestao.com' };
    assert.equal(restoreZiggyBase('/admin/dashboard', 'admin.dashboard', false, passeg), '/passeg/admin/dashboard');
    assert.equal(restoreZiggyBase('/admin/dashboard', 'admin.dashboard', false, talents), '/admin/dashboard');
    assert.equal(restoreZiggyBase('https://talentsgestao.com/passeg/admin', 'admin.dashboard', true, passeg), 'https://talentsgestao.com/passeg/admin');
    const router = {};
    assert.equal(restoreZiggyBase(router, undefined, false, passeg), router);
});
