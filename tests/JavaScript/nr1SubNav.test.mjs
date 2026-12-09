import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { describe, it } from 'node:test';
import {
    accentFor,
    campaignSwitchVisit,
    isNr1Path,
    sectionAfterCampaignSwitch,
    subNavBadges,
    subNavItems,
} from '../../resources/js/Components/Nr1Shell/nr1SubNav.js';

const sections = (keys) => keys.map((key) => ({ key, label: key, icon: '', href: `/nr1/${key}` }));
// «Documentos» e «Soluções Talents» saíram do menu: os dois modelos têm o mesmo menu (Visão geral, Resultados, Parecer, Plano de ação).
const LEGACY_MENU = sections(['visao-geral', 'resultados', 'parecer', 'plano-de-acao', 'oportunidades']);
const V11_MENU = sections(['visao-geral', 'resultados', 'parecer', 'plano-de-acao', 'oportunidades']);

describe('lista da sub-sidebar por tipo de campanha', () => {
    it('follows the panel order (Visão geral, Resultados, Parecer, Plano de ação) on both models, without Documentos', () => {
        for (const menu of [LEGACY_MENU, V11_MENU]) {
            const keys = subNavItems(menu, 'parecer').map((item) => item.key);
            assert.deepEqual(keys.slice(0, 4), ['visao-geral', 'resultados', 'parecer', 'plano-de-acao']);
            assert.equal(keys.includes('documentos'), false);
            assert.equal(subNavItems(menu, 'parecer').find((item) => item.active).key, 'parecer');
        }
    });

    it('never leaves an active item that does not exist in the menu', () => {
        assert.equal(subNavItems(V11_MENU, 'documentos').some((item) => item.active), false);
    });

    it('gives every section its own pastel accent from the panel palette, never repeating', () => {
        const PALETTE = ['lilac', 'gold', 'blue', 'coral', 'green', 'gray', 'teal'];
        const keys = ['visao-geral', 'resultados', 'parecer', 'plano-de-acao', 'campanha', 'minha-jornada', 'oportunidades'];
        const accents = keys.map((key, index) => accentFor(key, index));
        for (const accent of accents) {
            assert.ok(PALETTE.includes(accent), accent);
        }
        assert.equal(new Set(accents).size, keys.length, 'cada item com uma cor própria');
        assert.notEqual(accentFor('parecer'), accentFor('resultados'));
        // Item sem cor mapeada cai no ciclo de reserva.
        assert.equal(accentFor('politicas', 5), 'green');
    });

    it('every accent of the sub-nav has its classes', () => {
        const src = read('resources/js/Components/Nr1Shell/Nr1SubNav.vue');
        for (const accent of ['lilac', 'gold', 'blue', 'coral', 'green', 'gray', 'teal']) {
            // Cor fixa (semântica) ou token da marca (lilás: bg-brand-…, tokens.css).
            assert.match(src, new RegExp(`\\n\\s+${accent}: 'bg-(\\[#|brand-[0-9a-f]{6})`), accent);
        }
    });
});

describe('sectionAfterCampaignSwitch', () => {
    it('keeps the current section when it exists for the new campaign (Parecer included, on both models)', () => {
        for (const section of ['visao-geral', 'resultados', 'parecer', 'plano-de-acao']) {
            assert.equal(sectionAfterCampaignSwitch(section, V11_MENU), section);
            assert.equal(sectionAfterCampaignSwitch(section, LEGACY_MENU), section);
        }
    });

    it('falls back to Visão geral (never Campanha NR-1) when the section does not exist in the menu', () => {
        assert.equal(sectionAfterCampaignSwitch('documentos', V11_MENU), 'visao-geral');
        assert.equal(sectionAfterCampaignSwitch('inexistente', V11_MENU), 'visao-geral');
        assert.equal(sectionAfterCampaignSwitch('parecer', sections(['campanha', 'oportunidades'])), 'oportunidades');
        assert.equal(sectionAfterCampaignSwitch('campanha', V11_MENU), 'visao-geral');
    });

    it('builds the visit with the menu href and the company and campaign query', () => {
        const visit = campaignSwitchVisit({ current: 'resultados', menu: V11_MENU }, { company: { id: 9 } }, { id: 7, legacy: true });
        assert.deepEqual(visit, { section: 'resultados', href: '/nr1/resultados', query: { campanha: 7, empresa: 9 } });
        const company = campaignSwitchVisit({ current: 'parecer', menu: LEGACY_MENU }, { company: null }, { id: 6, legacy: false });
        assert.deepEqual(company, { section: 'parecer', href: '/nr1/parecer', query: { campanha: 6 } });
        const withQuery = campaignSwitchVisit(
            { current: 'resultados', menu: [{ key: 'resultados', href: '/nr1/resultados?empresa=1&campanha=2' }] },
            { company: { id: 9 } },
            { id: 7 },
        );
        assert.deepEqual(withQuery, { section: 'resultados', href: '/nr1/resultados', query: { campanha: 7, empresa: 9 } });
    });
});

