import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import {
    answeredCount,
    answeredFraction,
    SUCCESS_MESSAGES,
    buildSubmission,
    canSubmit,
    emphasisParts,
    employeeDoneKey,
    nextIndexAfterAnswer,
    optionKeyAction,
    plainText,
    previousIndex,
    progressLabel,
    seekGuard,
    submitLabel,
    submitReducer,
    successAutoCloseMs,
    shareLinks,
} from '../../resources/js/utils/perceptionQuestionnaire.js';

const questions = [
    'demandas_sobrecarga',
    'autonomia_organizacao',
    'lideranca_gestao',
    'seguranca_psicologica',
    'relacionamentos_clima',
    'esgotamento_saude_emocional',
    'percepcao_organizacional',
].map((dimension) => ({ dimension, text: `Pergunta sobre *${dimension}*?` }));

describe('perceptionQuestionnaire', () => {
    it('destaca o termo entre asteriscos sem mostrar os asteriscos', () => {
        assert.deepEqual(emphasisParts('Pensando em *Demandas e Sobrecarga*, com que frequência?'), [
            { text: 'Pensando em ', strong: false },
            { text: 'Demandas e Sobrecarga', strong: true },
            { text: ', com que frequência?', strong: false },
        ]);
        assert.equal(plainText('Em *Percepção Organizacional*, com'), 'Em Percepção Organizacional, com');
        assert.deepEqual(emphasisParts('Sem destaque'), [{ text: 'Sem destaque', strong: false }]);
    });

    it('mostra o progresso «3 de 7» e a fração respondida', () => {
        assert.equal(progressLabel(2, 7), '3 de 7');
        assert.equal(progressLabel(0, 7), '1 de 7');
        assert.equal(progressLabel(9, 7), '7 de 7');
        assert.equal(progressLabel(0, 0), '');
        assert.equal(answeredFraction(questions, { demandas_sobrecarga: 2 }), 1 / 7);
    });

    it('só habilita Enviar com as 7 respostas válidas (1 a 4)', () => {
        const answers = {};
        assert.equal(canSubmit(questions, answers), false);
        questions.slice(0, 6).forEach((q) => { answers[q.dimension] = 3; });
        assert.equal(canSubmit(questions, answers), false);
        answers.percepcao_organizacional = 5;
        assert.equal(canSubmit(questions, answers), false, 'fora da escala');
        answers.percepcao_organizacional = '4';
        assert.equal(canSubmit(questions, answers), false, 'texto não vale');
        answers.percepcao_organizacional = 4;
        assert.equal(canSubmit(questions, answers), true);
        assert.equal(answeredCount(questions, answers), 7);
        assert.equal(canSubmit([], {}), false);
    });

    it('avança para a próxima sem resposta e não passa da última', () => {
        assert.equal(nextIndexAfterAnswer(questions, { demandas_sobrecarga: 1 }, 0), 1);
        const answered = { demandas_sobrecarga: 1, autonomia_organizacao: 2, lideranca_gestao: 3 };
        // Voltou à primeira e mudou: segue para a primeira ainda sem resposta.
        assert.equal(nextIndexAfterAnswer(questions, answered, 0), 3);
        const all = Object.fromEntries(questions.map((q) => [q.dimension, 2]));
        assert.equal(nextIndexAfterAnswer(questions, all, 2), 3);
        assert.equal(nextIndexAfterAnswer(questions, all, 6), 6);
        assert.equal(previousIndex(0), 0);
        assert.equal(previousIndex(3), 2);
    });

    it('teclado: 1–4 escolhem, setas movem o foco, Enter escolhe a focada', () => {
        const values = [1, 2, 3, 4];
        assert.deepEqual(optionKeyAction('3', 1, values), { type: 'select', value: 3 });
        assert.equal(optionKeyAction('7', 1, values), null);
        assert.deepEqual(optionKeyAction('ArrowRight', 2, values), { type: 'focus', value: 3 });
        assert.deepEqual(optionKeyAction('ArrowRight', 4, values), { type: 'focus', value: 4 });
        assert.deepEqual(optionKeyAction('ArrowLeft', 1, values), { type: 'focus', value: 1 });
        assert.deepEqual(optionKeyAction('ArrowUp', 3, values), { type: 'focus', value: 2 });
        assert.deepEqual(optionKeyAction('End', 1, values), { type: 'focus', value: 4 });
        assert.deepEqual(optionKeyAction('Enter', 2, values), { type: 'select', value: 2 });
        assert.deepEqual(optionKeyAction(' ', 4, values), { type: 'select', value: 4 });
        assert.equal(optionKeyAction('a', 1, values), null);
    });

    it('monta o envio só com as dimensões do questionário', () => {
        const answers = { ...Object.fromEntries(questions.map((q) => [q.dimension, 1])), extra: 4 };
        const body = buildSubmission(questions, answers, true);
        assert.deepEqual(Object.keys(body.answers), questions.map((q) => q.dimension));
        assert.equal(body.video_completed, true);
        assert.equal(buildSubmission(questions, {}, undefined).video_completed, false);
    });

    it('não deixa pular o vídeo para além do que já foi assistido', () => {
        assert.equal(seekGuard(30, 10), 10);
        assert.equal(seekGuard(10.5, 10), null);
        assert.equal(seekGuard(2, 10), null, 'voltar é permitido');
    });

    it('chave local de «já respondeu» por inquilino e link, e links de compartilhamento', () => {
        assert.equal(employeeDoneKey('passeg', 'abcdefghijklmnopqrstuvwxyz'), 'perception-employee-done:passeg:abcdefghijklmnop');
        assert.notEqual(employeeDoneKey('talents', 'abc'), employeeDoneKey('passeg', 'abc'));
        const links = shareLinks('https://exemplo.test/colaboradores/x', 'Acme');
        assert.match(links.whatsapp, /^https:\/\/wa\.me\/\?text=/);
        assert.ok(decodeURIComponent(links.whatsapp).includes('https://exemplo.test/colaboradores/x'));
        assert.match(links.email, /^mailto:\?subject=/);
    });
});

