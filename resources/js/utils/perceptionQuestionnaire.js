/**
 * Lógica pura do questionário de percepção das boas-vindas (PRD 7.14): destaque do termo da dimensão, progresso,
 * avanço automático, teclado e montagem do envio. Sem Vue, para o node --test.
 */

/**
 * Quebra o texto em partes, com o termo entre asteriscos destacado («*Demandas e Sobrecarga*»).
 *
 * @param {string} text
 * @returns {{ text: string, strong: boolean }[]}
 */
export function emphasisParts(text) {
    const parts = [];
    const source = String(text ?? '');
    const pattern = /\*([^*]+)\*/g;
    let last = 0;
    let match;
    while ((match = pattern.exec(source)) !== null) {
        if (match.index > last) {
            parts.push({ text: source.slice(last, match.index), strong: false });
        }
        parts.push({ text: match[1], strong: true });
        last = match.index + match[0].length;
    }
    if (last < source.length) {
        parts.push({ text: source.slice(last), strong: false });
    }

    return parts;
}

/** Texto sem os asteriscos (rótulos acessíveis). */
export function plainText(text) {
    return emphasisParts(text).map((part) => part.text).join('');
}

/** «3 de 7» (índice começa em 0). */
export function progressLabel(index, total) {
    if (!total) {
        return '';
    }
    const current = Math.min(Math.max(index, 0), total - 1) + 1;

    return `${current} de ${total}`;
}

/** Fração de perguntas respondidas (0 a 1), para a barra de progresso. */
export function answeredFraction(questions, answers) {
    if (!questions?.length) {
        return 0;
    }

    return answeredCount(questions, answers) / questions.length;
}

export function answeredCount(questions, answers) {
    return (questions ?? []).filter((q) => isValidValue(answers?.[q.dimension])).length;
}

/** «Enviar» só com todas as perguntas respondidas na escala 1–4. */
export function canSubmit(questions, answers) {
    return !!questions?.length && answeredCount(questions, answers) === questions.length;
}

export function isValidValue(value) {
    return Number.isInteger(value) && value >= 1 && value <= 4;
}

/**
 * Índice a mostrar depois de responder a pergunta `index`: a próxima ainda sem resposta (ou a seguinte), sem passar
 * da última.
 */
export function nextIndexAfterAnswer(questions, answers, index) {
    const total = questions?.length ?? 0;
    if (total === 0) {
        return 0;
    }
    for (let i = index + 1; i < total; i += 1) {
        if (!isValidValue(answers?.[questions[i].dimension])) {
            return i;
        }
    }

    return Math.min(index + 1, total - 1);
}

export function previousIndex(index) {
    return Math.max(0, index - 1);
}

/**
 * Tecla nas opções: 1–4 escolhem; setas movem o foco (sem escolher); Enter/Espaço escolhem a focada.
 *
 * @param {string} key
 * @param {number} focusedValue  valor da opção com foco (1–4)
 * @param {number[]} values  valores da escala, em ordem
 * @returns {{ type: 'select', value: number } | { type: 'focus', value: number } | null}
 */
export function optionKeyAction(key, focusedValue, values) {
    const list = values?.length ? values : [1, 2, 3, 4];
    if (/^[1-9]$/.test(key)) {
        const value = Number(key);

        return list.includes(value) ? { type: 'select', value } : null;
    }
    const position = Math.max(0, list.indexOf(focusedValue));
    if (key === 'ArrowRight' || key === 'ArrowDown') {
        return { type: 'focus', value: list[Math.min(list.length - 1, position + 1)] };
    }
    if (key === 'ArrowLeft' || key === 'ArrowUp') {
        return { type: 'focus', value: list[Math.max(0, position - 1)] };
    }
    if (key === 'Home') {
        return { type: 'focus', value: list[0] };
    }
    if (key === 'End') {
        return { type: 'focus', value: list[list.length - 1] };
    }
    if ((key === 'Enter' || key === ' ') && list.includes(focusedValue)) {
        return { type: 'select', value: focusedValue };
    }

    return null;
}

/** Corpo do POST: só as dimensões do questionário, valores inteiros. */
export function buildSubmission(questions, answers, videoCompleted) {
    const payload = {};
    (questions ?? []).forEach((q) => {
        payload[q.dimension] = answers?.[q.dimension];
    });

    return { answers: payload, video_completed: !!videoCompleted };
}

/** Chave do localStorage que evita responder de novo no mesmo navegador (nada vai ao servidor). */
export function employeeDoneKey(tenantKey, token) {
    return `perception-employee-done:${tenantKey || 'talents'}:${String(token ?? '').slice(0, 16)}`;
}

/**
 * Vídeo sem avançar: se a pessoa tentar pular para além do que já assistiu, volta para lá.
 *
 * @returns {number|null} tempo para onde voltar, ou null quando o salto é permitido
 */
export function seekGuard(requestedTime, maxWatched, tolerance = 0.75) {
    return requestedTime > maxWatched + tolerance ? maxWatched : null;
}

/** Links de compartilhamento do card «Convide sua equipe». */
export function shareLinks(url, companyName) {
    const message = `Olá! A ${companyName || 'empresa'} quer ouvir você. Leva poucos minutos e é anônimo: ${url}`;

    return {
        whatsapp: `https://wa.me/?text=${encodeURIComponent(message)}`,
        email: `mailto:?subject=${encodeURIComponent('Sua opinião sobre o nosso ambiente de trabalho')}&body=${encodeURIComponent(message)}`,
    };
}

