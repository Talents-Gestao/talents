import { router } from '@inertiajs/vue3';
import { onBeforeUnmount, onMounted } from 'vue';
import { PREVIEW_BLOCKED_MESSAGE, isPreviewAction } from './nr1Preview';
import { useNr1Toast } from './useNr1Toast';

/**
 * Modo prévia: nenhuma ação sai da tela. Bloqueia, dentro do `root`, cliques em links e botões de envio e o envio de
 * formulários; e cancela qualquer visita do Inertia (POST/PATCH dos botões, Link) enquanto a prévia está aberta. Em
 * todos os casos mostra «Ação desabilitada na pré-visualização». O servidor também não grava: a rota da prévia é só
 * leitura e os dados das ações são do cliente, não da Talents.
 *
 * @param {import('vue').Ref<HTMLElement|null>} root
 * @param {() => boolean} enabled
 */
export function useNr1PreviewGuard(root, enabled) {
    const { push } = useNr1Toast();
    let lastToast = 0;
    const warn = () => {
        // Um clique pode disparar o bloqueio do DOM e o do Inertia: um aviso só.
        const now = Date.now();
        if (now - lastToast > 400) push(PREVIEW_BLOCKED_MESSAGE, 'warn');
        lastToast = now;
    };

    const onClick = (event) => {
        const target = event.target instanceof Element ? event.target.closest('a, button, input, [data-preview-action]') : null;
        if (!target || !root.value?.contains(target)) return;
        const action = isPreviewAction({
            tag: target.tagName,
            href: target.getAttribute('href'),
            type: target.getAttribute('type') ?? (target.tagName === 'BUTTON' && target.closest('form') ? 'submit' : 'button'),
            action: target.hasAttribute('data-preview-action'),
        });
        if (!action) return;
        event.preventDefault();
        event.stopPropagation();
        warn();
    };
    const onSubmit = (event) => {
        event.preventDefault();
        event.stopPropagation();
        warn();
    };

    let offBefore = null;
    onMounted(() => {
        if (!enabled() || !root.value) return;
        root.value.addEventListener('click', onClick, true);
        root.value.addEventListener('submit', onSubmit, true);
        offBefore = router.on('before', (event) => {
            event.preventDefault();
            warn();
        });
    });
    onBeforeUnmount(() => {
        root.value?.removeEventListener('click', onClick, true);
        root.value?.removeEventListener('submit', onSubmit, true);
        offBefore?.();
    });
}
