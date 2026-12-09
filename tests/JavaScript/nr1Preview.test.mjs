import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { describe, it } from 'node:test';
import {
    PREVIEW_BLOCKED_MESSAGE,
    PREVIEW_PHONE_WIDTH,
    PREVIEW_UNPUBLISHED_MESSAGE,
    canPreview,
    isPreviewAction,
    nextTabIndex,
    previewTabs,
    sectionView,
} from '../../resources/js/Components/Nr1Shell/nr1Preview.js';

const read = (path) => readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');

const LINKS = {
    'visao-geral': '/nr1/previa-cliente/visao-geral?empresa=1&campanha=2',
    resultados: '/nr1/previa-cliente/resultados?empresa=1&campanha=2',
    parecer: '/nr1/previa-cliente/parecer?empresa=1&campanha=2',
    'plano-de-acao': '/nr1/previa-cliente/plano-de-acao?empresa=1&campanha=2',
};
const MENU = [
    { key: 'visao-geral', label: 'Visão geral' },
    { key: 'resultados', label: 'Resultados' },
    { key: 'parecer', label: 'Parecer' },
    { key: 'plano-de-acao', label: 'Plano de ação' },
    { key: 'oportunidades', label: 'Oportunidades' },
];

describe('prévia «Ver como o cliente»: regras', () => {
    it('opens tabs in the sidebar order, starting on the current section', () => {
        const { tabs, initial } = previewTabs(LINKS, MENU, 'parecer');
        assert.deepEqual(tabs.map((tab) => tab.label), ['Visão geral', 'Resultados', 'Parecer', 'Plano de ação']);
        assert.equal(initial, 'parecer');
        assert.equal(previewTabs(LINKS, MENU, 'oportunidades').initial, 'visao-geral');
        assert.deepEqual(previewTabs(null, MENU, 'parecer'), { tabs: [], initial: null });
    });

    it('is offered only on the sections the client opens and only when the server sends the links (Talents)', () => {
        assert.equal(canPreview(LINKS, 'plano-de-acao'), true);
        assert.equal(canPreview(LINKS, 'oportunidades'), false);
        assert.equal(canPreview(LINKS, 'campanha'), false);
        assert.equal(canPreview(null, 'plano-de-acao'), false);
    });

    it('blocks navigation, downloads and submits, but keeps interface buttons working', () => {
        assert.equal(isPreviewAction({ tag: 'A', href: '/client/surveys/1/documents/download' }), true);
        assert.equal(isPreviewAction({ tag: 'A', href: '#solucoes-talents' }), false);
        assert.equal(isPreviewAction({ tag: 'A', href: null }), false);
        assert.equal(isPreviewAction({ tag: 'BUTTON', type: 'submit' }), true);
        assert.equal(isPreviewAction({ tag: 'BUTTON', type: 'button' }), false);
        assert.equal(isPreviewAction({ tag: 'DIV', action: true }), true);
    });

    it('moves between tabs with arrows, Home and End', () => {
        assert.equal(nextTabIndex(3, 4, 'ArrowRight'), 0);
        assert.equal(nextTabIndex(0, 4, 'ArrowLeft'), 3);
        assert.equal(nextTabIndex(2, 4, 'Home'), 0);
        assert.equal(nextTabIndex(1, 4, 'End'), 3);
        assert.equal(nextTabIndex(1, 4, 'Enter'), 1);
    });

    it('uses the same screen choice as the page', () => {
        assert.equal(sectionView({ plan: {} }), 'plan');
        assert.equal(sectionView({ documents: {} }), 'documents');
        assert.equal(sectionView({ key: 'x' }), null);
        assert.equal(sectionView(null), null);
    });

    it('keeps the agreed texts and the phone frame width', () => {
        assert.equal(PREVIEW_BLOCKED_MESSAGE, 'Ação desabilitada na pré-visualização');
        assert.equal(PREVIEW_UNPUBLISHED_MESSAGE, 'O cliente ainda não vê esta seção: os resultados ficam visíveis só após a publicação.');
        assert.equal(PREVIEW_PHONE_WIDTH, 390);
    });
});

