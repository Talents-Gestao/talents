<?php

declare(strict_types=1);

namespace App\Enums;

enum AdminPermissionModule: string
{
    case Dashboard = 'dashboard';
    case LandingInterest = 'landing_interest';

    /** Clientes (CRUD empresas e rotas do detalhe). */
    case Companies = 'companies';
    case CompaniesDiagnostico = 'companies_diagnostico';
    case CompaniesContratosFechados = 'companies_contratos_fechados';

    case Rhid = 'rhid';
    case Plans = 'plans';
    case SurveyTemplates = 'survey_templates';
    case Methodology = 'methodology';
    case StrategicCalendar = 'strategic_calendar';
    case Tarefas = 'tarefas';

    /** Legado: a tela Resumo foi unificada na Gestão de propostas. Grants antigos continuam válidos. */
    case ComercialResumo = 'comercial_resumo';
    case ComercialPropostas = 'comercial_propostas';
    case ComercialProcessos = 'comercial_processos';
    case ComercialValoresContratos = 'comercial_valores_contratos';

    case FinanceiroResumo = 'financeiro_resumo';
    case FinanceiroVendas = 'financeiro_vendas';
    case FinanceiroComissoes = 'financeiro_comissoes';

    /**
     * Pagar comissão antes do recebimento (até o saldo, acima do liberável) e assumir devolução como perda.
     * Ação usada: «Criar». Não vem do grant legado «financeiro»: só o Admin Talents (Owner) ou quem receber na Equipe.
     */
    case FinanceiroComissoesAdiantamento = 'financeiro_comissoes_adiantamento';
    case FinanceiroContasBancarias = 'financeiro_contas_bancarias';
    case FinanceiroContasAPagar = 'financeiro_contas_a_pagar';
    case FinanceiroContasAReceber = 'financeiro_contas_a_receber';
    case FinanceiroFormasPagamento = 'financeiro_formas_pagamento';

    case EmpresaTalents = 'empresa_talents';

    case SolidesBancoTalentos = 'solides_banco_talentos';
    case SolidesAcompanhamento = 'solides_acompanhamento';
    case SolidesProfiler = 'solides_profiler';

    /** Vagas dentro do processo de acompanhamento: etapas próprias e candidatos. */
    case ContratacaoVagas = 'contratacao_vagas';

    /** Cadastro de candidatos usado pelas vagas. */
    case ContratacaoCandidatos = 'contratacao_candidatos';

    /**
     * Anexos internos do candidato (restrito). Sem backfill e fora do legacyExpansionMap:
     * só o Admin Talents (Owner) até ser concedido na Equipe.
     */
    case ContratacaoAnexos = 'contratacao_anexos';

    /** Pós-contratação: admissão, ciclos de vínculo, marcos D15/D30/D60/D90 e convites. */
    case ContratacaoPos = 'contratacao_pos';

    /** Dado bruto das pesquisas NR-1 (exportação linha a linha, uso interno, sempre auditada). */
    case Nr1DadosBrutos = 'nr1_dados_brutos';

    /** Comercial limitado: só metadados e resultados agregados de campanhas liberadas. Nunca resposta bruta. */
    case Nr1Oportunidades = 'nr1_oportunidades';

    case Settings = 'settings';
    case Training = 'training';
    case Equipe = 'equipe';

    case EntrevistasIa = 'entrevistas_ia';
    case EntrevistasRoteiros = 'entrevistas_roteiros';
    case EntrevistasReunioes = 'entrevistas_reunioes';

    case Feedbacks = 'feedbacks';
    case Ferias = 'ferias';
    case Desligamento = 'desligamento';
    case Denuncias = 'denuncias';
    case Sugestoes = 'sugestoes';

    /**
     * Módulos legados (pré-granularidade). Mantidos para TryFrom / backfill;
     * não entram na matriz da UI.
     */
    case Financeiro = 'financeiro';
    case Comercial = 'comercial';
    case Solides = 'solides';
    case Entrevistas = 'entrevistas';

