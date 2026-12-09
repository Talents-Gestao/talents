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

test('exclusões vencem dentro de um módulo liberado (PASSEG: métricas de ponto e metodologia)', () => {
    const allowed = ['admin.dashboard', 'admin.companies.*', 'admin.nr1-videos.*'];
    const excluded = ['admin.companies.rhid-metrics', 'admin.companies.methodology-templates.*'];
    assert.equal(adminRouteAllowed('admin.companies.show', allowed, excluded), true);
    assert.equal(adminRouteAllowed('admin.companies.rhid-metrics', allowed, excluded), false);
    assert.equal(adminRouteAllowed('admin.companies.methodology-templates.attach', allowed, excluded), false);
    assert.equal(adminRouteAllowed('admin.settings.edit', allowed, excluded), false);
    assert.equal(adminRouteAllowed('admin.companies.rhid-metrics', null, excluded), true);
});