describe('prévia «Ver como o cliente»: telas', () => {
    const header = read('resources/js/Components/Nr1Shell/ShellHeader.vue');
    const dialog = read('resources/js/Components/Nr1Shell/ClientPreviewDialog.vue');
    const body = read('resources/js/Components/Nr1Shell/Nr1SectionBody.vue');
    const page = read('resources/js/Pages/Nr1/Section.vue');
    const guard = read('resources/js/Components/Nr1Shell/useNr1PreviewGuard.js');

    it('puts a single «Ver como o cliente» in the main header (left of the news icon), only when the preview links exist', () => {
        assert.match(header, /canPreview\(props\.shell\.preview, props\.shell\.current\)/);
        assert.match(header, /<template v-if="previewable">\s*<Teleport defer to="#app-header-actions">/);
        assert.match(header, /<EyeIcon class="nr1-preview-trigger-icon" aria-hidden="true" \/>Ver como o cliente/);
        // Celular: só o ícone, com nome acessível e dica.
        assert.match(header, /<Teleport defer to="#app-header-actions-mobile">\s*<button[^>]*aria-label="Ver como o cliente"[^>]*title="Ver como o cliente"/);
        // Saiu do card da campanha: nenhum Nr1Button de prévia no cabeçalho do painel.
        assert.doesNotMatch(header, /<Nr1Button[^>]*data-client-preview/);
        // O layout só oferece as áreas vazias, à esquerda do jornal; não conhece o NR-1.
        const topbar = read('resources/js/Components/AppTopBar.vue');
        assert.match(topbar, /<div id="app-header-actions"[^>]*\/>\s*<NewsFeedDrawer \/>/);
        assert.match(read('resources/js/Components/SidebarLayout.vue'), /<div id="app-header-actions-mobile"[^>]*\/>\s*<NewsFeedDrawer \/>/);
        assert.doesNotMatch(topbar, /nr1|Nr1|preview/i);
        // Cor da marca (token do inquilino, tokens.css) com texto branco, ícone de 20px.
        const css = read('resources/css/nr1-shell-preview.css');
        assert.match(css, /\.nr1-preview-trigger \{[^}]*background: rgb\(var\(--brand-5a2d75\)\);[^}]*color: #fff;/);
        assert.match(css, /\.nr1-preview-trigger-icon \{ width: 20px; height: 20px;/);
    });

    it('is an accessible modal: native showModal (focus trapped, Esc closes), aria-modal and a labelled title', () => {
        assert.match(dialog, /showModal\(\)/);
        assert.match(dialog, /aria-modal="true" aria-labelledby="n1-preview-title"/);
        assert.match(dialog, /Pré-visualização — visão do cliente/);
        assert.match(dialog, /role="tablist"/);
        assert.match(dialog, />Fechar</);
        assert.match(dialog, /Desktop/);
        assert.match(dialog, /Celular/);
        assert.match(dialog, /PREVIEW_UNPUBLISHED_MESSAGE/);
    });

    it('reuses the client screens (one section body for the page and the preview)', () => {
        assert.match(page, /<Nr1SectionBody /);
        assert.doesNotMatch(page, /<PlanView|<ParecerView|<OverviewView|<ResultsView/);
        assert.match(dialog, /<Nr1SectionBody :key="active" preview /);
        assert.match(body, /useNr1PreviewGuard\(root, \(\) => props\.preview\)/);
    });

    it('cancels every Inertia visit and blocks clicks and submits while previewing', () => {
        assert.match(guard, /router\.on\('before'/);
        assert.match(guard, /event\.preventDefault\(\)/);
        assert.match(guard, /addEventListener\('click', onClick, true\)/);
        assert.match(guard, /addEventListener\('submit', onSubmit, true\)/);
    });

    it('does not leave the quote button loading when the preview cancels the request', () => {
        const plan = read('resources/js/Components/Nr1Shell/PlanView.vue');
        assert.match(plan, /onStart: \(\) => \{\s*requesting\.value = true;/);
    });
});

describe('reforma visual do NR-1: tokens e título de seção', () => {
    const css = read('resources/css/nr1-shell.css');

    it('defines the token scales on .nr1-shell', () => {
        for (const token of [
            '--n1-text-page', '--n1-text-section', '--n1-text-subtitle', '--n1-text-body', '--n1-text-caption',
            '--n1-space-1', '--n1-space-2', '--n1-space-4', '--n1-space-6', '--n1-space-8',
            '--n1-radius-sm', '--n1-radius-md', '--n1-radius-lg', '--n1-radius-full', '--n1-border',
            '--n1-surface', '--n1-surface-container', '--n1-elevation-1', '--n1-elevation-4',
            '--n1-state-hover', '--n1-state-pressed', '--n1-focus-ring', '--n1-disabled-opacity', '--n1-duration',
        ]) {
            assert.match(css, new RegExp(`${token}:`), token);
        }
    });

    it('keeps the spacing on the 4/8 px grid', () => {
        const spaces = [...css.matchAll(/--n1-space-\d+: (\d+)px/g)].map((match) => Number(match[1]));
        assert.ok(spaces.length >= 6);
        for (const value of spaces) assert.equal(value % 4, 0, `${value}px`);
    });

    it('uses one section header in every NR-1 section screen', () => {
        for (const file of ['PlanView', 'SolutionsBlock', 'ServicesBlock', 'TechnicalOpinionCard', 'ParecerView', 'OverviewView', 'ResultsView', 'SectorsPanel', 'QuestionsExplorer', 'LegacyOverviewView', 'LegacyPlanView', 'LegacyCampaignView', 'CampaignView', 'CampaignStatus', 'MiaCard', 'OpportunitiesView']) {
            const source = read(`resources/js/Components/Nr1Shell/${file}.vue`);
            assert.match(source, /<Nr1SectionHeader /, file);
            assert.doesNotMatch(source, /<div class="n1-sectiontop">\s*<h2/, file);
        }
        const component = read('resources/js/Components/Nr1Shell/Nr1SectionHeader.vue');
        for (const part of ['title:', 'subtitle:', 'icon:', 'name="actions"']) assert.ok(component.includes(part), part);
    });

    it('explains disabled buttons and respects reduced motion in the new styles', () => {
        assert.match(read('resources/js/Components/Nr1Shell/Nr1Button.vue'), /disabledReason/);
        assert.match(read('resources/css/nr1-shell-preview.css'), /prefers-reduced-motion: reduce/);
        assert.match(read('resources/css/nr1-shell-results.css'), /\.n1-acc-head:hover \{ background: var\(--n1-state-hover\); \}/);
    });
});

describe('Soluções Talents na Visão geral e serviços contratáveis no Plano de ação', () => {
    const tail = (source) => source.slice(source.lastIndexOf('</template>') - 400);
    const nr1 = (file) => read(`resources/js/Components/Nr1Shell/${file}.vue`);

    it('ends the overview with only the title and the three numbered services (V11 and previous model)', () => {
        for (const file of ['OverviewView', 'LegacyOverviewView']) {
            assert.match(tail(nr1(file)), /<SolutionsBlock :solutions="solutions" \/>\s*<\/div>\s*<\/div>\s*<\/template>/, file);
        }
        const block = nr1('SolutionsBlock');
        assert.match(block, /:title="`Soluções \$\{\$org\}`" :icon="SparklesIcon"/);
        assert.match(block, /n1-servicecard/);
        assert.doesNotMatch(block, /ServiceSuggestionList|recommendations|rulesUrl|requests/);
    });

    it('brings the rest back to the action plan, right after the measures, under its own section title', () => {
        for (const file of ['PlanView', 'LegacyPlanView']) {
            assert.match(nr1(file), /<ServicesBlock [^>]*:solutions="solutions" :opportunities-url="opportunitiesUrl" \/>/, file);
        }
        const plan = nr1('PlanView');
        assert.ok(plan.indexOf('title="Medidas preventivas e acompanhamento"') < plan.indexOf('<ServicesBlock'));
        const services = nr1('ServicesBlock');
        assert.match(services, /<Nr1SectionHeader id="services-title" :title="canModerate \? 'Serviços que a empresa pode contratar'/);
        assert.match(services, /:icon="BriefcaseIcon"/);
        assert.match(services, /Serviços liberados pela ' \+ \$org \+ ' para apoiar o plano de ação/);
        assert.match(services, /class="n1-section-note">Gerado em/);
        for (const part of ['<ServiceSuggestionList', 'Recomendações relacionadas aos resultados', 'Seus pedidos à {{ $org }}', 'abrir as regras das Soluções']) {
            assert.ok(services.includes(part), part);
        }
        assert.doesNotMatch(services, /Serviços Talents/);
        // Sem título repetido: dentro do bloco, a lista não traz o próprio título nem «Gerado em».
        assert.match(nr1('ServiceSuggestionList'), /<div v-if="!embedded" class="n1-sectiontop">/);
    });

    it('wires both blocks in the shared body (page and client preview)', () => {
        const body = nr1('Nr1SectionBody');
        assert.match(body, /<OverviewView [^>]*:solutions="section\.solutions" \/>/);
        assert.match(body, /<LegacyOverviewView [^>]*:solutions="section\.solutions" \/>/);
        assert.match(body, /<PlanView v-else-if="view === 'plan'" [^>]*:solutions="section\.solutions"/);
    });

    it('centres icon, title and help icon in the shared section header', () => {
        const css = read('resources/css/nr1-shell.css');
        assert.match(css, /\.nr1-shell \.n1-section-head-main \{\s*display: flex;\s*align-items: center;/);
    });
});
