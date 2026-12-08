/**
 * Nome da organização do inquilino (Talents na raiz, PASSEG em /passeg) para textos montados no
 * script (toasts, rótulos em listas). Definido no app.js a partir da prop `tenant`; nos templates,
 * use `$org`.
 */
export function setOrgName(name) {
    globalThis.__tenantOrgName = name ? String(name) : 'Talents';
}

export function orgName() {
    return globalThis.__tenantOrgName || 'Talents';
}
