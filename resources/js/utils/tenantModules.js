/**
 * Módulos do admin no inquilino (props `tenant.admin_routes` e `tenant.admin_routes_excluded`,
 * App\Tenancy\TenantModules). `null` = sem restrição (Talents). Mesmo critério do servidor (Str::is: `*` casa
 * qualquer trecho). Testado em tests/JavaScript/tenantModules.test.mjs.
 */

/** O nome de rota casa com algum padrão («admin.companies.*»)? */
export function matchesRoutePattern(name, pattern) {
    const escaped = String(pattern).replace(/[.+?^${}()|[\]\\]/g, '\\$&').replace(/\*/g, '.*');

    return new RegExp(`^${escaped}$`).test(String(name ?? ''));
}

/** Rota do admin liberada no inquilino? Sem lista (null/undefined), tudo liberado. Exclusões vencem. */
export function adminRouteAllowed(name, patterns, excluded = null) {
    if (!Array.isArray(patterns)) {
        return true;
    }

    const allowed = patterns.some((pattern) => matchesRoutePattern(name, pattern));
    const blocked = Array.isArray(excluded) && excluded.some((pattern) => matchesRoutePattern(name, pattern));

    return allowed && !blocked;
}
