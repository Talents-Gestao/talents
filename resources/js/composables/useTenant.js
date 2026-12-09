import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { normalizeBasePath, stripTenantBase, withTenantBase } from '@/utils/tenantPath';
import { adminRouteAllowed } from '@/utils/tenantModules';

/**
 * Inquilino corrente (prop Inertia `tenant`, App\Tenancy\TenantBrand): nome da organização para os
 * rótulos («Equipe Talents» → «Equipe PASSEG») e prefixo dos caminhos fixos.
 */
export function useTenant() {
    const page = usePage();
    const tenant = computed(() => page.props.tenant ?? {});
    const basePath = computed(() => normalizeBasePath(tenant.value.base_path));
    const orgName = computed(() => tenant.value.name || 'Talents');

    return {
        tenant,
        orgName,
        basePath,
        isDefaultTenant: computed(() => tenant.value.is_default !== false),
        /** page.url sem o prefixo do inquilino. */
        currentPath: computed(() => stripTenantBase(String(page.url ?? ''), basePath.value)),
        path: (value) => withTenantBase(value, basePath.value),
        strip: (value) => stripTenantBase(value, basePath.value),
        /** Inquilino com módulos do admin restritos (PASSEG: NR-1 e gestão das empresas). */
        restrictedModules: computed(() => Array.isArray(tenant.value.modules)),
        hasModule: (module) => !Array.isArray(tenant.value.modules) || tenant.value.modules.includes(module),
        /** Módulo com item no menu do admin (PASSEG: só o NR-1; Talents: todos). */
        inMenu: (module) => !Array.isArray(tenant.value.menu) || tenant.value.menu.includes(module),
        /** Rota do admin liberada no inquilino (sempre, na Talents). */
        allowsAdminRoute: (name) => adminRouteAllowed(name, tenant.value.admin_routes, tenant.value.admin_routes_excluded),
    };
}