describe('envio das respostas e modal de sucesso', () => {
    const initial = submitReducer(null, {});

    it('sucesso do servidor mostra o modal (fase success)', () => {
        let s = submitReducer(initial, { type: 'submit' });
        assert.equal(s.phase, 'sending');
        s = submitReducer(s, { type: 'success' });
        s = submitReducer(s, { type: 'finish' });
        assert.deepEqual(s, { phase: 'success', error: '' });
    });

    it('erro mantém o questionário com a mensagem e o botão «Tentar novamente»', () => {
        let s = submitReducer(initial, { type: 'submit' });
        s = submitReducer(s, { type: 'error', message: 'Responda todas as perguntas.' });
        s = submitReducer(s, { type: 'finish' });
        assert.deepEqual(s, { phase: 'questions', error: 'Responda todas as perguntas.' });
        assert.equal(submitLabel(false, s.error), 'Tentar novamente');
    });

    it('falha sem resposta de validação (rede/servidor) volta ao questionário com mensagem genérica', () => {
        let s = submitReducer(initial, { type: 'submit' });
        s = submitReducer(s, { type: 'finish' });
        assert.equal(s.phase, 'questions');
        assert.match(s.error, /Não foi possível enviar/);
    });

    it('novo envio limpa o erro; envio depois do sucesso não muda nada', () => {
        const withError = { phase: 'questions', error: 'x' };
        assert.deepEqual(submitReducer(withError, { type: 'submit' }), { phase: 'sending', error: '' });
        const done = { phase: 'success', error: '' };
        assert.equal(submitReducer(done, { type: 'submit' }), done);
    });

    it('rótulo do botão e fechamento automático por público', () => {
        assert.equal(submitLabel(true, ''), 'Enviando…');
        assert.equal(submitLabel(false, ''), 'Enviar');
        assert.equal(successAutoCloseMs('owner'), 6000);
        assert.equal(successAutoCloseMs('employee'), null);
        assert.match(SUCCESS_MESSAGES.owner, /foram registradas/);
        assert.match(SUCCESS_MESSAGES.employee, /são anônimas/);
    });
});
