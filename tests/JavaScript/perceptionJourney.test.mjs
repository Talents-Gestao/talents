import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import {
    JOURNEY_STEPS,
    clearProgress,
    journeyStepIndex,
    perceptionProgressKey,
    readProgress,
    writeProgress,
} from '../../resources/js/utils/perceptionQuestionnaire.js';

function memoryStorage(initial = {}) {
    const data = { ...initial };

    return {
        getItem: (key) => (key in data ? data[key] : null),
        setItem: (key, value) => {
            data[key] = String(value);
        },
        removeItem: (key) => {
            delete data[key];
        },
        data,
    };
}

describe('jornada por link da empresa', () => {
    it('tem as três etapas na ordem', () => {
        assert.deepEqual(JOURNEY_STEPS, ['Vídeo', 'Perguntas', 'Pesquisa']);
        assert.equal(journeyStepIndex('intro'), 0);
        assert.equal(journeyStepIndex('video'), 0);
        assert.equal(journeyStepIndex('questions'), 1);
        assert.equal(journeyStepIndex('survey'), 2);
    });

    it('a chave de retomada separa inquilino, público e link', () => {
        const a = perceptionProgressKey('passeg', 'owner', 'abcdefghijklmnopqrstuvwxyz');
        const b = perceptionProgressKey('talents', 'owner', 'abcdefghijklmnopqrstuvwxyz');
        const c = perceptionProgressKey('passeg', 'employee', 'abcdefghijklmnopqrstuvwxyz');
        assert.equal(new Set([a, b, c]).size, 3);
        assert.ok(!a.includes('uvwxyz'), 'só o começo do token entra na chave');
    });

    it('grava e retoma o passo das perguntas, e limpa depois do envio', () => {
        const storage = memoryStorage();
        const key = perceptionProgressKey('talents', 'employee', 'token-1');
        assert.equal(readProgress(storage, key), null);

        writeProgress(storage, key, { demandas_sobrecarga: 3, lideranca_gestao: 2 }, 2);
        assert.deepEqual(readProgress(storage, key), { answers: { demandas_sobrecarga: 3, lideranca_gestao: 2 }, index: 2 });

        clearProgress(storage, key);
        assert.equal(readProgress(storage, key), null);
    });

    it('não confia no que está no navegador: descarta lixo e valores que não são inteiros', () => {
        const key = 'k';
        assert.equal(readProgress(memoryStorage({ [key]: 'não é json' }), key), null);
        assert.equal(readProgress(memoryStorage({ [key]: JSON.stringify({ stage: 'video', answers: {}, index: 0 }) }), key), null);
        assert.deepEqual(
            readProgress(memoryStorage({ [key]: JSON.stringify({ stage: 'questions', answers: { a: 3, b: '4', c: null }, index: -2 }) }), key),
            { answers: { a: 3 }, index: 0 },
        );
        assert.equal(readProgress(null, key), null);
    });

    it('sem armazenamento disponível não quebra', () => {
        const broken = {
            getItem: () => {
                throw new Error('bloqueado');
            },
            setItem: () => {
                throw new Error('bloqueado');
            },
            removeItem: () => {
                throw new Error('bloqueado');
            },
        };
        assert.equal(readProgress(broken, 'k'), null);
        assert.doesNotThrow(() => writeProgress(broken, 'k', {}, 0));
        assert.doesNotThrow(() => clearProgress(broken, 'k'));
    });
});
