import assert from 'node:assert/strict';
import { readFileSync, readdirSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { describe, it } from 'node:test';
import { fileURLToPath } from 'node:url';
import { helpTipId } from '../../resources/js/Components/Nr1Shell/nr1HelpTip.js';

const root = join(dirname(fileURLToPath(import.meta.url)), '../..');
const read = (path) => readFileSync(join(root, path), 'utf8');
const shellDir = 'resources/js/Components/Nr1Shell';
const shellFiles = readdirSync(join(root, shellDir)).filter((f) => f.endsWith('.vue')).map((f) => `${shellDir}/${f}`);
const panelFiles = [
    ...shellFiles,
    'resources/js/Components/Nr1Legacy/LaudoBody.vue',
    'resources/js/Components/Nr1SurveyResultsPanel.vue',
    'resources/js/Pages/Nr1/Companies.vue',
];

describe('ícone de ajuda do painel NR-1 (tooltip)', () => {
    const tip = read(`${shellDir}/Nr1HelpTip.vue`);

    it('ids únicos para ligar botão e balão', () => {
        const a = helpTipId();
        const b = helpTipId();
        assert.notEqual(a, b);
        assert.match(a, /^n1-ajuda-\d+$/);
    });

    it('acessível: role="tooltip", aria-describedby, hover, foco, toque e Esc; botão pelo Nr1Button', () => {
        assert.match(tip, /role="tooltip"/);
        assert.match(tip, /:aria-describedby="id"/);
        assert.match(tip, /:aria-label="ariaLabel"/);
        for (const handler of ['@mouseenter="show"', '@mouseleave="hide"', '@focus="show"', '@blur="hide"', '@click.stop.prevent="toggle"']) {
            assert.ok(tip.includes(handler), handler);
        }
        assert.match(tip, /event\.key === 'Escape'/);
        assert.match(tip, /<Nr1Button[\s\S]*?variant="icon"/);
        assert.doesNotMatch(tip, /<button/);
    });

    it('textos convertidos: o parágrafo solto sob o título virou tooltip', () => {
        const converted = {
            'LegacyOverviewView.vue': 'Panorama da campanha com os resultados já calculados no modelo anterior.',
            'ParecerView.vue': 'revisão e publicação dos documentos e, por último, o Inventário de Riscos Psicossocial.',
            'LegacyDocumentsView.vue': 'A publicação do parecer exige o inventário psicossocial no painel da empresa.',
            'PlanView.vue': 'Para executá-las com o apoio da ${$org}, solicite um orçamento.',
            'LegacyPlanView.vue': 'Medidas do plano registrado no parecer técnico desta campanha, com responsáveis e prazos.',
            'SolutionsBlock.vue': 'Serviços que podem apoiar o plano de ação, a partir dos fatores sinalizados na pesquisa.',
            'ServiceSuggestionList.vue': "' + $org + ' revisa o texto e só então a empresa vê a sugestão.",
        };
        for (const [file, text] of Object.entries(converted)) {
            const src = read(`${shellDir}/${file}`);
            assert.ok(src.includes('<Nr1HelpTip'), file);
            assert.match(src, new RegExp(`text=["'\`][^]*?${text.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}`), file);
            assert.doesNotMatch(src, new RegExp(`<p[^>]*>\\s*${text.slice(0, 30).replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}`), `${file}: texto ainda solto`);
        }
    });

    it('cenário geral: tooltip sem a palavra «executivo»', () => {
        const laudo = read('resources/js/Components/Nr1Legacy/LaudoBody.vue');
        const block = laudo.match(/label="o cenário geral"[\s\S]*?\/>/)?.[0] ?? '';
        assert.ok(block.includes('Inventário de Riscos Psicossocial'));
        assert.doesNotMatch(block, /executiv/i);
    });
});

describe('itens removidos do painel NR-1', () => {
    const sources = panelFiles.map((file) => [file, read(file)]);
    const offenders = (pattern) => sources.filter(([, src]) => pattern.test(src)).map(([file]) => file);

    it('sem os títulos «Laudo NR-1» e «Cabeçalho do laudo»', () => {
        assert.deepEqual(offenders(/>\s*Laudo NR-1\s*</), []);
        assert.deepEqual(offenders(/Cabeçalho do laudo/), []);
    });

    it('Parecer (modelo anterior): um só título «Parecer técnico» acima do cenário geral, e a dica das seções no h1', () => {
        const laudo = read('resources/js/Components/Nr1Legacy/LaudoBody.vue');
        assert.doesNotMatch(laudo, /label="o parecer técnico"/);
        assert.doesNotMatch(laudo, /<h3[^>]*>\s*Parecer técnico/);
        assert.match(laudo, /<div v-show="activeStep === 'opinion'" class="space-y-8 pb-8">\s*<!--[^]*?-->\s*<div\s+v-if="overall && riskScenarioLabel"/);
        const legacyDocs = read(`${shellDir}/LegacyDocumentsView.vue`);
        assert.equal((legacyDocs.match(/<h1>/g) ?? []).length, 2); // Talents ou empresa, nunca os dois (v-if/v-else)
        assert.match(legacyDocs, /<h1>Parecer técnico\.<Nr1HelpTip [^>]*O parecer abre expandido e o plano de ação, recolhido; o inventário e a publicação ficam no fim da página\./);
    });

    it('sem «Relatório executivo» e sem o nome antigo do inventário', () => {
        assert.deepEqual(offenders(/Relatório executivo|Resumo executivo|title: 'Relatório executivo'/), []);
        assert.deepEqual(offenders(/[Rr]elatório técnico \+ plano|[Rr]elatório técnico e plano/), []);
    });

    it('sem os botões «Cadastro técnico» e «Inventário de Riscos Psicossocial» no parecer', () => {
        const legacyDocs = read(`${shellDir}/LegacyDocumentsView.vue`);
        assert.doesNotMatch(legacyDocs, /registration\.edit|>\s*Cadastro técnico\s*</);
        const laudo = read('resources/js/Components/Nr1Legacy/LaudoBody.vue');
        assert.doesNotMatch(laudo, /<SecondaryButton type="button" @click="openTechnicalReportModal">/);
        // O inventário abre pelo link «Abrir inventário» do card unificado (inventário + publicação); o cadastro
        // técnico saiu do fluxo (sem botão nem link, também na prévia do documento).
        assert.match(laudo, /@click="openTechnicalReportModal"[\s\S]*?Abrir inventário/);
        assert.doesNotMatch(laudo, /registration-url|registrationUrl|registration\.edit/);
        const modal = read('resources/js/Components/Nr1Legacy/Nr1DocumentPreviewModal.vue');
        assert.doesNotMatch(modal, /registrationUrl|Cadastro técnico/);
    });

    it('Parecer (modelo anterior, Talents): inventário e publicação num card só, botão largo abaixo e Zona de perigo depois', () => {
        const laudo = read('resources/js/Components/Nr1Legacy/LaudoBody.vue');
        // Um só card com cabeçalho («Imprimir»), linha de status, aviso e histórico; sem o card «Publicação» nem «Anexos».
        assert.equal((laudo.match(/data-inventory-block/g) ?? []).length, 1);
        assert.doesNotMatch(laudo, />\s*Publicação\s*</);
        assert.doesNotMatch(laudo, /title="Anexos"/);
        assert.match(laudo, /class="n1-card n1-inv"[\s\S]*?Imprimir ↓[\s\S]*?publicationStatusParts[\s\S]*?Abrir inventário[\s\S]*?Histórico/);
        // Status: a data já vem formatada do servidor; nada de formatDateTime sobre ela («última em —»).
        assert.doesNotMatch(laudo, /formatDateTime\(plan\.admin_published_at\)/);
        assert.match(laudo, /`última em \$\{props\.plan\.admin_published_at\}`/);
        // Ordem: card → «Salvar e publicar para a empresa» (largo, primary) → Zona de perigo.
        assert.match(laudo, /data-inventory-block[\s\S]*?variant="primary"\s+size="lg"\s+block[\s\S]*?Salvar e publicar para a empresa[\s\S]*?Zona de perigo/);
        // Na Talents o bloco do inventário não se repete abaixo; a empresa continua com o dela (sem publicar nem histórico).
        const legacyDocs = read(`${shellDir}/LegacyDocumentsView.vue`);
        assert.match(legacyDocs, /<LaudoBody v-bind="laudo" :inventory="inventory" shell-mode \/>/);
        assert.match(legacyDocs, /<div v-if="inventory && !laudo"[^>]*>\s*<InventoryBlock /);
    });

    it('«Ir para» em uma linha com rolagem no celular (barra estática: ver nr1JumpNav.test.mjs)', () => {
        const panel = read('resources/js/Components/Nr1SurveyResultsPanel.vue');
        assert.match(panel, /class="nr1-jump-nav [^"]*flex-nowrap[^"]*overflow-x-auto[^"]*sm:flex-wrap/);
        assert.doesNotMatch(panel, /scroll-mt-24/);
    });
});
