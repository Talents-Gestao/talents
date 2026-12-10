/**
 * Layout da tela «Meu perfil» (Pages/Profile/Edit). Na Talents, o de sempre; num inquilino (/passeg) o perfil usa a moldura
 * dele (sidebar, módulos e marca): a do admin para a equipe interna e a do portal para os usuários de empresa. Lógica
 * pura, testada em tests/JavaScript/profileLayout.test.mjs.
 *
 * @returns {'authenticated'|'admin'|'client'}
 */
export function profileLayoutKind({ isDefaultTenant, role }) {
    if (isDefaultTenant) {
        return 'authenticated';
    }

    return role === 'super_admin' ? 'admin' : 'client';
}
