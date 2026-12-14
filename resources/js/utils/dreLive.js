import { parseDreAmount } from './dreAmount.js';

/**
 * Prévia dos totais e resultados do mês enquanto se digita no modo «Lançar valores». É só prévia: depois de salvar,
 * a tela mostra o que o servidor calcula (App\Support\Dre\DreCalculator), e a ordem das contas aqui é a mesma.
 */
const RESULTS = [
    ['net_revenue', 'revenue', ['returns', 'taxes']],
    ['gross_profit', 'net_revenue', ['costs']],
    ['profit_1', 'gross_profit', ['administrative_expenses']],
    ['profit_2', 'profit_1', ['investments']],
    ['net_profit', 'profit_2', ['director_expenses']],
];

/**
 * @param {Array<{ key: string, accounts: Array<{ id: number, months: Record<number, { cents: number }> }> }>} groups
 * @param {Record<string, string>} values texto digitado por «conta-mês»
 * @param {number} month
 * @returns {Record<string, number>} centavos por tópico e por resultado
 */
export function liveTotals(groups, values, month) {
    const totals = {};
    for (const group of groups) {
        totals[group.key] = group.accounts.reduce((sum, account) => {
            const saved = account.months[month]?.cents ?? 0;
            const typed = values[`${account.id}-${month}`];
            const parsed = typed === undefined ? null : parseDreAmount(typed);
            // Valor inválido fica marcado no campo; até corrigir, a prévia usa o que está salvo.
            return sum + (parsed?.ok ? parsed.cents : saved);
        }, 0);
    }
    for (const [result, from, minus] of RESULTS) {
        totals[result] = minus.reduce((value, key) => value - (totals[key] ?? 0), totals[from] ?? 0);
    }
    return totals;
}

/** «R$ 1.234,56» ou «-R$ 1.234,56», como no servidor. */
export function formatDreMoney(cents) {
    const abs = Math.abs(cents);
    const reais = String(Math.floor(abs / 100)).replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    return `${cents < 0 ? '-' : ''}R$ ${reais},${String(abs % 100).padStart(2, '0')}`;
}
