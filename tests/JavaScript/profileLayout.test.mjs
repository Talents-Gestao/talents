import test from 'node:test';
import assert from 'node:assert/strict';
import { profileLayoutKind } from '../../resources/js/utils/profileLayout.js';
import { restoreZiggyBase } from '../../resources/js/utils/tenantPath.js';

test('na Talents o perfil segue no layout de sempre, qualquer que seja o papel', () => {
    for (const role of ['super_admin', 'company_admin', 'company_user']) {
        assert.equal(profileLayoutKind({ isDefaultTenant: true, role }), 'authenticated');
    }
});

test('no inquilino o perfil usa a moldura dele', () => {
    assert.equal(profileLayoutKind({ isDefaultTenant: false, role: 'super_admin' }), 'admin');
    assert.equal(profileLayoutKind({ isDefaultTenant: false, role: 'company_admin' }), 'client');
    assert.equal(profileLayoutKind({ isDefaultTenant: false, role: 'company_user' }), 'client');
});

test('o link «Meu perfil» do menu leva o prefixo do inquilino', () => {
    assert.equal(restoreZiggyBase('/profile', 'profile.edit', false, { url: 'https://x.com/passeg' }), '/passeg/profile');
    assert.equal(restoreZiggyBase('/profile', 'profile.edit', false, { url: 'https://x.com' }), '/profile');
});
