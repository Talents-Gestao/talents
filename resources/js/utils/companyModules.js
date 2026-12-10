/**
 * Marcação dos módulos nos formulários de empresa (PRD 2.4). O plano só pré-preenche: voltar ao plano que estava salvo
 * restaura o que estava salvo; outro plano (ou nenhum) marca os módulos dele e não mexe nos que não vêm de plano
 * (Feedbacks internos). Módulo obrigatório do inquilino fica sempre marcado. Lógica pura, testada em tests/JavaScript/companyModules.test.mjs.
 */
export function modulesForPlan({ options, current, planId, savedPlanId, saved, planModules }) {
    const restored = (planId ?? null) === (savedPlanId ?? null);

    if (restored) {
        return { modules: { ...saved }, restored };
    }

    const keys = planId === null || planId === undefined ? [] : (planModules[planId] ?? []);
    const modules = {};
    for (const option of options) {
        const fromPlan = option.from_plan ? keys.includes(option.key) : Boolean(current[option.key]);
        modules[option.key] = Boolean(option.required) || fromPlan;
    }

    return { modules, restored };
}

/** Aviso só quando havia ajuste manual a perder. */
export function planChangeNotice({ touched, restored }) {
    if (!touched) {
        return null;
    }

    return restored
        ? 'Os módulos voltaram ao que estava salvo; os ajustes que você marcou à mão foram desfeitos. Revise antes de salvar.'
        : 'Os módulos foram preenchidos de novo conforme a assinatura; os ajustes que você marcou à mão foram substituídos. Revise antes de salvar.';
}
