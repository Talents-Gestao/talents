/**
 * Módulos do admin no inquilino (prop `tenant.admin_routes`, App\Tenancy\TenantModules). `null` = sem restrição
 * (Talents). Mesmo critério do servidor (Str::is: `*` casa qualquer trecho). Testado em
 * tests/JavaScript/tenantModules.test.mjs.
 */

/** O nome de rota casa com algum padrão («admin.companies.*»)? */
export function matchesRoutePattern(name, pattern) {
    const escaped = String(pattern).replace(/[.+?^${}()|[\]\\]/g, '\\$&').replace(/\*/g, '.*');

    return new RegExp(`^${escaped}$`).test(String(name ?? ''));
}

/** Rota do admin liberada no inquilino? Sem lista (null/undefined), tudo liberado. */
export function adminRouteAllowed(name, patterns) {
    if (!Array.isArray(patterns)) {
        return true;
    }

    return patterns.some((pattern) => matchesRoutePattern(name, pattern));
}
