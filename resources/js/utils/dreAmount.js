/**
 * Valor digitado no lançamento do DRE (pt-BR). Mesma regra do servidor (App\Support\Dre\DreAmountParser), que
 * sempre valida de novo: aceita 1.234,56, 1234,56, 1234 e 1.234 (mil); vazio vale zero; recusa negativo, texto,
 * ponto decimal (1234.56) e mais de 2 casas. Aqui só para marcar o campo antes de enviar.
 */
const PATTERN = /^(\d{1,3}(?:\.\d{3})+|\d+)(?:,(\d{1,2}))?$/;

export const DRE_MAX_CENTS = 99_999_999_999;

/** @param {unknown} input @returns {string} */
export function normalizeDreAmount(input) {
    return String(input ?? '')
        .replace(/[\s ]/g, '')
        .replace(/^R\$/, '');
}

/**
 * @param {unknown} input
 * @returns {{ ok: true, cents: number } | { ok: false, message: string }}
 */
export function parseDreAmount(input) {
    const value = normalizeDreAmount(input);
    if (value === '') {
        return { ok: true, cents: 0 };
    }
    if (value.startsWith('-')) {
        return { ok: false, message: 'O valor não pode ser negativo.' };
    }
    const match = PATTERN.exec(value);
    if (!match) {
        return { ok: false, message: 'Valor inválido. Use o formato 1.234,56.' };
    }
    const reais = match[1].replace(/\./g, '').replace(/^0+/, '');
    if (reais.length > 9) {
        return { ok: false, message: 'O valor máximo por conta e mês é R$ 999.999.999,99.' };
    }
    const cents = Number(reais || '0') * 100 + Number((match[2] ?? '0').padEnd(2, '0'));
    return { ok: true, cents };
}
