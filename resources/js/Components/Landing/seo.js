/**
 * Dados estruturados (schema.org) das páginas públicas. As URLs são absolutas a partir de
 * `seo.siteUrl` (APP_URL, enviado pelo servidor), para saírem iguais no SSR e no navegador.
 */
export const SITE_NAME = 'Talents Gestão de Pessoas';
export const CONTACT_EMAIL = 'contato@talentsgestao.com';
// TODO: preencher com o CNPJ da Talents (ex.: 00.000.000/0000-00). Vazio, o rodapé não mostra a linha.
export const COMPANY_CNPJ = '';

const join = (siteUrl, path = '/') => `${siteUrl ?? ''}${path === '/' ? '/' : path}`;

export function organizationJsonLd(siteUrl, description) {
    return {
        '@context': 'https://schema.org',
        '@type': 'ProfessionalService',
        '@id': `${join(siteUrl)}#organization`,
        name: SITE_NAME,
        description,
        url: join(siteUrl),
        logo: join(siteUrl, '/images/logo.png'),
        image: join(siteUrl, '/images/logo.png'),
        areaServed: 'BR',
        serviceType: [
            'Contratação de talentos',
            'Recrutamento e seleção estratégica',
            'Consultoria estratégica em gestão de pessoas',
            'Desenvolvimento humano',
            'Liderança',
            'Cultura organizacional',
            'Gestão de riscos psicossociais NR-1',
        ],
        email: CONTACT_EMAIL,
        address: {
            '@type': 'PostalAddress',
            addressLocality: 'Várzea Paulista',
            addressRegion: 'SP',
            addressCountry: 'BR',
        },
    };
}

export function websiteJsonLd(siteUrl) {
    return {
        '@context': 'https://schema.org',
        '@type': 'WebSite',
        '@id': `${join(siteUrl)}#website`,
        name: SITE_NAME,
        url: join(siteUrl),
        inLanguage: 'pt-BR',
        publisher: { '@id': `${join(siteUrl)}#organization` },
    };
}

/** Trilha Home › página. `items`: [{ name, path }], sem a Home. */
export function breadcrumbJsonLd(siteUrl, items) {
    return {
        '@context': 'https://schema.org',
        '@type': 'BreadcrumbList',
        itemListElement: [{ name: 'Home', path: '/' }, ...items].map((item, i) => ({
            '@type': 'ListItem',
            position: i + 1,
            name: item.name,
            item: join(siteUrl, item.path),
        })),
    };
}

export function serviceJsonLd(siteUrl, { name, description, path }) {
    return {
        '@context': 'https://schema.org',
        '@type': 'Service',
        name,
        description,
        url: join(siteUrl, path),
        areaServed: 'BR',
        provider: {
            '@type': 'ProfessionalService',
            '@id': `${join(siteUrl)}#organization`,
            name: SITE_NAME,
            url: join(siteUrl),
        },
    };
}

/** JSON dentro de <script>: `<` escapado para o conteúdo nunca fechar a tag. */
export function serializeJsonLd(data) {
    return JSON.stringify(data).replace(/</g, '\\u003c');
}
