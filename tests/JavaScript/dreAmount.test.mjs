import assert from 'node:assert/strict';
import { test } from 'node:test';
import { parseDreAmount } from '../../resources/js/utils/dreAmount.js';

test('aceita os formatos pt-BR e vazio vale zero', () => {
    assert.deepEqual(parseDreAmount('1.234,56'), { ok: true, cents: 123456 });
    assert.deepEqual(parseDreAmount('1234,56'), { ok: true, cents: 123456 });
    assert.deepEqual(parseDreAmount('1.234'), { ok: true, cents: 123400 });
    assert.deepEqual(parseDreAmount('10,5'), { ok: true, cents: 1050 });
    assert.deepEqual(parseDreAmount(' R$ 0,01 '), { ok: true, cents: 1 });
    assert.deepEqual(parseDreAmount(''), { ok: true, cents: 0 });
    assert.deepEqual(parseDreAmount(null), { ok: true, cents: 0 });
    assert.deepEqual(parseDreAmount('999.999.999,99'), { ok: true, cents: 99999999999 });
});

test('recusa negativo, texto, ponto decimal, três casas e acima do máximo', () => {
    assert.equal(parseDreAmount('-1,00').ok, false);
    assert.equal(parseDreAmount('abc').ok, false);
    assert.equal(parseDreAmount('1234.56').ok, false);
    assert.equal(parseDreAmount('1,234').ok, false);
    assert.equal(parseDreAmount('1.000.000.000,00').ok, false);
    assert.match(parseDreAmount('-1').message, /negativo/);
});
