import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import { PLAYBACK_RATE_KEY, PLAYBACK_RATES, playbackRateLabel, readPlaybackRate, writePlaybackRate } from '../../resources/js/utils/perceptionQuestionnaire.js';

const memory = () => {
    const data = {};

    return { getItem: (k) => (k in data ? data[k] : null), setItem: (k, v) => { data[k] = v; }, data };
};

describe('velocidade do vídeo das boas-vindas', () => {
    it('oferece 1x, 1,25x, 1,5x e 2x, com 1x como padrão', () => {
        assert.deepEqual(PLAYBACK_RATES, [1, 1.25, 1.5, 2]);
        assert.equal(readPlaybackRate(memory()), 1);
        assert.deepEqual(PLAYBACK_RATES.map(playbackRateLabel), ['1x', '1,25x', '1,5x', '2x']);
    });

    it('lembra a escolha e ignora valores fora das opções', () => {
        const storage = memory();
        writePlaybackRate(storage, 1.5);
        assert.equal(readPlaybackRate(storage), 1.5);
        writePlaybackRate(storage, 3);
        assert.equal(storage.data[PLAYBACK_RATE_KEY], '1.5');
        storage.setItem(PLAYBACK_RATE_KEY, '16');
        assert.equal(readPlaybackRate(storage), 1);
    });

    it('armazenamento que falha não quebra: lê 1x e não grava', () => {
        const broken = { getItem: () => { throw new Error('x'); }, setItem: () => { throw new Error('x'); } };
        assert.equal(readPlaybackRate(broken), 1);
        assert.doesNotThrow(() => writePlaybackRate(broken, 2));
        assert.equal(readPlaybackRate(undefined), 1);
    });
});
