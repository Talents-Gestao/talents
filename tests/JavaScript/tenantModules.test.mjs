import test from 'node:test';
import assert from 'node:assert/strict';
import { adminRouteAllowed, matchesRoutePattern } from '../../resources/js/utils/tenantModules.js';

const passeg = ['admin.dashboard', 'admin.notices.*', 'admin.companies.*', 'admin.settings.*', 'admin.users.*', 'admin.empresa-talents.*'];

test('sem lista (Talents), toda rota é liberada', () => {
    assert.equal(adminRouteAllowed('admin.financeiro.dashboard', null), true);
    assert.equal(adminRouteAllowed('admin.ponto.index', undefined), true);
});

test('com lista (PASSEG), só os módulos visíveis', () => {
    assert.equal(adminRouteAllowed('admin.companies.index', passeg), true);
    assert.equal(adminRouteAllowed('admin.companies.users.index', passeg), true);
    assert.equal(adminRouteAllowed('admin.users.index', passeg), true);
    assert.equal(adminRouteAllowed('admin.ponto.index', passeg), false);
    assert.equal(adminRouteAllowed('admin.client-evaluations.create', passeg), false);
    assert.equal(adminRouteAllowed('admin.frases-do-dia.index', passeg), false);
    assert.equal(adminRouteAllowed('admin.comercial.processos.index', passeg), false);
});

test('padrão sem curinga casa só o nome exato; ponto não é curinga', () => {
    assert.equal(matchesRoutePattern('admin.dashboard', 'admin.dashboard'), true);
    assert.equal(matchesRoutePattern('admin.dashboard.monthly-goal.update', 'admin.dashboard'), false);
    assert.equal(matchesRoutePattern('adminXcompanies.index', 'admin.companies.*'), false);
});
