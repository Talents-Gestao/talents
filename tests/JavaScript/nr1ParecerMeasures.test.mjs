import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { describe, it } from 'node:test';

const read = (path) => readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');

describe('bloco «Plano de ação» do Parecer (Talents)', () => {
    // Só o código (sem o comentário que explica o que saiu).
    const block = read('resources/js/Components/Nr1Legacy/ParecerMeasures.vue').replace(/\/\*\*[\s\S]*?\*\//, '');
    const card = read('resources/js/Components/Nr1Legacy/ParecerMeasureCard.vue');

    it('keeps «Atualizar medidas», the last generation date and the new header text, without «Nova medida»', () => {
        assert.match(block, /Revise as ações geradas pela Mia antes de publicar\./);
        assert.match(block, /Atualizar medidas/);
        assert.match(block, /Última geração da Mia/);
        assert.doesNotMatch(block, /Nova medida|Registrar medida|measures\.store|\bMeasureCard\b/);
    });

    it('shows index, factor, band, sectors and an editable «Ação proposta» with «Salvar» per card', () => {
        for (const kept of ['Índice', 'factor_label', 'LevelPill', 'Setores apontados', 'Ação proposta', '>Salvar<', 'urls.suggestion']) {
            assert.ok(card.includes(kept), kept);
        }
    });

    it('drops the old workflow fields and badges from the card', () => {
        for (const gone of ['Indicador', 'Responsável sugerido', 'Prazo sugerido', 'Origem do prazo', 'Andamento', 'Execução, evidências', 'Editar a sugestão não confirma', 'Sugestão Talents', 'Proposta<', 'MeasureDetails']) {
            assert.ok(!card.includes(gone), gone);
            assert.ok(!block.includes(gone), gone);
        }
    });
});
