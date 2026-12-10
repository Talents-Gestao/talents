import test from 'node:test';
import assert from 'node:assert/strict';
import { modulesForPlan, planChangeNotice } from '../../resources/js/utils/companyModules.js';

const options = [
    { key: 'nr1', from_plan: true },
    { key: 'tarefas', from_plan: true },
    { key: 'feedbacks', from_plan: false },
];
const planModules = { 1: ['nr1'], 2: ['nr1', 'tarefas'] };
const saved = { nr1: false, tarefas: true, feedbacks: false };
const run = (planId, current = saved) => modulesForPlan({ options, current, planId, savedPlanId: 1, saved, planModules });

test('outro plano marca os módulos dele e não mexe nos Feedbacks', () => {
    assert.deepEqual(run(2).modules, { nr1: true, tarefas: true, feedbacks: false });
    assert.deepEqual(run(2, { ...saved, feedbacks: true }).modules, { nr1: true, tarefas: true, feedbacks: true });
});

test('«Sem assinatura» desmarca o que vem de plano', () => {
    assert.deepEqual(run(null, { nr1: true, tarefas: true, feedbacks: true }).modules, { nr1: false, tarefas: false, feedbacks: true });
});

test('voltar ao plano salvo restaura o que estava salvo', () => {
    const { modules, restored } = run(1, { nr1: true, tarefas: false, feedbacks: true });
    assert.equal(restored, true);
    assert.deepEqual(modules, saved);
});

test('módulo obrigatório fica marcado com ou sem assinatura', () => {
    const result = modulesForPlan({ options: [{ key: 'nr1', from_plan: true, required: true }], current: { nr1: true }, planId: null, savedPlanId: 1, saved: { nr1: true }, planModules });
    assert.deepEqual(result.modules, { nr1: true });
});

test('o aviso só aparece quando havia ajuste manual a perder', () => {
    assert.equal(planChangeNotice({ touched: false, restored: false }), null);
    assert.equal(planChangeNotice({ touched: false, restored: true }), null);
    assert.match(planChangeNotice({ touched: true, restored: false }), /conforme a assinatura/);
    assert.match(planChangeNotice({ touched: true, restored: true }), /voltaram ao que estava salvo/);
});