/** Mensagem do modal de sucesso, por público. */
export const SUCCESS_MESSAGES = {
    owner: 'Obrigado por responder! Suas respostas foram registradas.',
    employee: 'Obrigado por responder! Suas respostas são anônimas e ajudam a empresa a melhorar o ambiente de trabalho.',
};

/** Fecha sozinho só no modal do empresário/admin (6 s); a página dos colaboradores não fecha. */
export function successAutoCloseMs(audience) {
    return audience === 'owner' ? 6000 : null;
}

/**
 * Estado do envio das respostas. O modal de sucesso só aparece depois que o servidor confirma; em erro o
 * questionário continua na tela, com as respostas e a mensagem, e o botão vira «Tentar novamente».
 *
 * @param {{ phase: 'questions'|'sending'|'success', error: string }} state
 * @param {{ type: 'submit'|'success'|'error'|'finish', message?: string }} event
 */
export function submitReducer(state, event) {
    const current = state ?? { phase: 'questions', error: '' };
    switch (event?.type) {
        case 'submit':
            return current.phase === 'success' ? current : { phase: 'sending', error: '' };
        case 'success':
            return { phase: 'success', error: '' };
        case 'error':
            return { phase: 'questions', error: event.message || 'Não foi possível enviar. Tente de novo.' };
        case 'finish':
            // Terminou sem sucesso nem erro de validação (falha de rede, erro do servidor): volta ao questionário.
            return current.phase === 'sending' ? { phase: 'questions', error: current.error || 'Não foi possível enviar. Tente de novo.' } : current;
        default:
            return current;
    }
}

/** Rótulo do botão de envio. */
export function submitLabel(submitting, errorMessage) {
    if (submitting) {
        return 'Enviando…';
    }

    return errorMessage ? 'Tentar novamente' : 'Enviar';
}

/**
 * Aviso do card do link do empresário: qual campanha a pesquisa usa. Sem campanha aberta, o link termina nas 7
 * perguntas; com mais de uma, vale a mais recente.
 *
 * @param {{ title: string|null, active_count: number }|null|undefined} campaign
 */
export function ownerLinkNote(campaign) {
    if (!campaign || !campaign.title) {
        return 'Nenhuma campanha aberta agora: o link termina nas 7 perguntas e avisa que a pesquisa ainda não foi aberta.';
    }
    const base = `A pesquisa usa a campanha «${campaign.title}».`;

    return campaign.active_count > 1 ? `${base} Há ${campaign.active_count} campanhas abertas; vale a mais recente.` : base;
}

/** Etapas da jornada por link da empresa (PRD 7.14): vídeo → 7 perguntas → pesquisa NR-1. */
export const JOURNEY_STEPS = ['Vídeo', 'Perguntas', 'Pesquisa'];

/** Posição (0 a 2) na barra de progresso da jornada: o vídeo e a abertura são a 0; as perguntas, a 1; a pesquisa, a 2. */
export function journeyStepIndex(stage) {
    if (stage === 'survey') {
        return 2;
    }

    return stage === 'questions' ? 1 : 0;
}

/** Chave do localStorage com o passo em andamento das 7 perguntas (só neste navegador; nada vai ao servidor). */
export function perceptionProgressKey(tenantKey, scope, token) {
    return `perception-progress:${scope}:${tenantKey || 'talents'}:${String(token ?? '').slice(0, 16)}`;
}

/**
 * Passo salvo para retomar ao recarregar: só as respostas e a pergunta atual. Devolve null se não houver ou se estiver
 * inválido (nunca confia no que está no navegador).
 *
 * @param {{ getItem: (key: string) => string|null }|null|undefined} storage
 * @returns {{ answers: Record<string, number>, index: number }|null}
 */
export function readProgress(storage, key) {
    try {
        const saved = JSON.parse(storage?.getItem(key) ?? 'null');
        if (!saved || saved.stage !== 'questions' || typeof saved.answers !== 'object' || saved.answers === null) {
            return null;
        }
        const answers = {};
        Object.entries(saved.answers).forEach(([dimension, value]) => {
            if (Number.isInteger(value)) {
                answers[dimension] = value;
            }
        });

        return { answers, index: Number.isInteger(saved.index) && saved.index >= 0 ? saved.index : 0 };
    } catch {
        return null;
    }
}

export function writeProgress(storage, key, answers, index) {
    try {
        storage?.setItem(key, JSON.stringify({ stage: 'questions', answers, index }));
    } catch {
        // Sem localStorage (navegação privada): segue sem retomada.
    }
}

export function clearProgress(storage, key) {
    try {
        storage?.removeItem(key);
    } catch {
        // Idem.
    }
}

/** Velocidades do vídeo das boas-vindas (chips abaixo do player). A conclusão continua pelo `ended`. */
export const PLAYBACK_RATES = [1, 1.25, 1.5, 2];
export const PLAYBACK_RATE_KEY = 'perception-playback-rate';

/** Velocidade lembrada; 1x quando não há, quando o valor não é uma das opções ou o armazenamento falha. */
export function readPlaybackRate(storage) {
    try {
        const saved = Number(storage?.getItem(PLAYBACK_RATE_KEY));

        return PLAYBACK_RATES.includes(saved) ? saved : 1;
    } catch {
        return 1;
    }
}

export function writePlaybackRate(storage, rate) {
    if (!PLAYBACK_RATES.includes(rate)) {
        return;
    }
    try {
        storage?.setItem(PLAYBACK_RATE_KEY, String(rate));
    } catch {
        // Navegação privada ou armazenamento cheio: a escolha vale só nesta visita.
    }
}

/** Rótulo do chip: 1x, 1,25x, 1,5x, 2x. */
export const playbackRateLabel = (rate) => `${String(rate).replace('.', ',')}x`;