describe('subNavBadges', () => {
    it('only uses the status already in the header context', () => {
        assert.deepEqual(subNavBadges({ survey: { statusBadge: { label: 'Publicado', tone: 'ok' } } }, V11_MENU), { parecer: { label: 'Publicado', tone: 'ok' } });
        assert.deepEqual(subNavBadges({ survey: { statusBadge: { label: 'Em revisão', tone: 'warn' } } }, LEGACY_MENU), { parecer: { label: 'Em revisão', tone: 'warn' } });
        assert.deepEqual(subNavBadges({ survey: { statusBadge: { label: 'Encerrada', tone: 'gray' } } }, LEGACY_MENU), {});
        assert.deepEqual(subNavBadges({ survey: null }, V11_MENU), {});
        assert.deepEqual(subNavBadges({ collaborator: true, survey: { statusBadge: { label: 'Ativa', tone: 'ok' } } }, V11_MENU), {});
    });
});

const read = (path) => readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');

const menu = [
    { key: 'visao-geral', label: 'Visão geral', icon: '◫', href: '/nr1/visao-geral' },
    { key: 'campanha', label: 'Campanha NR-1', icon: '▶', href: '/nr1/campanha' },
    { key: 'parecer', label: 'Parecer', icon: '✎', href: '/nr1/parecer' },
];

describe('subNavItems', () => {
    it('keeps the server order and marks only the current item as active', () => {
        const items = subNavItems(menu, 'campanha');
        assert.deepEqual(items.map((item) => item.key), ['visao-geral', 'campanha', 'parecer']);
        assert.deepEqual(items.map((item) => item.active), [false, true, false]);
    });

    it('accepts a future section without layout changes, keeping the server glyph as fallback icon', () => {
        const items = subNavItems([...menu, { key: 'politicas', label: 'Políticas NR-1', icon: '§', href: '/nr1/politicas' }], 'politicas');
        assert.equal(items.at(-1).label, 'Políticas NR-1');
        assert.equal(items.at(-1).glyph, '§');
        assert.equal(items.at(-1).active, true);
    });

    it('marks nothing active when the current section is not in the menu and ignores invalid entries', () => {
        assert.ok(subNavItems(menu, 'oportunidades').every((item) => !item.active));
        assert.deepEqual(subNavItems([null, { key: 'x' }, menu[0]], 'visao-geral').map((item) => item.key), ['visao-geral']);
        assert.deepEqual(subNavItems(undefined, 'x'), []);
    });
});

describe('isNr1Path', () => {
    it('matches any /nr1 route, with or without query, and nothing else', () => {
        for (const url of ['/nr1', '/nr1/visao-geral', '/nr1/resultados?empresa=2&campanha=3', '/nr1/empresas', '/nr1/oportunidades#x']) {
            assert.equal(isNr1Path(url), true, url);
        }
        for (const url of ['/nr1x', '/admin/nr1', '/client/surveys', '', null, undefined]) {
            assert.equal(isNr1Path(url), false, String(url));
        }
    });
});

describe('moldura do painel NR-1', () => {
    it('no longer ships the old shell layout, brand, dark sidebar or footer', () => {
        assert.throws(() => read('resources/js/Layouts/Nr1Layout.vue'));
        const sources = [
            'resources/js/Components/Nr1Shell/Nr1Frame.vue',
            'resources/js/Components/Nr1Shell/Nr1SubNav.vue',
            'resources/js/Components/Nr1Shell/ShellHeader.vue',
            'resources/js/Pages/Nr1/Section.vue',
            'resources/css/nr1-shell.css',
        ].map(read).join('\n');
        for (const needle of ['n1-sidebar', 'n1-logo', 'Gestão de Pessoas', '--n1-sidebar', 'n1-menu-toggle']) {
            assert.equal(sources.includes(needle), false, needle);
        }
    });

    it('uses one labelled navigation landmark with aria-current, separate from the main menu', () => {
        const nav = read('resources/js/Components/Nr1Shell/Nr1SubNav.vue');
        assert.match(nav, /aria-label="Navegação do NR-1"/);
        assert.match(nav, /:aria-current="item\.active \? 'page' : undefined"/);
        assert.match(read('resources/js/Components/SidebarLayout.vue'), /aria-label="Menu principal"/);
    });
});

describe('impressão do Plano de ação (V11)', () => {
    it('only the header «Imprimir» remains and the measures open before printing', () => {
        const plan = read('resources/js/Components/Nr1Shell/PlanView.vue');
        assert.doesNotMatch(plan, /Ver impressão do plano/);
        assert.match(plan, /addEventListener\('beforeprint', openAllMeasures\)/);
        assert.match(read('resources/js/Components/Nr1Shell/ShellHeader.vue'), /'plano-de-acao'/);
    });
});

describe('«Solicitar Orçamento Talents» no Plano de ação (V11)', () => {
    it('is a single full-width primary button inside the measures card, after the last measure', () => {
        const plan = read('resources/js/Components/Nr1Shell/PlanView.vue');
        assert.equal(plan.match(/Solicitar Orçamento \{\{ \$org \}\}\s*<\/Nr1Button>/g)?.length, 1, 'um único botão');
        const card = plan.slice(plan.indexOf('title="Medidas preventivas e acompanhamento"'), plan.indexOf('<ServicesBlock'));
        assert.ok(card.indexOf('<MeasureAccordionItem') < card.indexOf('Solicitar Orçamento {{ $org }}'), 'depois da última medida, dentro do card');
        assert.match(card, /variant="primary"[\s\S]*?size="lg"[\s\S]*?block/);
        assert.match(card, /<ShoppingCartIcon class="n1-quote-icon" aria-hidden="true" \/>/);
        assert.doesNotMatch(plan, /SOLICITAR ORÇAMENTO TALENTS|n1-quote-cta/);
    });
});