    public function label(): string
    {
        return match ($this) {
            self::Dashboard => 'Painel',
            self::LandingInterest => 'Clientes · Leads',
            self::Companies => 'Clientes · Empresas',
            self::CompaniesDiagnostico => 'Clientes · Diagnóstico empresarial',
            self::CompaniesContratosFechados => 'Clientes · Contratos fechados',
            self::Rhid => 'RHID - Empresas',
            self::Plans => 'Comercial · Assinaturas',
            self::SurveyTemplates => 'Voz do Time · Pesquisas / Mapeamentos',
            self::Methodology => 'Direcionamento Estratégico',
            self::StrategicCalendar => 'Calendário estratégico',
            self::Tarefas => 'Tarefas',
            self::ComercialResumo => 'Comercial · Resumo (legado)',
            self::ComercialPropostas => 'Comercial · Gestão',
            self::ComercialProcessos => 'Comercial · Processos',
            self::ComercialValoresContratos => 'Comercial · Valores e contratos',
            self::FinanceiroResumo => 'Financeiro · Resumo',
            self::FinanceiroVendas => 'Financeiro · Vendas',
            self::FinanceiroComissoes => 'Financeiro · Comissões',
            self::FinanceiroComissoesAdiantamento => 'Financeiro · Comissões · Pagar antes do recebimento',
            self::FinanceiroContasBancarias => 'Financeiro · Contas bancárias',
            self::FinanceiroContasAPagar => 'Financeiro · Contas a pagar',
            self::FinanceiroContasAReceber => 'Financeiro · Contas a receber',
            self::FinanceiroFormasPagamento => 'Financeiro · Formas de pagamento',
            self::EmpresaTalents => 'Configuração · Empresa Talents',
            self::SolidesBancoTalentos => 'Contratação · Banco de talentos',
            self::SolidesAcompanhamento => 'Contratação · Acompanhamento',
            self::SolidesProfiler => 'Contratação · Profiler',
            self::ContratacaoVagas => 'Contratação · Vagas',
            self::ContratacaoCandidatos => 'Contratação · Candidatos',
            self::ContratacaoAnexos => 'Contratação · Anexos internos (restrito)',
            self::ContratacaoPos => 'Contratação · Pós-contratação',
            self::Nr1DadosBrutos => 'Pesquisas NR-1 · Dados brutos (interno)',
            self::Nr1Oportunidades => 'Comercial · Oportunidades NR-1 (agregado)',
            self::Settings => 'Configuração · Geral',
            self::Training => 'Capacitação',
            self::Equipe => 'Configuração · Equipe',
            self::EntrevistasIa => 'Contratação · Entrevistas IA',
            self::EntrevistasRoteiros => 'Contratação · Roteiros',
            self::EntrevistasReunioes => 'Reuniões',
            self::Feedbacks => 'Feedbacks internos',
            self::Ferias => 'Férias',
            self::Desligamento => 'Voz do Time · Desligamento',
            self::Denuncias => 'Voz do Time · Canal de denúncias',
            self::Sugestoes => 'Voz do Time · Canal de sugestões e dúvidas',
            self::Financeiro => 'Financeiro (legado)',
            self::Comercial => 'Comercial (legado)',
            self::Solides => 'Sólides (legado)',
            self::Entrevistas => 'Entrevistas (legado)',
        };
    }

    /**
     * Módulos só do Admin Talents (Owner): a Equipe, onde se concedem e revogam as permissões, e Configuração · Geral
     * (chaves de IA e do Whisper, SMTP, Sólides, aprovação e limites de IA de Feedbacks). Não entram na matriz nem valem
     * por grant gravado.
     */
    public function isOwnerOnly(): bool
    {
        return $this === self::Equipe || $this === self::Settings;
    }

    /**
     * Módulos que a Equipe concede ao Usuário (Talents): todos, menos os só do Owner.
     *
     * @return list<self>
     */
    public static function grantable(): array
    {
        return array_values(array_filter(self::all(), static fn (self $m) => ! $m->isOwnerOnly()));
    }

