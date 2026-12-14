import { parseDreAmount } from '@/utils/dreAmount';
import { router, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref, watch } from 'vue';

/**
 * Valores digitados na grade do DRE (texto pt-BR), compartilhados por todas as seções. O que ainda não foi salvo
 * sobrevive às recargas da página (trocar período, criar conta); trocar de ano descarta.
 */
export function useDreEntries(grid) {
    const values = reactive({});
    const original = reactive({});
    const serverErrors = ref({});
    const saving = ref(false);
    let loadedYear = null;

    const keyOf = (accountId, month) => `${accountId}-${month}`;

    const load = () => {
        const current = grid();
        const sameYear = current.year === loadedYear;
        const seen = new Set();
        for (const group of current.groups) {
            for (const account of group.accounts) {
                for (let month = 1; month <= 12; month += 1) {
                    const key = keyOf(account.id, month);
                    const input = account.months[month]?.input ?? '';
                    if (!sameYear || values[key] === undefined || values[key] === original[key]) {
                        values[key] = input;
                    }
                    original[key] = input;
                    seen.add(key);
                }
            }
        }
        Object.keys(values).filter((k) => !seen.has(k)).forEach((k) => {
            delete values[k];
            delete original[k];
        });
        loadedYear = current.year;
    };
    watch(grid, load, { immediate: true });

    const dirtyKeys = computed(() => Object.keys(values).filter((k) => values[k] !== original[k]));
    const localError = (key) => {
        const parsed = parseDreAmount(values[key] ?? '');
        return parsed.ok ? null : parsed.message;
    };
    const errorFor = (key) => localError(key) ?? serverErrors.value[key] ?? null;
    const hasLocalErrors = computed(() => dirtyKeys.value.some((k) => localError(k)));

    const discard = () => {
        Object.keys(values).forEach((k) => {
            values[k] = original[k];
        });
        serverErrors.value = {};
    };

    const save = () => {
        if (!dirtyKeys.value.length || hasLocalErrors.value || saving.value) {
            return;
        }
        const sent = dirtyKeys.value.map((key) => {
            const [accountId, month] = key.split('-').map(Number);
            return { key, account_id: accountId, month, value: values[key] };
        });
        saving.value = true;
        serverErrors.value = {};
        router.put(
            route('admin.dre.lancamentos.update'),
            { year: grid().year, entries: sent.map(({ key, ...entry }) => entry) },
            {
                preserveScroll: true,
                onSuccess: () => {
                    // Mês fechado ou conta desativada voltam como aviso: o digitado fica na tela.
                    if (!usePage().props.flash?.error) {
                        sent.forEach(({ key }) => {
                            values[key] = original[key];
                        });
                    }
                },
                onError: (errors) => {
                    const mapped = {};
                    for (const [field, message] of Object.entries(errors)) {
                        const match = /^entries\.(\d+)\.value$/.exec(field);
                        if (match && sent[Number(match[1])]) {
                            mapped[sent[Number(match[1])].key] = message;
                        }
                    }
                    serverErrors.value = mapped;
                },
                onFinish: () => {
                    saving.value = false;
                },
            },
        );
    };

    return reactive({ values, original, keyOf, dirtyKeys, errorFor, hasLocalErrors, saving, save, discard });
}
