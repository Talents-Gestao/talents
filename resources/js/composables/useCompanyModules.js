import { ref, watch } from 'vue';
import { modulesForPlan, planChangeNotice } from '@/utils/companyModules';

/** Liga o plano escolhido às marcações de módulo de um formulário Inertia (`form.plan_id` e `form.modules`). */
export function useCompanyModules(form, { options, saved, savedPlanId, planModules }) {
    const touched = ref(false);
    const notice = ref(null);

    const toggle = (key, checked) => {
        form.modules[key] = checked;
        touched.value = true;
        notice.value = null;
    };

    watch(
        () => form.plan_id,
        (planId) => {
            const { modules, restored } = modulesForPlan({
                options,
                current: form.modules,
                planId,
                savedPlanId,
                saved,
                planModules,
            });
            form.modules = modules;
            notice.value = planChangeNotice({ touched: touched.value, restored });
            touched.value = false;
        },
    );

    return { notice, toggle };
}
