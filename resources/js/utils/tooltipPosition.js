/**
 * Onde pôr um balão (tooltip) em relação ao elemento que o abre, em coordenadas da janela (position: fixed).
 * Tenta o lado preferido e inverte quando não cabe (acima → abaixo → direita → esquerda); no eixo cruzado, o balão
 * fica centrado no elemento mas nunca sai da janela, e a seta continua apontando para o centro do elemento.
 *
 * @param {{ top: number, bottom: number, left: number, right: number, width: number, height: number }} anchor
 * @param {{ width: number, height: number }} tip
 * @param {{ width: number, height: number }} viewport
 * @returns {{ placement: 'top'|'bottom'|'left'|'right', top: number, left: number, arrow: number }}
 *   `arrow`: distância da seta à borda esquerda (acima/abaixo) ou ao topo (lados) do balão.
 */
export function placeTooltip(anchor, tip, viewport, { preferred = 'top', gap = 8, margin = 8, arrowInset = 12 } = {}) {
    const fits = {
        top: anchor.top - gap - tip.height >= margin,
        bottom: anchor.bottom + gap + tip.height <= viewport.height - margin,
        right: anchor.right + gap + tip.width <= viewport.width - margin,
        left: anchor.left - gap - tip.width >= margin,
    };
    const order = [preferred, ...['top', 'bottom', 'right', 'left'].filter((p) => p !== preferred)];
    const placement = order.find((p) => fits[p])
        ?? (anchor.top > viewport.height - anchor.bottom ? 'top' : 'bottom');

    const clamp = (value, min, max) => Math.min(Math.max(value, min), Math.max(min, max));
    const centerX = anchor.left + anchor.width / 2;
    const centerY = anchor.top + anchor.height / 2;

    if (placement === 'top' || placement === 'bottom') {
        const left = clamp(centerX - tip.width / 2, margin, viewport.width - margin - tip.width);
        const top = placement === 'top' ? anchor.top - gap - tip.height : anchor.bottom + gap;
        return { placement, top, left, arrow: clamp(centerX - left, arrowInset, tip.width - arrowInset) };
    }

    const top = clamp(centerY - tip.height / 2, margin, viewport.height - margin - tip.height);
    const left = placement === 'right' ? anchor.right + gap : anchor.left - gap - tip.width;
    return { placement, top, left, arrow: clamp(centerY - top, arrowInset, tip.height - arrowInset) };
}
