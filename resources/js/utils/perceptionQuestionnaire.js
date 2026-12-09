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
