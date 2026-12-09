/**
 * Prefixo do inquilino (ex.: "/passeg") nos caminhos do navegador. Lógica pura, testada em
 * tests/JavaScript/tenantPath.test.mjs. Na Talents (raiz) o prefixo é "" e nada muda.
 *
 * `page.url` do Inertia traz o prefixo; as comparações de menu ativo usam o caminho sem ele, e
 * os hrefs fixos ganham o prefixo.
 */

/** Normaliza o prefixo: "" ou "/passeg" (sem barra final). */
export function normalizeBasePath(base) {
    const value = String(base ?? '').trim().replace(/\/+$/, '');
    if (value === '' || value === '/') {
        return '';
    }

    return value.startsWith('/') ? value : `/${value}`;
}

/** Caminho sem o prefixo do inquilino ("/passeg/admin/x" → "/admin/x"). */
export function stripTenantBase(url, base) {
    const prefix = normalizeBasePath(base);
    const value = String(url ?? '');
    if (prefix === '') {
        return value;
    }
    if (value === prefix) {
        return '/';
    }
    if (value.startsWith(`${prefix}/`) || value.startsWith(`${prefix}?`) || value.startsWith(`${prefix}#`)) {
        const rest = value.slice(prefix.length);

        return rest.startsWith('/') ? rest : `/${rest}`;
    }

    return value;
}

/** Caminho com o prefixo do inquilino ("/admin/x" → "/passeg/admin/x"); idempotente. */
export function withTenantBase(path, base) {
    const prefix = normalizeBasePath(base);
    const value = String(path ?? '');
    if (prefix === '' || !value.startsWith('/') || value.startsWith('//')) {
        return value;
    }
    if (value === prefix || value.startsWith(`${prefix}/`) || value.startsWith(`${prefix}?`)) {
        return value;
    }

    return `${prefix}${value}`;
}

/**
 * Configuração do Ziggy da página. O `@routes` do Blade declara `const Ziggy = {...}` num <script> comum: um
 * `const` global não vira propriedade de `globalThis`, então ler só `globalThis.Ziggy` dava `undefined` e o
 * prefixo do inquilino sumia de todo `route()` dos templates (no /passeg, «Clientes» ia para /admin/companies da
 * Talents e caía no login de lá). Mesma ordem de busca do próprio Ziggy.
 */
export function currentZiggyConfig() {
    // eslint-disable-next-line no-undef
    return typeof Ziggy !== 'undefined' ? Ziggy : globalThis.Ziggy;
}

/**
 * Prefixo do inquilino a partir da URL base do Ziggy (APP_URL + prefixo, vinda do servidor).
 * Na Talents a URL base não tem caminho e o prefixo é "".
 */
export function ziggyBasePath(config) {
    const url = (config ?? currentZiggyConfig())?.url;
    if (!url) {
        return '';
    }
    try {
        return normalizeBasePath(new URL(url).pathname);
    } catch {
        return '';
    }
}

/**
 * O Ziggy relativo tira o caminho da URL base ("/passeg/admin/x" vira "/admin/x"): aqui o prefixo
 * volta. Rota absoluta, `route()` sem nome (objeto Router) e resultados não-texto passam direto.
 */
export function restoreZiggyBase(result, name, absolute, config) {
    if (!name || absolute || typeof result !== 'string') {
        return result;
    }

    return withTenantBase(result, ziggyBasePath(config));
}
