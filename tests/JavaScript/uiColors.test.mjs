import assert from 'node:assert/strict';
import { readFileSync, readdirSync, statSync } from 'node:fs';
import { join } from 'node:path';
import { test } from 'node:test';

const tokens = readFileSync(new URL('../../resources/css/tokens.css', import.meta.url), 'utf8');
const uiCss = readFileSync(new URL('../../resources/css/ui.css', import.meta.url), 'utf8');

const channel = (name) => {
    const m = tokens.match(new RegExp(`--${name}:\\s*(\\d+) (\\d+) (\\d+);`));
    assert.ok(m, `token --${name} ausente em tokens.css`);
    return m.slice(1).map(Number);
};
const lum = ([r, g, b]) => {
    const f = (v) => ((v /= 255) <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4);
    return 0.2126 * f(r) + 0.7152 * f(g) + 0.0722 * f(b);
};
const contrast = (a, b) => {
    const [hi, lo] = [lum(a), lum(b)].sort((x, y) => y - x);
    return (hi + 0.05) / (lo + 0.05);
};
const WHITE = [255, 255, 255];

test('texto secundário (slate-400/500/600) tem contraste AA sobre branco e sobre slate-50', () => {
    for (const step of [400, 500, 600]) {
        assert.ok(contrast(channel(`slate-${step}`), WHITE) >= 4.5, `slate-${step} sobre branco`);
        assert.ok(contrast(channel(`slate-${step}`), channel('slate-50')) >= 4.5, `slate-${step} sobre slate-50`);
        assert.ok(contrast(channel(`gray-${step}`), WHITE) >= 4.5, `gray-${step} sobre branco`);
    }
});

test('cores semânticas 600 sustentam texto branco em AA e texto sobre branco', () => {
    for (const name of ['emerald', 'green', 'sky', 'amber', 'red', 'rose']) {
        if (!new RegExp(`--${name}-600:`).test(tokens)) continue;
        assert.ok(contrast(channel(`${name}-600`), WHITE) >= 4.5, `${name}-600 sobre branco`);
    }
});

test('a faixa tem variante clara para botões secundários, voltar e Nr1Button', () => {
    for (const sel of ['.ui-header-auto:not(:has(.ui-banner)) .ui-btn--secondary', '.ui-backlink', '.n1b--secondary']) {
        assert.ok(uiCss.includes(sel), `regra on-dark ausente: ${sel}`);
    }
});

/** Padrões de cor proibidos em .vue: o total por arquivo não pode passar do registrado na base. */
const FORBIDDEN = {
    'texto claro demais para fundo branco': /\btext-(?:slate|gray|zinc|neutral|stone)-(?:100|200|300)\b/g,
    'branco sobre branco': /class="[^"]*\btext-white\b[^"]*\bbg-white\b[^"]*"|class="[^"]*\bbg-white\b[^"]*\btext-white\b[^"]*"/g,
    'família violeta fora da marca': /\b(?:text|bg|border|ring|from|to|via)-(?:violet|purple|fuchsia|indigo)-\d{2,3}\b/g,
};

const walk = (dir) =>
    readdirSync(dir).flatMap((n) => {
        const p = join(dir, n);
        return statSync(p).isDirectory() ? walk(p) : p.endsWith('.vue') ? [p] : [];
    });

test('nenhum .vue passa da base de cores proibidas (só diminui)', () => {
    const root = new URL('../../resources/js', import.meta.url).pathname.replace(/^\/([A-Za-z]:)/, '$1');
    const baseline = JSON.parse(readFileSync(new URL('./fixtures/forbidden-colors-baseline.json', import.meta.url), 'utf8'));
    const found = {};
    for (const file of walk(root)) {
        const src = readFileSync(file, 'utf8');
        const rel = file.slice(root.length + 1).replaceAll('\\', '/');
        for (const [label, re] of Object.entries(FORBIDDEN)) {
            const n = (src.match(re) ?? []).length;
            if (n) (found[rel] ??= {})[label] = n;
        }
    }
    const excess = [];
    for (const [file, labels] of Object.entries(found)) {
        for (const [label, n] of Object.entries(labels)) {
            const allowed = baseline[file]?.[label] ?? 0;
            if (n > allowed) excess.push(`${file}: ${label} (${n} > ${allowed})`);
        }
    }
    assert.deepEqual(excess, [], `Cor proibida nova (ver tokens e Ui*):\n${excess.join('\n')}`);
});
