import { test } from 'node:test';
import assert from 'node:assert/strict';
import { formatDreMoney, liveTotals } from '../../resources/js/utils/dreLive.js';

// Janeiro do exemplo de três meses dos testes PHP (Tests\Support\DreThreeMonthExample).
const january = {
    revenue: 8_050_000,
    returns: 150_000,
    taxes: 483_000,
    costs: 3_720_000,
    administrative_expenses: 750_000,
    investments: 250_000,
    director_expenses: 1_500_000,
};
const groups = Object.entries(january).map(([key, cents], index) => ({
    key,
    accounts: [{ id: index + 1, months: { 1: { cents } } }],
}));

test('os resultados seguem a ordem do DRE, com os números do exemplo', () => {
    const totals = liveTotals(groups, {}, 1);

    assert.equal(totals.net_revenue, 7_417_000);
    assert.equal(totals.gross_profit, 3_697_000);
    assert.equal(totals.profit_1, 2_947_000);
    assert.equal(totals.profit_2, 2_697_000);
    assert.equal(totals.net_profit, 1_197_000);
});

test('o valor digitado vale na hora; inválido mantém o salvo; vazio vale zero', () => {
    assert.equal(liveTotals(groups, { '4-1': '40.000,00' }, 1).net_profit, 917_000);
    assert.equal(liveTotals(groups, { '4-1': 'abc' }, 1).costs, 3_720_000);
    assert.equal(liveTotals(groups, { '4-1': '' }, 1).costs, 0);
});

test('prejuízo aparece com sinal, no formato do servidor', () => {
    const totals = liveTotals(groups, { '1-1': '0' }, 1);

    assert.ok(totals.net_profit < 0);
    assert.equal(formatDreMoney(totals.net_profit), '-R$ 68.530,00');
    assert.equal(formatDreMoney(5), 'R$ 0,05');
    assert.equal(formatDreMoney(99_999_999_999), 'R$ 999.999.999,99');
});
