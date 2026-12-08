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
 * Prefixo do inquilino a partir da URL base do Ziggy (APP_URL + prefixo, vinda do servidor).
 * Na Talents a URL base não tem caminho e o prefixo é "".
 */
export function ziggyBasePath(config) {
    const url = (config ?? globalThis.Ziggy)?.url;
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
