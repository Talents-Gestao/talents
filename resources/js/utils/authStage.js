/**
 * Regras puras da tela de autenticação (testadas em tests/JavaScript/auth-stage.test.mjs).
 */

/** Frases que já existem na landing (resources/views/landing/home.blade.php). Não inventar texto aqui. */
export const LANDING_PHRASES = [
    'Contratação estratégica de lideranças para decisões que movem o negócio.',
    'O melhor currículo nem sempre representa a melhor contratação.',
    'Uma boa contratação começa antes da busca.',
    '4 pilares para transformar pessoas e fortalecer empresas.',
    'Atuamos em parceria com o seu RH.',
];

export function greetingFor(hour) {
    if (hour >= 5 && hour < 12) {
        return 'Bom dia';
    }

    return hour >= 12 && hour < 18 ? 'Boa tarde' : 'Boa noite';
}

/** Quantidade de nós da constelação conforme a área do palco e a potência do aparelho. */
export function nodeCount({ width, height, coarse = false, cores = 8, memory = 8 }) {
    const max = coarse || width < 700 ? 34 : 90;
    const weak = cores <= 4 || memory <= 4;
    const n = Math.min(max, Math.round((width * height) / 11000));

    return Math.max(12, weak ? Math.round(n * 0.6) : n);
}

/** Vértices (fim de cada comando M, L e C, em coordenadas absolutas) de um path SVG. */
export function pathVertices(d) {
    const tokens = String(d).match(/[A-Za-z]|-?\d*\.?\d+/g) ?? [];
    const size = { M: 2, L: 2, C: 6 };
    const points = [];
    let command = null;
    let numbers = [];

    for (const token of tokens) {
        if (/[A-Za-z]/.test(token)) {
            command = token;
            numbers = [];
            continue;
        }
        numbers.push(Number(token));
        if (numbers.length === size[command]) {
            points.push([numbers[numbers.length - 2], numbers[numbers.length - 1]]);
            numbers = [];
        }
    }

    return points;
}

/** Amostra `count` pontos distribuídos por igual ao longo da lista. */
export function samplePoints(points, count) {
    if (points.length <= count) {
        return points.slice();
    }

    return Array.from({ length: count }, (_, i) => points[Math.floor((i * points.length) / count)]);
}

/** Estado das asas conforme o campo de senha. */
export function privacyState({ focused, revealed }) {
    if (!focused) {
        return 'open';
    }

    return revealed ? 'peek' : 'closed';
}

const channels = (hex) =>
    /^#[0-9a-f]{6}$/i.test(hex ?? '') ? [1, 3, 5].map((i) => parseInt(hex.slice(i, i + 2), 16)) : null;

const blend = (a, b, t) => a.map((v, i) => Math.round(v + (b[i] - v) * t));

/**
 * Marca do palco a partir da prop `tenant`. A Talents usa os tokens do CSS; os demais inquilinos recebem as
 * próprias cores (canais RGB nas variáveis --c-*) e o próprio logo, sem borboleta, frases nem link da landing.
 */
export function authBrand(tenant) {
    if (tenant?.is_default !== false) {
        return { isTalents: true, vars: {}, accent: null, logoUrl: null, name: null };
    }

    const primary = channels(tenant.primary_color) ?? [31, 41, 55];
    const accent = channels(tenant.secondary_color) ?? blend(primary, [255, 255, 255], 0.55);
    const rgb = (value) => value.join(' ');

    return {
        isTalents: false,
        vars: {
            '--c-deep': rgb(primary),
            '--c-mid': rgb(blend(primary, [255, 255, 255], 0.14)),
            '--c-accent': rgb(accent),
            '--c-end': rgb(blend(primary, [0, 0, 0], 0.35)),
            '--c-tint': rgb(blend(primary, [255, 255, 255], 0.86)),
        },
        accent,
        logoUrl: tenant.logo_url || null,
        name: tenant.legal_name || tenant.name,
    };
}
