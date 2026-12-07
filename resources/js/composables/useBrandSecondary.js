import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { parseHex } from '@/utils/brandTheme';

/**
 * A empresa do portal tem cor secundária válida? Só então os destaques (contadores, item ativo do menu, rótulos dos
 * cartões escuros) trocam de cor; sem ela, e no /admin (onde `portal.secondary_color` é sempre nulo), nada muda.
 */
export function useBrandSecondary() {
    const page = usePage();

    return computed(() => parseHex(page.props.portal?.secondary_color ?? null) !== null);
}