    /**
     * Módulos do /admin (a matriz da Equipe mostra grantable(), sem os só do Owner).
     * Capacitação fica de fora enquanto a tela estiver oculta.
     * Comercial · Resumo saiu da matriz após unificação na Gestão.
     *
     * @return list<self>
     */
    public static function all(): array
    {
        return [
            self::Dashboard,
            self::LandingInterest,
            self::Companies,
            self::CompaniesDiagnostico,
            self::CompaniesContratosFechados,
            self::Rhid,
            self::ComercialPropostas,
            self::ComercialProcessos,
            self::ComercialValoresContratos,
            self::Plans,
            self::SolidesBancoTalentos,
            self::SolidesAcompanhamento,
            self::SolidesProfiler,
            self::ContratacaoVagas,
            self::ContratacaoCandidatos,
            self::ContratacaoAnexos,
            self::ContratacaoPos,
            self::EntrevistasIa,
            self::EntrevistasRoteiros,
            self::EntrevistasReunioes,
            self::Feedbacks,
            self::SurveyTemplates,
            self::Desligamento,
            self::Denuncias,
            self::Sugestoes,
            self::StrategicCalendar,
            self::Tarefas,
            self::Methodology,
            self::FinanceiroResumo,
            self::FinanceiroVendas,
            self::FinanceiroComissoes,
            self::FinanceiroComissoesAdiantamento,
            self::FinanceiroContasBancarias,
            self::FinanceiroContasAPagar,
            self::FinanceiroContasAReceber,
            self::FinanceiroFormasPagamento,
            self::Nr1DadosBrutos,
            self::Nr1Oportunidades,
            self::Settings,
            self::Equipe,
            self::EmpresaTalents,
            self::Ferias,
        ];
    }

    /**
     * Ações da matriz do admin: o CRUD em todos os módulos e «Validar» só onde há o que validar
     * (Contratação · Vagas: aprovar o dossiê da candidatura).
     *
     * @return list<PermissionAction>
     */
    public static function matrixActions(): array
    {
        return [...PermissionAction::all(), PermissionAction::Validate];
    }

    /**
     * @return list<self>|null nulo quando a ação vale para qualquer módulo
     */
    public static function modulesForAction(PermissionAction $action): ?array
    {
        return match ($action) {
            PermissionAction::Validate => [self::ContratacaoVagas],
            default => null,
        };
    }

    public function allowsAction(PermissionAction $action): bool
    {
        $modules = self::modulesForAction($action);

        return $modules === null || in_array($this, $modules, true);
    }

    /**
     * Pais legados → filhos atuais (backfill e compatibilidade de grants antigos: canAccessAdmin e a matriz do front
     * expandem o grant do pai para os filhos).
     *
     * @return array<string, list<self>>
     */
    public static function legacyExpansionMap(): array
    {
        return [
            self::Financeiro->value => [
                self::FinanceiroResumo,
                self::FinanceiroVendas,
                self::FinanceiroComissoes,
                self::FinanceiroContasBancarias,
                self::FinanceiroContasAPagar,
                self::FinanceiroContasAReceber,
                self::FinanceiroFormasPagamento,
            ],
            self::Comercial->value => [
                self::ComercialResumo,
                self::ComercialPropostas,
                self::ComercialProcessos,
                self::ComercialValoresContratos,
            ],
            self::Solides->value => [
                self::SolidesBancoTalentos,
                self::SolidesAcompanhamento,
                self::SolidesProfiler,
                self::ContratacaoVagas,
                self::ContratacaoCandidatos,
                self::ContratacaoPos,
            ],
            self::Entrevistas->value => [
                self::EntrevistasIa,
                self::EntrevistasRoteiros,
                self::EntrevistasReunioes,
            ],
            self::Companies->value => [
                self::CompaniesDiagnostico,
                self::CompaniesContratosFechados,
            ],
        ];
    }

    /**
     * Módulos legados que ainda cobrem este submódulo (grant antigo, ex.: «financeiro» → «financeiro_vendas»).
     *
     * @return list<self>
     */
    public function legacyParents(): array
    {
        $parents = [];
        foreach (self::legacyExpansionMap() as $parentValue => $children) {
            foreach ($children as $child) {
                if ($child === $this) {
                    $parents[] = self::from($parentValue);
                    break;
                }
            }
        }

        return $parents;
    }
}
