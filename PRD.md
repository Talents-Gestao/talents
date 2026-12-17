# PRD — Talents Gestão de Pessoas (plataforma SaaS)

> Documento de requisitos de produto **vivo**, escrito a partir do código do repositório `Talents-Gestao/talents`.
> Ele descreve o produto como está implementado, como as telas se ligam, quais regras valem em cada fluxo e o que ainda está pendente.
> É a fonte de contexto para quem desenvolve (pessoas e agentes como o Claude Code) e para quem decide produto.

---

## 0. Controle do documento

### 0.1 Identificação

| Campo | Valor |
|-------|-------|
| Produto | Talents — plataforma SaaS multi-tenant de gestão de pessoas |
| Empresa | Talents Gestão de Pessoas (consultoria), Várzea Paulista/SP |
| Repositório | `Talents-Gestao/talents` |
| Base desta revisão | branch `feature/nr1-v11` após o PR #163 (merge `d19f1c0`), com sidebar, voltar etapas e detalhe do feedback |
| Data da revisão | 24/11/2026 |
| Substitui | PRD de 22/10/2026 (base `new-features`), que ainda descrevia telas NR-1 hoje removidas |
| Documento irmão | `CLAUDE.md` (regras operacionais para o agente, derivado deste PRD) |
| Referências NR-1 | `docs/nr1-v11/CADERNO_NR1_V11.md` (requisitos da V11) e `docs/nr1-v11/Talents_NR1_V11_Aprovacao_Final.html` (protótipo aprovado) |

### 0.2 Como ler

- **Capítulos 1 a 5** dão o contexto: o que é o produto, quem usa, como o acesso é decidido e como se navega.
- **Capítulos 6 a 11** descrevem cada superfície e cada módulo, sempre na mesma ordem: objetivo, acesso, telas e navegação, fluxos, regras, dados e eventos.
- **Capítulo 8 (NR-1)** é o mais extenso porque concentra regras legais, metodológicas e de privacidade.
- **Capítulos 12 a 20** tratam de temas transversais: avisos, integrações, segurança, arquitetura, operação, qualidade, legado, pendências e divergências.
- **Apêndices** trazem catálogos gerados a partir do código: rotas, tabelas, enums e campos de formulário.

### 0.3 Legenda de estado

| Estado | Significado |
|--------|-------------|
| **Implementado** | Há rota, tela e regra no código, na `main` |
| **Parcial** | Existe, com limitação anotada no próprio item |
| **Oculto** | Existe no código, mas não aparece na navegação (acesso só por URL ou desligado por condição fixa) |
| **Desligado** | Existe e depende de interruptor de configuração que hoje está desligado por padrão |
| **Planejado** | Ainda não entregue; não deve ser tratado como disponível |

### 0.4 Princípios de escrita deste PRD

1. O código é a fonte de verdade. Quando um documento antigo diverge do código, este PRD segue o código e registra a divergência no capítulo 20.
2. Nada é descrito como disponível ao cliente se depende de interruptor desligado, migration não aplicada ou decisão pendente.
3. Termos visíveis ao usuário aparecem como estão na interface, em português (ex.: «Abrir painel NR-1»). Identificadores técnicos aparecem em `código`.
4. Números de configuração (limites, prazos, tamanhos) são os do código no momento da revisão; mudanças neles exigem atualizar este documento.

### 0.5 Sumário

- [0. Controle do documento](#0-controle-do-documento)
- [1. Visão do produto](#1-visão-do-produto)
- [2. Perfis, papéis e contextos de acesso](#2-perfis-papéis-e-contextos-de-acesso)
- [3. Autenticação, sessão e conta](#3-autenticação-sessão-e-conta)
- [4. Mapa de navegação](#4-mapa-de-navegação)
- [5. Glossário de domínio](#5-glossário-de-domínio)
- [6. Superfície pública: landing e páginas institucionais](#6-superfície-pública-landing-e-páginas-institucionais)
- [7. Admin Talents (`/admin`)](#7-admin-talents-admin)
- [8. NR-1 — Gestão de riscos psicossociais](#8-nr-1--gestão-de-riscos-psicossociais)
- [9. Portal da empresa (`/client`)](#9-portal-da-empresa-client)
- [10. Superfícies públicas por token](#10-superfícies-públicas-por-token)
- [11. Revisão externa (removida em 04/12/2026)](#11-revisão-externa-removida-em-04122026)
- [12. Avisos, e-mails, notificações e tarefas em segundo plano](#12-avisos-e-mails-notificações-e-tarefas-em-segundo-plano)
- [13. Integrações externas](#13-integrações-externas)
- [14. Regras transversais de negócio, segurança e privacidade](#14-regras-transversais-de-negócio-segurança-e-privacidade)
- [15. Arquitetura técnica](#15-arquitetura-técnica)
- [16. Operação](#16-operação)
- [17. Qualidade e testes](#17-qualidade-e-testes)
- [18. Depreciado e removido da interface](#18-depreciado-e-removido-da-interface)
- [19. Planejado, pendências e decisões em aberto](#19-planejado-pendências-e-decisões-em-aberto)
- [20. Divergências conhecidas entre documentos e código](#20-divergências-conhecidas-entre-documentos-e-código)
- [Apêndice A — Catálogo de rotas](#apêndice-a--catálogo-de-rotas)
- [Apêndice B — Dicionário de dados (tabelas e colunas)](#apêndice-b--dicionário-de-dados-tabelas-e-colunas)
- [Apêndice C — Enums de domínio](#apêndice-c--enums-de-domínio)
- [Apêndice D — Campos de formulário validados no servidor](#apêndice-d--campos-de-formulário-validados-no-servidor)
- [Apêndice E — Mapa de arquivos de referência](#apêndice-e--mapa-de-arquivos-de-referência)

---

## 1. Visão do produto

### 1.1 O negócio

A **Talents Gestão de Pessoas** é uma consultoria estratégica em gestão de pessoas (comportamento, liderança, cultura e conformidade com riscos psicossociais), com sede em Várzea Paulista/SP. A plataforma tem dois papéis ao mesmo tempo:

1. **Sistema operacional da consultoria**: comercial (propostas, contratos, vendas), financeiro (contas a pagar e a receber, comissões), carteira de clientes, contratação de talentos, tarefas, calendário e configuração.
2. **Produto SaaS entregue às empresas clientes**: cada empresa recebe um portal com os módulos contratados (NR-1, Voz do Time, feedbacks, férias, ponto, tarefas, calendário etc.), com marca própria opcional.

### 1.2 Pilares de metodologia (comunicados na landing)

| Pilar | Página pública | Relação com o sistema |
|-------|----------------|-----------------------|
| Metamorfose Comportamental / Diagnóstico Comportamental | `/diagnostico-comportamental` | Diagnóstico empresarial, feedbacks, Profiler (planejado) |
| Contratação de Talentos | `/contratacao-de-talentos` | Banco de talentos (Sólides), Acompanhamento, Entrevistas IA |
| Direcionamento Estratégico | `/direcionamento-estrategico` | Templates de satisfação (admin); portal do cliente oculto |
| Gestão de Riscos Psicossociais (NR-1) | `/nr-1` | Campanhas NR-1, painel NR-1, documentos, plano de ação |

### 1.3 Proposta de valor por público

| Público | O que ganha |
|---------|-------------|
| Equipe Talents (consultoras, comercial, financeiro, gestão) | Um único lugar para vender, contratar, entregar e cobrar; indicadores do dia na Home |
| RH / administrador da empresa cliente | Portal com campanhas NR-1, canais de escuta (denúncias, sugestões, desligamento), feedbacks, férias, ponto e tarefas compartilhadas com a consultoria |
| Líderes e usuários da empresa | Acesso granular aos módulos que o RH liberar (ex.: líder só com Feedbacks) |
| Colaborador da empresa (sem login) | Responde pesquisas e canais por link, com anonimato e sem ver resultados |
| Organização aprovadora (PASSEG) | Revisava os documentos NR-1 da V11 até 04/12/2026; o fluxo foi removido do sistema (capítulo 11) |

### 1.4 Superfícies do sistema

| Superfície | Prefixo | Quem usa | Layout |
|------------|---------|----------|--------|
| Landing e páginas institucionais | `/`, `/para-empresas` … | Público | `Landing/LandingLayout` |
| Autenticação e conta | `/login`, `/entrar/{slug}`, `/profile` | Todos os perfis com login | `GuestLayout` / `AuthenticatedLayout` |
| Admin Talents | `/admin/*` | `super_admin` | `AdminLayout` |
| Portal da empresa | `/client/*` | `company_admin`, `company_user` | `ClientLayout` (com marca da empresa) |
| Painel NR-1 | `/nr1/*` | Talents, Empresa, Comercial, colaborador (jornada) | dentro do layout padrão: `AdminLayout` (Talents, Comercial) ou `ClientLayout` (Empresa), com a moldura `Nr1Frame`; a jornada do colaborador usa só a moldura mínima, sem login |
| Superfícies públicas por token | `/pesquisa`, `/denuncia`, `/sugestoes`, `/desligamento`, `/mapa-proposito`, `/avaliacao`, `/feedback/assinar`, `/satisfacao` | Colaboradores e clientes sem login | páginas públicas próprias |

### 1.5 Números do produto (na base desta revisão)

| Item | Quantidade |
|------|-----------|
| Rotas registradas | 846 em 04/12/2026 (529 em `/admin`, 224 em `/client`, 12 em `/nr1`, demais públicas e de autenticação); `/revisao` não existe mais |
| Páginas Inertia (`resources/js/Pages`) | 194 arquivos `.vue` |
| Migrations | 181 arquivos; 150 tabelas ativas |
| Enums de domínio (`app/Enums`) | 33 |
| Testes PHPUnit | 208 arquivos em `tests/Feature` e `tests/Unit` |
| Testes JavaScript | 20 arquivos em `tests/JavaScript` (runner `node --test`) |

### 1.6 Escopo deste PRD

Inclui todas as superfícies acima. Exclui: conteúdo editorial da landing (textos de marketing), detalhes visuais de componentes (cores, espaçamentos) e procedimentos internos da consultoria que não passam pelo sistema.

---

## 2. Perfis, papéis e contextos de acesso

### 2.1 Papéis de usuário (`UserRole`)

| Papel | Valor | Onde entra | Descrição |
|-------|-------|------------|-----------|
| Super administrador | `super_admin` | `/admin` | Equipe Talents. O acesso a cada módulo é decidido pela matriz de permissões (2.3), exceto para o Owner |
| Owner Talents | `super_admin` + `is_owner = true` | `/admin` | Acesso master; ignora a matriz; único que tem por padrão módulos novos sem backfill (ex.: `nr1_oportunidades`) |
| Administrador da empresa | `company_admin` | `/client` | Acesso a todos os módulos habilitados na empresa; gerencia usuários; exclusivo em Férias, Avaliações e Usuários |
| Usuário da empresa | `company_user` | `/client` | Acesso granular por módulo e ação, definido pelo administrador da empresa |
| Revisor externo (obsoleto) | `external_reviewer` | — | Fluxo removido em 04/12/2026. As contas antigas ficam no banco, sem acesso: o login é recusado com «Acesso não disponível» |
| Colaborador | (sem conta) | links públicos | Não é um usuário do sistema; acessa por token e permanece anônimo nas pesquisas |

Atributos complementares do usuário (`users`): `is_active` (inativo não entra), `is_commercial` (aparece como vendedor), `commission_percent` (percentual fixo de comissão), `password_set_at` (marca a definição de senha pelo convite), `company_id` (legado; o vínculo real é por workspace).

### 2.2 Workspaces

Um usuário pode pertencer a mais de um contexto. O contexto ativo da sessão é um **workspace** (`user_workspaces`, `WorkspaceType`):

| Tipo | Valor | Destino após login |
|------|-------|--------------------|
| Talents | `talents` | Home do admin (`admin.dashboard`), resolvida por `AdminHomeResolver` |
| Empresa | `company` | `client.dashboard` da empresa do workspace |
| Revisão externa (obsoleto) | `external_review` | — (desde 04/12/2026 o vínculo fica no banco e é ignorado em `activeWorkspacesFor`) |

Regras (`App\Support\WorkspaceManager`):

1. No login, se o usuário tem **um** workspace ativo, entra direto nele.
2. Com **mais de um**, vai para `GET /workspaces/selecionar` (página «Selecione o ambiente») e escolhe.
3. Sem workspace ativo, o login é recusado com mensagem de erro.
4. O workspace escolhido fica na sessão; `/dashboard` sempre redireciona para o destino do workspace ativo.
5. O login pelo portal da empresa (`/entrar/{slug}`) seleciona diretamente o workspace daquela empresa (2.5).

### 2.3 Matriz de permissões do Admin

O acesso a cada rota de `/admin` passa por `EnsureSuperAdmin` e por `EnsureAdminPermission` (`admin.can:{módulo}[,ação]`). Ações possíveis (`PermissionAction`): `view`, `create`, `edit`, `delete`, `validate`. Rotas com `|` aceitam qualquer um dos módulos (OR).

A matriz é editada em **Configuração → Equipe**, por usuário, com o componente `PermissionsMatrix`. O Owner não depende dela.

| Módulo (`AdminPermissionModule`) | Rótulo na matriz | O que libera |
|----------------------------------|------------------|--------------|
| `dashboard` | Painel | Home do admin e meta mensal. Sempre concedido a `super_admin` ativo |
| `landing_interest` | Clientes · Leads | `/admin/interessados-landing` |
| `companies` | Clientes · Empresas | CRUD de empresas, detalhe, usuários da empresa, colaboradores, regulamento, destaques do mês, avaliações, mapa de propósito, campanhas NR-1 e painel NR-1 (perfil Talents) |
| `companies_diagnostico` | Clientes · Diagnóstico empresarial | `/admin/diagnostico-empresarial` |
| `companies_contratos_fechados` | Clientes · Contratos fechados | `/admin/contratos-fechados` |
| `rhid` | RHID - Empresas | Gestão de ponto (`/admin/ponto`) e aba Gestão de ponto da empresa |
| `comercial_propostas` | Comercial · Gestão | Propostas, contratos, conversão em venda |
| `comercial_processos` | Comercial · Processos | Documentos de processo (no menu Configuração) |
| `comercial_valores_contratos` | Comercial · Valores e contratos | Tabela de valores, modelos de contrato (acessados por «Tabela de valores» → aba «Contratos»), vendedores, configurações do PDF e ZapSign |
| `plans` | Comercial · Assinaturas | CRUD de planos (menu oculto) |
| `solides_banco_talentos` | Contratação · Banco de talentos | Currículos Sólides |
| `solides_acompanhamento` | Contratação · Acompanhamento | Kanban de contratação |
| `solides_profiler` | Contratação · Profiler | Tela «em breve» |
| `contratacao_vagas` | Contratação · Vagas | Vagas dos processos de acompanhamento, com etapas próprias e candidatos (`/admin/contratacao/vagas`, 7.4.2); também mostra o bloco «Vagas deste processo» no Acompanhamento. Avaliação da candidatura: ver (Visualizar) e editar (Editar); aprovar o dossiê usa «Validar», única ação além do CRUD na matriz do admin. Backfill: quem tinha `solides_acompanhamento` ou o legado `solides` recebeu as mesmas ações |
| `contratacao_candidatos` | Contratação · Candidatos | Tela Candidatos (`/admin/contratacao/candidatos`, 7.4.6): lista, ficha, criar (Criar), editar (Editar), arquivar e restaurar (Excluir), «Cadastrar no Talents» no Banco de talentos (Criar); a ação Criar também libera o cadastro rápido dentro da vaga. Backfill: quem tinha `solides_banco_talentos` ou o legado `solides` recebeu as mesmas ações |
| `contratacao_pos` | Contratação · Pós-contratação | Fila e ciclos do pós-contratação (`/admin/contratacao/pos-contratacao`, 7.4.2): ver (Visualizar); registrar admissão, confirmar, pausar, retomar, anotar, pular marco e enviar convites (Editar); desligar e readmitir (Excluir). Backfill: quem tinha `contratacao_vagas` recebeu as mesmas ações (sem «Validar»); também coberto pelo legado `solides` |
| `contratacao_anexos` | Contratação · Anexos internos (restrito) | Anexos internos do candidato: listar e baixar (Visualizar), enviar (Criar), excluir (Excluir). Exige também `contratacao_candidatos:view`. **Sem backfill e fora do `legacyExpansionMap`:** só o Owner até ser concedido em Equipe |
| `entrevistas_ia` | Contratação · Entrevistas IA | Entrevistas com áudio e relatório |
| `entrevistas_roteiros` | Contratação · Roteiros | Roteiros de entrevista |
| `entrevistas_reunioes` | Reuniões | Reuniões com ata por IA (menu oculto) |
| `feedbacks` | Feedbacks internos | Feedbacks por empresa selecionada |
| `survey_templates` | Voz do Time · Pesquisas / Mapeamentos | Templates de pesquisa NR-1 |
| `desligamento` | Voz do Time · Desligamento | Pesquisa de desligamento por empresa selecionada |
| `denuncias` | Voz do Time · Canal de denúncias | Denúncias por empresa selecionada |
| `sugestoes` | Voz do Time · Canal de sugestões e dúvidas | Sugestões por empresa selecionada |
| `strategic_calendar` | Calendário estratégico | Calendário e envio de avisos às empresas |
| `tarefas` | Tarefas | Quadros, processos-modelo, cartões |
| `methodology` | Direcionamento Estratégico | Templates de satisfação, regras de Soluções NR-1 e os blocos «Soluções Talents» (Visão geral) e «Serviços que a empresa pode contratar» (Plano de ação) do painel NR-1 |
| `financeiro_resumo` | Financeiro · Resumo | Resumo financeiro |
| `financeiro_dre` | Financeiro · DRE | DRE gerencial: Ver (demonstrativo e exportações), Editar (lançamentos, contas, linhas), Validar (fechar e reabrir mês). Já vem no perfil «Administrador Talents»: todo membro da Equipe tem acesso total, sem concessão |
| `financeiro_vendas` | Financeiro · Vendas | Vendas e parcelas |
| `financeiro_comissoes` | Financeiro · Comissões | Comissões, pagamentos e devoluções |
| `financeiro_comissoes_adiantamento` | Financeiro · Comissões · Pagar antes do recebimento | Pagar acima do liberável (até o saldo) e assumir devolução como perda (ação Criar) |
| `financeiro_contas_bancarias` | Financeiro · Contas bancárias | Contas e transferências |
| `financeiro_contas_a_pagar` | Financeiro · Contas a pagar | Contas a pagar |
| `financeiro_contas_a_receber` | Financeiro · Contas a receber | Ledger de recebíveis e parcelas |
| `financeiro_formas_pagamento` | Financeiro · Formas de pagamento | Cadastro de formas |
| `nr1_dados_brutos` | Pesquisas NR-1 · Dados brutos (interno) | Exportação CSV linha a linha, sempre auditada |
| `nr1_oportunidades` | Comercial · Oportunidades NR-1 (agregado) | Fila comercial NR-1 e perfil Comercial do painel NR-1 |
| `settings` | Configuração · Geral e Frases do dia | IA (Mia), SMTP, Sólides, IA de Feedbacks; cartas da frase do dia (`/admin/frases-do-dia`) |
| `equipe` | Configuração · Equipe | Usuários admin, matriz |
| `empresa_talents` | Configuração · Empresa Talents | Dados da própria consultoria |
| `ferias` | Férias | Férias por empresa selecionada |

**Módulos legados** (não aparecem na matriz, mas grants antigos continuam valendo e se expandem para os filhos, via `AdminPermissionModule::legacyExpansionMap()`):

| Legado | Expande para |
|--------|--------------|
| `financeiro` | todos os `financeiro_*` |
| `comercial` | `comercial_resumo`, `comercial_propostas`, `comercial_processos`, `comercial_valores_contratos` |
| `solides` | `solides_banco_talentos`, `solides_acompanhamento`, `solides_profiler` |
| `entrevistas` | `entrevistas_ia`, `entrevistas_roteiros`, `entrevistas_reunioes` |
| `companies` | `companies_diagnostico`, `companies_contratos_fechados` |

`comercial_resumo` (tela antiga unificada na Gestão) e `training` (Capacitação) existem no enum, mas estão fora da matriz.

### 2.4 Permissões do portal da empresa

Duas condições precisam ser verdadeiras para um usuário da empresa usar um módulo:

1. **O módulo está habilitado na empresa** (`Company::hasModuleEnabled`).
2. **O usuário tem a permissão** (`company_admin` tem todas as dos módulos habilitados; `company_user` precisa do par módulo × ação concedido em `user_permissions`).

A checagem de rota é `EnsureModulePermission` (`can.module:{módulo}[,ação]`). Algumas rotas exigem também `EnsureCompanyAdmin`.

| Módulo (`PermissionModule`) | Rótulo | Habilitado na empresa quando… | Restrição adicional |
|-----------------------------|--------|-------------------------------|---------------------|
| `pesquisas` | Pesquisas NR1 | `nr1_access` = sim | — |
| `planos_acao` | Planos de ação | `nr1_access` = sim | — |
| `relatorios` | Relatórios e exportações | `nr1_access` = sim | ação `validate` autoriza validar documentos e registrar ciência/integração PGR |
| `departamentos_cargos` | Setores e cargos | `nr1_access` = sim | — |
| `configuracoes_empresa` | Configurações da empresa | `nr1_access` = sim | sem tela própria hoje |
| `usuarios` | Usuários | `nr1_access` = sim | só `company_admin` |
| `calendario_estrategico` | Calendário estratégico | `strategic_calendar_access` = sim | — |
| `tarefas` | Tarefas | `tasks_access` = sim | — |
| `rhid` | RHID / Ponto | `rhid_access` = sim | — |
| `denuncias` | Denúncias | `denuncias_access` = sim | — |
| `sugestoes` | Canal de sugestões e dúvidas | `sugestoes_access` = sim | — |
| `feedbacks` | Feedbacks internos | `feedbacks_access` = sim (marcado por padrão em empresa nova, com ou sem assinatura) | `company_user` conforme a matriz de permissões |
| `ferias` | Férias | `ferias_access` = sim | só `company_admin` |
| `desligamento` | Pesquisa de Desligamento | `desligamento_access` = sim | — |
| `acompanhamento` | Acompanhamento | `acompanhamento_access` = sim | contador no menu só para `company_admin` |
| `metodologia` | Direcionamento Estratégico | `metodologia_access` = sim | rotas do portal comentadas (Oculto) |
| `capacitacao` | Capacitação | nunca (`false` fixo) | fora da matriz |

**Módulos por empresa (sim ou não).** Na ficha (Nova empresa e Editar empresa) cada módulo é um checkbox, gravado na coluna booleana `*_access` da empresa (`App\Support\Companies\CompanyModuleAccess`). A assinatura só **pré-preenche** as marcações: escolher outra marca os módulos dela, «Sem assinatura» desmarca os que vêm de assinatura (o admin pode remarcar antes de salvar), voltar à assinatura salva restaura o que estava salvo, e um aviso aparece quando havia ajuste manual a perder. Feedbacks internos não vem da assinatura: nasce marcado e a troca não mexe nele. Depois de salvo, o valor é da empresa: editar os módulos de uma assinatura não altera empresas já cadastradas (a tela da assinatura avisa). Coluna nula (registro gravado fora do formulário) ainda segue a assinatura ativa. No inquilino PASSEG só o NR-1 aparece (`config/tenants.php`, `company_modules`) e ele é **obrigatório** (`required_company_modules`): checkbox marcado e bloqueado; na criação e na edição o servidor grava o NR-1 ligado mesmo que venha falso ou não venha, e ignora os outros módulos. A conversão dos três estados anteriores (migration `2026_12_10_120000`) gravou o estado efetivo de cada empresa: forçado habilitado ficou marcado, forçado desabilitado ficou desmarcado e «segue a assinatura» ficou com o valor da assinatura ativa (Feedbacks: marcado); o valor anterior fica em `module_access_backup` para o rollback, e `companies:check-module-access` compara (só leitura).

### 2.5 Portal próprio da empresa (marca)

| Item | Regra |
|------|-------|
| Endereço | `GET /entrar/{slug}`; `slug` em minúsculas, números e hífens (`[a-z0-9]+(-[a-z0-9]+)*`) |
| Configuração | Admin → Empresa → Editar → «Portal de entrada»: «Portal ativo» (`portal_enabled`) e «Identificador» (`portal_slug`). Os campos de marca (nome, cor principal, cor secundária e logo) saíram da tela: a personalização por cliente está desativada |
| Login | Usa o mesmo formulário de login; só aceita usuário com workspace ativo naquela empresa. Credencial válida de outra empresa recebe a mesma mensagem de falha (não revela existência) |
| Sessão | Guarda o slug (`CompanyPortal::SESSION_KEY`) para o «Sair» voltar ao `/entrar/{slug}` |
| Slug inexistente ou portal desligado | 404 |
| Marca por cliente (desativada) | O portal e o `/entrar/{slug}` usam sempre a identidade da Talents: sem tema no `<head>`, logo e título da aba padrão. O único ponto que decide a marca, `CompanyPortal::brandFor`, devolve nome e cores nulos. As colunas `brand_name`, `brand_primary_color`, `brand_secondary_color` e `logo_path` e os valores salvos continuam no banco, sem leitura. `App\Support\BrandTheme`, `utils/brandTheme.js`, as variáveis `--talents-*`/`--brand-secondary*` e a injeção no `app.blade.php` ficam para a marca do inquilino. As telas usam os tokens `talents-*`, que no tema padrão dão o roxo da Talents |

### 2.6 Perfis do painel NR-1

O painel NR-1 (`/nr1`) tem perfis próprios, derivados do papel e das permissões (`App\Support\Nr1Shell\Nr1Shell`):

| Perfil | Quem | Seções que pode ver | Abre em |
|--------|------|---------------------|---------|
| Talents | `super_admin` com `companies:view` | Visão geral (com «Soluções Talents» no fim, se tiver `methodology:view`), Resultados, Parecer, Plano de ação (com o bloco «Serviços que a empresa pode contratar», se tiver `methodology:view`), Oportunidades (Campanha NR-1 fora do menu; rota `/nr1/campanha` permanece para gestão) | Visão geral |
| Comercial | `super_admin` sem `companies:view`, com `nr1_oportunidades:view` | Oportunidades (a seção Soluções saiu do painel; as regras ficam em `/admin/solucoes-nr1`) | Oportunidades |
| Empresa | `company_admin` ou `company_user` | Visão geral, Resultados, Parecer (com `relatorios`), Plano de ação (com o bloco «Serviços que a empresa pode contratar», se tiver `pesquisas`) (Campanha NR-1 fora do menu) | Visão geral |
| Colaborador | sem login, pelo link | Campanha NR-1 e Minha jornada | Minha jornada |

A decisão é a mesma para o menu e para a rota: esconder o item nunca é a única barreira; a rota responde 403/404 se o perfil não pode ver a seção. Detalhes no capítulo 8.

### 2.7 Inquilinos (admin white-label de parceiros)

Decisão da gestão de 07/12/2026 (banco único decidido em 08/12/2026): a **PASSEG** (PASSEG Segurança e Medicina do Trabalho) tem um admin próprio, white-label, em `https://talentsgestao.com/passeg`, com todas as funcionalidades do `/admin`, do portal da empresa e do NR-1, para atender os clientes dela. Plano completo em `docs/passeg-inquilino/`.

- **Banco único com separação por inquilino** (decisão da gestão de 08/12/2026, que substituiu o banco por inquilino). A PASSEG usa o mesmo banco da Talents, e cada registro das tabelas de dados (157 tabelas, lista em `App\Tenancy\TenantTables`) tem a coluna `tenant_key` (`talents` | `passeg`; os dados anteriores são todos `talents`). Cada inquilino só lê e grava os seus: o trait `BelongsToTenant` (em todo modelo de dados) filtra toda consulta Eloquent pelo inquilino corrente, preenche `tenant_key` ao criar e recusa gravar no outro inquilino ou trocar o inquilino de um registro; o vínculo de rota com registro do outro lado dá 404; as regras `exists:`/`unique:` filtram pelo inquilino (`TenantPresenceVerifier`); consultas sem Eloquent passam por `TenantDb::table()`. Ficam globais só as definições do sistema (`modules`, `survey_method_versions`), as tabelas-ponte (herdam dos dois lados que ligam) e as de infraestrutura (fila, cache, sessões, migrations). Também separados por inquilino: cookie de sessão (path `/passeg`), prefixo de cache, pasta de arquivos e chave de criptografia derivada da `APP_KEY`. A Talents não vê nada da PASSEG e a PASSEG não vê nada da Talents; não há visão agregada nem usuário dos dois lados. Vendas, financeiro e comissões da PASSEG são só dela.
- **Unicidades por inquilino.** E-mail de usuário, `portal_slug`, códigos `PROP-`/`VENDA-`/`CONTR-` (sequência própria em cada lado), protocolo da rodada NR-1, slugs de produto, forma de pagamento, plano e modelo de tarefas, nome do modelo de contrato, número da frase do dia, `solides_id` e `factor_label`: o mesmo valor pode existir nos dois inquilinos. O CNPJ não tem unicidade: a PASSEG pode existir como cliente nos dois lados. O protocolo de denúncia `DEN-AAAA-NNNNN` continua por empresa. Tokens públicos (pesquisa, denúncia, desligamento, avaliação etc.) são aleatórios e únicos no geral.
- **Admin da PASSEG só com o NR-1** (decisão de 09/12/2026, substitui a de NR-1, Clientes e Configuração do mesmo dia). Em `config/tenants.php`: `passeg.menu` = `nr1` (itens da barra lateral) e `passeg.allowed_modules` = `nr1`, `companies` (rotas do admin que existem); sem as chaves, como na Talents, nada muda. Aplicado por `App\Tenancy\TenantModules` e pelo middleware `tenant.modules` no grupo do `/admin`: o menu mostra só **NR-1**, o menu do usuário só nome, perfil e «Sair», e toda outra rota `admin.*` responde **404**, também para o Owner (Home de métricas, Comercial, Financeiro, Contratação, Entrevistas, Feedbacks, Voz do Time, Mapa de Propósito, Denúncias, Sugestões, Calendário, Tarefas, Leads, Avaliações, Diagnóstico, Contratos fechados, Ponto, Planos, Modelos NR-1, Frases do dia, Processos e **Configuração inteira**: Geral, Marca, SMTP, IA, Equipe e Empresa). A decisão é pelo nome da rota: `companies` cobre `admin.companies.*` (cadastro, lista, ficha, Acessos, contatos, boas-vindas do empresário e o NR-1 da empresa), menos `admin.companies.rhid-metrics` e `admin.companies.methodology-templates.*` (`TenantModules::EXCLUDED_ROUTES`); `nr1` cobre o que o painel `/nr1` chama no admin (vídeos, questionário do modelo, oportunidades e regras de soluções); avisos e notícias da barra superior ficam sempre. A gestão das empresas não tem item no menu: abre pelo fluxo do NR-1 (botão «Ir para Clientes» da escolha de empresa vazia, «Abrir ficha» etc.), e o item NR-1 fica ativo nela. Depois do login, a primeira tela é a **escolha da empresa do NR-1** (`/passeg/nr1/empresas`, `TenantModules::homeRouteName`, usado por `AdminHomeResolver`); `/passeg/admin/dashboard` leva até ela. Na ficha da empresa ficam: Empresa (atalhos Editar empresa, Acessos, Pesquisas e parecer; Dados, Mapeamentos disponíveis, Pesquisas e parecer e Excluir empresa) e a aba Contatos; somem as abas Gestão de ponto, Colaboradores e Regulamento interno, o botão Avaliação, os atalhos de Ponto, Colaboradores, Regulamento interno, Mapa de Propósito, Avaliações, Férias, Destaques e Denúncias, os cartões Assinaturas e Direcionamento Estratégico e os links para Planos, Templates de satisfação e o catálogo de modelos NR-1. Marca (cor e logo) só por `config/tenants.php`: sem Configuração no inquilino, `TenantBrand` ignora `tenant_brand_settings`. A rotina de Acessos não muda: o «Administrador da empresa» continua Owner. Props Inertia `tenant.modules`, `tenant.menu`, `tenant.admin_routes` e `tenant.admin_routes_excluded` (nulos na Talents).
- **Links do admin sempre com o prefixo** (correção de 09/12/2026). O `@routes` declara `const Ziggy`, que não vira `globalThis.Ziggy`; a leitura só de `globalThis` perdia o prefixo em todo `route()` dos templates e, no `/passeg`, «Clientes» abria `/admin/companies` da Talents e caía no login de lá. `currentZiggyConfig()` (`resources/js/utils/tenantPath.js`) segue a mesma ordem do Ziggy. Testes: `tests/JavaScript/tenantPath.test.mjs` e `PassegAdminModulesTest` (rotas fora dos módulos com 404, redirects com o prefixo, nenhum autenticado mandado ao login, Talents sem 404).
- **Mesmas telas e rotas, com prefixo.** `/passeg/login`, `/passeg/admin/...`, `/passeg/client/...`, `/passeg/nr1/...`, `/passeg/entrar/{slug}` e as páginas públicas por token. O prefixo da URL define o inquilino e a busca do token passa pelo filtro: token de um lado aberto no prefixo do outro dá 404. A landing e os leads existem só na Talents: `/passeg` (com ou sem barra) leva ao painel, que leva ao login da PASSEG quando não há sessão (resolvido no `IdentifyTenant`, antes do roteador, porque com `route:cache` a raiz do prefixo não casava com a rota «/» e dava 405). Códigos sem view própria do Laravel (ex.: 405) usam as views de reserva `errors/4xx` e `errors/5xx`, nunca a página genérica do Symfony.
- **Fila e agendamentos.** Todo job leva o inquilino no payload e o worker troca o contexto antes de executar (filtro de dados, marca, SMTP, disco); job sem inquilino ou com inquilino desconhecido falha, em vez de rodar na Talents. O scheduler roda cada comando em cada inquilino (`tenants:run`).
- **Contas separadas.** Usuários, senhas e convites são por inquilino (`users.tenant_key`; tokens de senha com chave `tenant_key` + e-mail): o mesmo e-mail pode ter uma conta em cada lado, com senhas diferentes, e a conta de um lado não entra no outro (o login consulta sob o filtro e `EnsureUserBelongsToTenant` invalida a sessão de usuário de outro inquilino). Perfis iguais aos da Talents: Owner do inquilino (acesso total e Equipe) e Usuários pela matriz; Administrador da empresa e Usuário no portal dos clientes dele. O primeiro Owner sai da sincronização dos Acessos da empresa PASSEG (abaixo); o comando `tenants:create-owner` continua disponível, mas não é passo de implantação.
- **A Talents opera os clientes da PASSEG, com autonomia total e de mão única** (decisão da gestão, 15/12/2026; leitura e escrita desde 16/12/2026). A equipe interna da Talents vê e age sobre todos os dados dos clientes da PASSEG em todo o sistema, como faz com os próprios; a PASSEG não vê nada da Talents. Inquilinos lidos em `App\Tenancy\CrossTenantReader::READS` (`talents` lê `passeg`; a PASSEG não lê ninguém). **Troca de contexto central, só dos DADOS** (`App\Tenancy\RecordTenantContext`): o middleware `ActAsRecordTenant` (antes do `SubstituteBindings`) reconhece o registro da PASSEG pelos parâmetros da rota (empresa, campanha, setor… em qualquer modelo com `BelongsToTenant`), pela empresa ou campanha do painel NR-1 (`?empresa=`, `?campanha=` ou a empresa em foco na sessão) ou pelo campo «Cliente de: PASSEG» da Nova empresa, e resolve os parâmetros no inquilino da PASSEG; o `RecordTenantControllerDispatcher` executa a ação e monta a resposta em `TenantManager::runData`: filtro de `tenant_key`, chave de criptografia, disco, cache, catálogos, SMTP («PASSEG - NR-1») e fila da PASSEG. Login, sessão, cookie, permissões (as do usuário da Talents), marca, menu e notificações continuam da Talents (`HandleInertiaRequests` avalia a moldura na Talents); links e redirecionamentos das telas internas ficam na raiz da Talents (`TenantAwareUrlGenerator`), e links públicos e de e-mail (convite, pesquisa, portal) são da PASSEG. O escopo de inquilino nunca é desligado. **Autoria:** o que a Talents grava com o próprio id numa coluna de usuário (FK para `users`, `user_id`, `*_by`) fica com o usuário-sistema «Equipe Talents» do inquilino da PASSEG (`App\Tenancy\TenantAuthorship`: inativo, sem vínculo nem login, e-mail `equipe-talents@sistema.invalid`), e as telas do `/passeg` mostram «Equipe Talents». **Auditoria:** toda ação de escrita fica em `tenant_cross_actions`, no inquilino da PASSEG (usuário da Talents em texto, método, rota, caminho, status e data). Só a equipe interna da Talents (super admin) entra nesse modo, com as mesmas permissões de módulo que tem na Talents; usuário de empresa cliente nunca vê outra empresa. Telas: lista de Clientes misturada (filtro «Origem: Todas / Talents / PASSEG», selo e cor por origem; mesma ficha, edição, acessos, convites e exclusão), «Nova empresa» com «Cliente de: Talents / PASSEG» (na PASSEG, só o NR-1), escolha de empresa do NR-1 e «Criar nova pesquisa» misturadas (a campanha de empresa da PASSEG nasce na PASSEG, com os modelos e setores dela e a mesma regra de setor obrigatório), e o painel NR-1 completo (campanhas, resultados, parecer, documentos, plano), com o mesmo gate de publicação e o mesmo anonimato e mínimo por grupo (`Nr1GroupPrivacy`). Com dados da PASSEG em uso, a moldura mostra a linha verde «Cliente da PASSEG: dados gravados no sistema da PASSEG». Os endereços antigos `admin.companies.foreign.show` e `nr1.foreign.show` só redirecionam. Equipe, SMTP e marca da PASSEG continuam geridos no `/passeg`. Cor por origem (tokens `--ui-origin-talents` roxo `#542168` e `--ui-origin-passeg` verde `#93C983` com texto `#1B2A4A`) depende só do inquilino dono do cadastro ou da marcação «Cliente PASSEG», nunca do nome nem da marca da empresa: a empresa «PASSEG Segurança e Medicina do Trabalho» é cliente da Talents e fica roxa. Os chips de status (Em edição, Ativa, Modelo anterior, Publicada) mantêm as próprias cores.
- **Marcação visual «Cliente PASSEG»** (só organização interna da equipe da Talents). Coluna booleana `companies.is_passeg_client` (padrão falso, sem migração de dados), marcada na edição da empresa no admin da Talents (`PassegMark::visibleTo`: só a equipe interna da Talents vê e altera). A cor e o selo vêm **só** dela: marcada = verde (`--ui-origin-passeg`, texto `--ui-origin-passeg-ink`) com o selo «PASSEG»; não marcada = roxo da Talents; os cadastros criados no /passeg (leitura cruzada acima) são PASSEG **por origem**: aparecem misturados às empresas da Talents, sempre em verde com o selo «PASSEG», sem depender do checkbox, que não existe para eles (a ficha deles é somente leitura). O filtro «PASSEG» inclui os dois casos. A PASSEG nunca vê empresa da Talents, marcada ou não. Aparece na lista de Clientes (com filtro Origem e legenda), no detalhe da empresa, em NR-1 «Escolha a empresa» (faixa, avatar, filtro), no modal «Criar nova pesquisa» e no cabeçalho do painel NR-1 (avatar e selo). Não altera acesso, módulos, isolamento entre inquilinos, logins, e-mails, campanhas, links públicos, o portal da empresa nem o /passeg, onde a marcação não aparece. Sem auditoria própria (a edição de empresa não tem trilha de auditoria hoje).
- **A PASSEG continua cliente da Talents.** O cadastro da PASSEG como empresa cliente da Talents (`/entrar/passeg`, NR-1 dela) fica intacto e não se mistura com o inquilino.
- **Acesso da empresa PASSEG vira login no inquilino passeg** (decisão de 08/12/2026). A empresa cliente vinculada ao inquilino é achada pelo CNPJ em `config/tenants.php` (`client_company_cnpj`, padrão `14.281.966/0001-59`, a empresa PASSEG de Clientes em produção; `PASSEG_COMPANY_CNPJ` só sobrescreve; comparado só pelos dígitos com o CNPJ cadastrado na empresa; vazio = nenhuma empresa vinculada, nada é provisionado), nunca pelo nome. O fluxo é **invisível** (decisão de 09/12/2026): a tela de Acessos da empresa vinculada é idêntica à de qualquer outra empresa (sem aviso, coluna, botão ou mensagem que mencione o sistema PASSEG; a mensagem de criação é só «Acesso criado. Enviamos o e-mail para definir a senha para {e-mail}.»). Por baixo, em `/admin` (Clientes › PASSEG › Acessos): **criar** um Acesso cria, logo depois de salvá-lo, um usuário no inquilino passeg com o mesmo nome e e-mail e envia o convite de lá (e-mail separado, assunto «Convite — equipe administrativa PASSEG», marca e link `/passeg/...`); **editar** atualiza nome, e-mail e perfil; **desativar** ou **excluir** desativa o login (conta e vínculo, sem apagar dados); **reativar** reativa. Perfil pelo papel do Acesso: **Administrador da empresa** = **Owner** da PASSEG (pode haver mais de um), **Usuário da empresa** = membro da Equipe **sem permissões** (o Owner da PASSEG concede na Equipe). A senha é separada: o usuário da PASSEG nasce com senha aleatória (hash nunca é copiado; a senha da Talents não entra no `/passeg`). Usuário criado direto no `/passeg` nunca é alterado: se o e-mail já pertence a um deles, o Acesso da Talents é salvo normalmente e o login não é criado. **Falhas não aparecem na tela:** vão para o log e para a auditoria (`failed`, sem repetir a mesma falha seguida); o Acesso da Talents nunca é desfeito por elas. **Rotina `tenants:provision-accesses`** (scheduler, a cada 10 minutos, só no inquilino padrão, idempotente): percorre os Acessos ativos da empresa vinculada e cria o login dos que ainda não têm (inclusive os anteriores à funcionalidade e os que falharam), acerta nome, e-mail, ativo e perfil, e envia o convite que nunca saiu; não reenvia para quem já tem convite pendente ou senha definida. Nada exige comando manual no servidor. Só o `/admin` provisiona (o portal da empresa, em `/client/users`, não). Toda escrita entre inquilinos fica em `App\Tenancy\TenantAccessProvisioner` (vínculo `users.provisioned_from_user_id`, sem chave estrangeira), com auditoria em `tenant_access_audit_logs` (`provisioned`, `updated`, `deactivated`, `reactivated`, `failed`; `owner_changed` e `invitation_resent` só no histórico).
- **Configurações próprias.** SMTP e remetente, chaves de IA e Whisper, Sólides e meta do painel têm uma linha por inquilino (`tenant_key` único nessas tabelas), na Configuração · Geral do Owner dele. Inquilino sem SMTP próprio envia pelo SMTP salvo no painel da Talents (`TenantMailFallback`, só leitura), com o nome de remetente de `tenants.{chave}.mail.from_name` (PASSEG: «PASSEG - NR-1», em todos os e-mails dela) ou, sem ele, o nome da marca; o endereço é o de `tenants.{chave}.mail.from_address`, se configurado, ou o do SMTP da Talents; sem SMTP na Talents também, vale o `MAIL_*` do `.env`. Em produção, se o driver efetivo for `log` ou `array`, «Reenviar convite» da empresa mostra erro e não gera token. Sem IA configurada, a IA fica sem chave do lado dele. `tenants:check-consistency` confere que nenhum registro aponta para um pai de outro inquilino.
- **Marca.** Nome PASSEG, cores `#1B2A4A` (principal) e `#93C983` (secundária) em todas as telas do inquilino, nos e-mails (layout, componentes e os e-mails de convite, avisos NR-1, avaliação, contratação e assinatura) e nos PDFs (questionário, laudo e documentos NR-1, panorama, resumo executivo, plano de ação, proposta, contrato, dossiê, desligamento, feedback, encaminhamento): nome, logo, cores derivadas da principal (`TenantBrand::palette`/`documentColors`, contraste AA), rodapé com a razão social e links `/passeg/...`; telefone/WhatsApp, endereço e slogan da Talents não saem no inquilino. **Logo:** o enviado pelo Owner na tela de marca (só em inquilino com Configuração; na PASSEG, não); senão o padrão do config (`brand.logo` = `public/brands/passeg/logo.png`, o logo real da PASSEG, que vale só se o arquivo existir); sem nenhum, e-mails e PDFs mostram o nome em texto e a barra lateral a inicial em quadrado na cor da marca. Na barra lateral (admin e portal do inquilino, inclusive o menu do celular), o logo ocupa o mesmo bloco de 40 px de altura do logo da Talents, contido na largura útil (sem cortar nem esticar, `alt` com o nome da marca). Recolhida, a barra usa `brand.icon` (`public/brands/passeg/icon.png`, versão quadrada, opcional; prop `tenant.icon_url`, nula com logo enviado) e, sem ele, o logo inteiro contido na área do ícone.
- **Paleta por inquilino** (09/12/2026). Toda cor de marca da interface vem de tokens: o bloco «brand-palette» de `resources/css/tokens.css` é o único lugar com os tons (`--brand-{rrggbb}`, um por tom da Talents, com o valor exato dele), além da escala `--talents-*`/`--primary*` e dos papéis `--brand-hero` (gradiente do banner), `--brand-focus`, `--brand-accent` (secundária) e `--brand-on-primary`. Na Talents nada muda; no inquilino, `App\Support\BrandPalette` converte cada tom para a matiz da cor principal dele (mesma posição de claro/escuro, saturação proporcional) e `BrandTheme::rootCss` injeta tudo no `<style id="brand-theme">` do `<head>` (servidor, sem piscar o roxo). A cor principal vem do config (PASSEG `#1B2A4A`, verde de apoio `#93C983`, ambos amostrados do logo) e, na PASSEG, muda só no config (a tela de marca existe só em inquilino com Configuração). Uso: Tailwind `bg-brand-632a7e` (a lista sai do próprio `tokens.css`), CSS `rgb(var(--brand-632a7e))`, JS `brandColor('632a7e')` (gráficos), PDFs e e-mails `$tenantBrand['doc']['632a7e']`. O painel NR-1 (`nr1-shell*.css`, `nr1-theme.css`, `Nr1Button`) e o banner «NR-1 · Escolha a empresa» usam os tokens. Ficam fixos, por regra: cores semânticas (sucesso, alerta, erro), faixas de risco do NR-1, cores de dados com significado (dimensões, grupos e escala do NR-1, paletas categóricas de gráficos, avatares, categorias do calendário, cor escolhida pelo usuário na tarefa), a landing pública, os modelos jurídicos de contrato e a paleta de e-mail da Talents em `TenantBrand`. `BrandPaletteRulesTest` falha com roxo da Talents fixo fora de `tokens.css` e da lista de exceções, com token usado e não declarado, e confere a injeção no `/passeg` e na Talents e os PDFs do `/passeg`. PDFs já emitidos não mudam.
- **Tela de marca** (Configuração · Geral → aba «Marca», só do Owner de inquilino com Configuração em `allowed_modules`; não existe na Talents nem, desde 09/12/2026, na PASSEG, e a rota `POST /admin/settings/marca` devolve 404 nas duas): nome, razão social, cores principal e secundária, logo (PNG/JPG até 2 MB, para fundo claro; enviar, trocar ou remover), site, e-mail de contato, **nome do remetente** e **e-mail de resposta**. Campo vazio usa o padrão de `config/tenants.php`. Grava em `tenant_brand_settings` (uma linha por inquilino); a Talents nunca lê essa tabela. Remetente no inquilino: nome da marca → nome do SMTP do painel → `tenants.{chave}.mail.from_name` → nome do remetente da marca (este prevalece); o endereço de envio é o do SMTP (ou o do `.env`). A Talents não muda: o remetente dela segue o SMTP do painel.
- **Catálogos** (planos, templates NR-1 e versões de instrumento, formulários de metodologia, modelos de feedback e de entrevista, calendário estratégico global, produtos, modelos de contrato e processos comerciais, modelos de tarefas, vídeos de orientação NR-1, formas de pagamento, frases do dia e os vínculos fator NR-1 → serviço, estes sem dono comercial e sem revisão): nascem como cópia dos da Talents pelo comando `tenants:copy-catalogs passeg` (lista e ordem em `App\Tenancy\TenantCatalogs`) e depois são independentes. No banco único a cópia grava linhas novas com `tenant_key` do destino e ids novos (filhos com os ids traduzidos), numa transação; só lê linhas da Talents e só grava linhas do inquilino. Tabela que já tem linhas no destino é pulada com os filhos, e as casadas pela chave natural (formas de pagamento, frases do dia) só recebem o que falta: rodar de novo não duplica. Módulos e versões de método são globais e não são copiados (o plano copiado aponta para os mesmos módulos). Autoria e vínculos com empresa/usuário da Talents ficam nulos; modelos de empresa (feedback, eventos de calendário da empresa) não são copiados; os arquivos (modelo de contrato, processos, anexos, vídeos) vão para o disco do inquilino. `--dry-run` só mostra o que seria copiado. **Cópia automática do NR-1** (09/12/2026): a rotina agendada `tenants:provision-accesses` (a cada 10 min, na Talents) copia sozinha, uma vez por inquilino, os catálogos do NR-1 (`TenantCatalogCopier::AUTOMATIC_TABLES`: planos com os módulos, modelos e instrumentos de pesquisa NR-1 com seções, perguntas e versões, vídeos de orientação e regras fator NR-1 → serviço), com as mesmas regras do comando, e garante um plano ativo com o módulo NR-1 (sem nenhum entre os copiados, cria o plano «NR-1» só com ele). Nunca copia cliente, venda, financeiro nem Acesso. Registra na auditoria (`tenant_access_audit_logs`, ação `catalogs_copied`, com o resumo por tabela e o plano NR-1), que também marca que já foi feito; falha fica no log e como `failed` e a próxima rodada tenta de novo. Os demais catálogos (feedback, entrevistas, tarefas, comercial etc.) continuam só pelo comando. Antes da cópia, a PASSEG não tem catálogo nenhum (as migrations semeiam só a Talents).

---

## 3. Autenticação, sessão e conta

### 3.1 Telas

| Rota | Página | Função |
|------|--------|--------|
| `GET /login` | `Auth/Login` | Login geral (e-mail e senha). Mostra aviso «Sessão expirada» quando aplicável |
| `GET /entrar/{slug}` | `Auth/Login` (com marca) | Login pelo portal da empresa |
| `GET /forgot-password` | `Auth/ForgotPassword` | Pede link de redefinição |
| `GET /reset-password/{token}` | `Auth/ResetPassword` | Define nova senha (também usada no convite) |
| `GET /workspaces/selecionar` | `Auth/SelectWorkspace` | Escolha do ambiente |
| `GET /verify-email` | `Auth/VerifyEmail` | Verificação de e-mail |
| `GET /confirm-password` | `Auth/ConfirmPassword` | Reconfirma a senha para ações sensíveis |
| `GET /profile` | `Profile/Edit` | Nome, e-mail, senha e exclusão da conta |

O cadastro público (`Auth/Register`) existe no código herdado do Breeze, mas não é usado: o acesso é sempre por convite.

**Visual das telas de autenticação.** Nos demais inquilinos (ex.: `/passeg`) o mesmo layout usa as cores e o logo do inquilino: constelação na cor secundária, logo estático no palco (com halo leve no campo de senha), sem borboleta, frases, link nem voo; ícone da aba, descrição e Open Graph também são os dele, sem o manifest PWA da Talents. Na Talents: `Auth/Login` usa o `AuthStageLayout`, na identidade da landing: tela dividida a partir de 1024 px (palco roxo com constelação que reage ao cursor, borboleta que se monta, frases já existentes na landing e o link «Conhecer a Talents», ausente no portal da empresa) e, abaixo disso, faixa superior de 35% da altura. No campo de senha o palco entra em modo foco (constelação mais apagada e lenta, afastada da marca, com um halo que pulsa atrás dela); cada tecla faz uma luz percorrer um trecho das asas (ao apagar, no sentido inverso), sem usar o que foi digitado; a borboleta é o path original e não se deforma. Com movimento reduzido a constelação só fica mais apagada; no `/passeg` não há luzes, só o escurecimento e o halo atrás do logo. Saudação pelo horário do navegador, rótulos flutuantes, aviso de Caps Lock, resposta visual a erro e, no sucesso, a borboleta voa durante a troca de página (View Transitions, sem atrasar o redirecionamento). Com movimento reduzido não há animação; sem canvas ou sem o arquivo da borboleta ficam o fundo e o logo. O desenho da borboleta é `public/brands/talents/borboleta.svg`, usado também pela landing. `Auth/ForgotPassword`, `Auth/ResetPassword` (também o convite), `Auth/ConfirmPassword` e `Auth/VerifyEmail` usam o mesmo layout e o mesmo palco, sem o voo de saída. Escolha de workspace, cadastro e a assinatura pública de feedback continuam no `GuestLayout`.

### 3.2 Fluxo de login

1. Usuário informa e-mail e senha.
2. `LoginRequest` limita a **5 tentativas** por chave (e-mail + IP); depois mostra o tempo de espera.
3. Usuário inativo ou sem workspace ativo é recusado.
4. `WorkspaceManager::redirectAfterLogin` decide o destino (2.2). Não há etapa de código (3.5).

### 3.3 Convite e definição de senha

1. A conta é criada pela Talents (equipe, primeiro `company_admin`) ou pelo `company_admin` (usuários da empresa).
2. O sistema envia e-mail (`UserInvitationMail` ou `CompanyAdminInvitationMail`) com link para `reset-password/{token}?email=…`.
3. Os tokens de convite usam o broker `invitations`, com repositório **sem expiração por tempo**: o link vale até o primeiro uso.
4. Ao definir a senha, o sistema grava `password_set_at`.
5. «Reenviar convite» existe para empresa (primeiro admin), usuário da empresa e usuário da equipe. O convite de revisor externo saiu em 04/12/2026.
6. A redefinição comum de senha (`forgot-password`) expira em 60 minutos (`AUTH_PASSWORD_RESET_EXPIRE_MINUTES`).

### 3.4 Sessão

- Aviso antes da expiração, com antecedência configurada em `SESSION_WARNING_MINUTES` (padrão 5).
- Após expirar, o login mostra «Sessão expirada».
- `POST /logout` encerra só a sessão do inquilino da requisição (cookie e token CSRF dele); o portal da empresa volta para o login com marca; no `/passeg` volta para `/passeg/login`; a Talents, para a raiz. O `route()` do navegador mantém o prefixo do inquilino (`ziggyRelative`/`tenantPath`), senão o POST ia ao `/logout` do outro lado e dava 419.

### 3.5 Verificação em duas etapas (removida em 17/12/2026)

A verificação em duas etapas (MFA/TOTP) saiu de todo o sistema, na Talents e na PASSEG, por decisão de produto. O login não tem etapa de código, não há telas de inscrição, desafio, códigos de recuperação nem reset, e as ações que pediam verificação recente (publicar documentos NR-1, exportar dado bruto, gravar a Revisão interna, recalcular a campanha) seguem só as permissões normais do perfil. Saíram as rotas `/mfa/*` e `POST /admin/users/{user}/mfa/reset`, o middleware `mfa` (`EnsureMfa`), `MfaService`, `MfaController`, `MfaResetController`, o comando `mfa:reset`, os e-mails `MfaResetMail` e `MfaSecurityMail`, `config/mfa.php` e as variáveis `MFA_*`.

**Sem uso, mantido no banco para uma limpeza futura (sem decisão):** tabelas `user_mfa_credentials`, `user_mfa_recovery_codes` e `mfa_audit_events` (apagam em cascata com o usuário) e a dependência `pragmarx/google2fa` no `composer.json`.

### 3.6 Perfil do usuário

Em `/profile` o usuário altera nome e e-mail (`ProfileUpdateRequest`), troca a senha (exige a atual) e pode excluir a própria conta (exige senha). O cartão do usuário no rodapé da sidebar leva ao perfil. Num inquilino (`/passeg`), o perfil fica sob o prefixo (`/passeg/profile`) e usa a moldura dele (`AdminLayout` para a equipe interna, `ClientLayout` para a empresa), com os mesmos módulos e a marca do inquilino; na Talents segue no `AuthenticatedLayout`.

---

## 4. Mapa de navegação

### 4.1 Visão geral entre superfícies

```mermaid
flowchart LR
    L[Landing /] -->|Entrar| LOGIN[/login/]
    P[Portal /entrar/slug] --> LOGIN2[Login com marca]
    LOGIN --> WS{Workspaces ativos}
    WS -->|1 Talents| ADM[/admin/dashboard/]
    WS -->|1 Empresa| CLI[/client/dashboard/]
    WS -->|mais de 1| SEL[/workspaces/selecionar/]
    SEL --> ADM & CLI
    LOGIN2 --> CLI
    ADM -->|Empresa → Pesquisas e parecer → Abrir painel NR-1| NR1[/nr1/visao-geral/]
    ADM -->|NR-1| NR1I[/nr1/]
    NR1I -->|empresa lembrada ou só uma| NR1
    NR1I -->|várias empresas, nenhuma em foco| NR1E[/nr1/empresas/]
    NR1E --> NR1
    ADM -->|navegação do painel NR-1 ou URL| NR1O[/nr1/oportunidades/]
    CLI -->|Voz do Time → Pesquisas NR1| NR1
    LINK[Link da campanha] --> JOR[/nr1/jornada/token/]
    LINK2[Link /pesquisa/token] --> SURV[Questionário]
```

### 4.2 Sidebar do Admin (`AdminLayout`)

A sidebar só mostra o que o usuário pode abrir. Um grupo aparece se houver ao menos um item visível. O título da barra superior é «Administração».

| Grupo / item | Destino | Condição de exibição |
|--------------|---------|----------------------|
| **Home** | `admin.dashboard` | `dashboard` |
| **Comercial** (grupo) | — | algum item abaixo |
| ↳ Tabela de valores | `admin.comercial.settings.edit?tab=produtos` (abas Produtos, PDF, Empresa, Contratos e Vendedores; os modelos de contrato ficam na aba «Contratos») | `comercial_valores_contratos` |
| ↳ Assinaturas | `admin.plans.index` | **Oculto** (`showAssinaturasMenu = false`), mesmo com `plans` |
| ↳ Gestão | `admin.comercial.propostas.index` | `comercial_propostas` |
| **Clientes** (grupo) | — | algum item abaixo |
| ↳ Leads | `admin.landing-interest.index` | `landing_interest` |
| ↳ Clientes | `admin.companies.index` | `companies` |
| ↳ Avaliações | `admin.client-evaluations.index` | `companies` |
| ↳ Diagnóstico empresarial | `admin.diagnostico-empresarial.index` | `companies_diagnostico` |
| ↳ Contratos fechados | `admin.contratos-fechados.index` | `companies_contratos_fechados` |
| **NR-1** | `/nr1` (painel NR-1 no próprio layout do Admin; ativo em qualquer `/nr1/*`) | perfil Talents do painel (`companies:view`, `Nr1Shell::adminMenuUrl`); o perfil só-Comercial não vê; entra pela navegação do painel NR-1 (perfil Comercial) ou pela URL `/nr1/oportunidades` (7.2.5) |
| **Contratação** (grupo) | — | algum item abaixo |
| ↳ Banco de talentos | `admin.solides.curriculos.index` | `solides_banco_talentos` |
| ↳ Acompanhamento | `admin.acompanhamento.index` | `solides_acompanhamento` |
| ↳ Vagas | `admin.contratacao.vagas.index` (ativo em `admin.contratacao.vagas.*`) | `contratacao_vagas` |
| ↳ Candidatos | `admin.contratacao.candidatos.index` (ativo em `admin.contratacao.candidatos.*`) | `contratacao_candidatos` |
| ↳ Pós-contratação | `admin.contratacao.pos.index` (ativo em `admin.contratacao.pos.*`) | `contratacao_pos` |
| ↳ Entrevistas IA | `admin.entrevistas.index` | `entrevistas_ia` |
| ↳ Roteiros | `admin.entrevistas.roteiros.index` | `entrevistas_roteiros` |
| **Reuniões** | `admin.reunioes.index` | **Oculto** (`showReunioes = false`) |
| **Feedbacks** | `admin.feedbacks.index` | `feedbacks` |
| **Voz do Time** (grupo) | — | algum item abaixo |
| ↳ Pesquisas | `admin.survey-templates.index` | `survey_templates` ou `desligamento` |
| ↳ Mapa de Propósito | `admin.mapa-proposito.index` | `companies` |
| ↳ Canal de denúncias | `admin.complaints.index` | `denuncias` |
| ↳ Sugestões e dúvidas | `admin.suggestions.index` | `sugestoes` |
| **Calendário** | `admin.strategic-calendar.index` | `strategic_calendar` |
| **Tarefas** | `admin.tarefas.quadros.index` | `tarefas` |
| **Financeiro** (grupo) | — | algum `financeiro_*` |
| ↳ Resumo · Vendas · Comissões · Contas bancárias · Contas a pagar · Contas a receber · Formas de pagamento | `admin.financeiro.*` | módulo correspondente |
| **Configuração** (grupo) | — | algum item abaixo |
| ↳ Geral | `admin.settings.edit` | `settings` |
| ↳ Equipe | `admin.users.index` | `equipe` |
| ↳ Empresa Talents | `admin.empresa-talents.edit` | `empresa_talents` |
| ↳ Processos | `admin.comercial.processos.index` | `comercial_processos` |
| ↳ Certificados | link externo | sempre |
| ↳ Sair | `logout` | sempre |

Telas do admin **sem item na sidebar** (acesso por outra tela ou por URL): Gestão de ponto (`/admin/ponto`, a partir da empresa), Destaques do mês (`/admin/destaques-mes`), Regulamento interno e Colaboradores (a partir da empresa), Férias (`/admin/ferias`), Desligamento (`/admin/desligamento`, a partir de Voz do Time → Pesquisas), Direcionamento Estratégico (`/admin/metodologia`, `/admin/methodology-templates`), Soluções NR-1 (`/admin/solucoes-nr1`), Avisos às empresas (`/admin/avisos`), Notícias (drawer), Profiler (`/admin/em-breve/profiler`).

### 4.3 Sidebar do Portal da empresa (`ClientLayout`)

Título da barra: nome da marca do portal ou «Área do cliente». Logo e cor vêm do portal (2.5).

| Item | Destino | Condição |
|------|---------|----------|
| Painel | `client.dashboard` | sempre |
| **Voz do Time** (seção) | — | `pesquisas` ou `denuncias` ou `sugestoes` ou `desligamento` (view) |
| ↳ Visão geral | `client.voz-do-time.index` | idem |
| ↳ Pesquisas NR1 | `/nr1` (painel NR-1 dentro do portal; ativo em qualquer `/nr1/*`) | `pesquisas:view` |
| ↳ Mapa de Propósito | `/client/mapa-proposito` | `pesquisas:view` |
| ↳ Denúncias | `client.complaints.index` | `denuncias:view` |
| ↳ Sugestões e dúvidas | `client.suggestions.index` | `sugestoes:view` |
| ↳ Desligamento | `client.desligamento.index` | `desligamento:view` |
| Acompanhamento | `client.acompanhamento.index` | `acompanhamento:view` (com contador de processos ativos para `company_admin`) |
| Direcionamento Estratégico | `client.metodologia.index` | `metodologia:view` — ver divergência 20.4 |
| Feedbacks internos | `client.feedbacks.index` | `feedbacks:view` |
| Férias | `client.ferias.index` | `ferias:view` |
| Calendário estratégico | `client.strategic-calendar.index` | `calendario_estrategico:view` |
| Tarefas | `client.tarefas.index` | `tarefas:view` |
| Setores | `client.departments.index` (nome obrigatório e sem repetir na empresa; remover só sem respostas ou registros vinculados, senão desativa: `departments.is_active`, `App\Support\Companies\CompanyDepartments`; a pesquisa pública só oferece setores ativos) | `departamentos_cargos:view` |
| Cargos | `client.positions.index` | `departamentos_cargos:view` |
| RHID / Ponto | `client.rhid.compliance.index` | `rhid:view` |
| Avaliações | `client.avaliacoes.index` | `company_admin` |
| Usuários | `client.usuarios.index` | `company_admin` |
| Sair / cartão do usuário | `logout` / `profile.edit` | sempre |

No Painel, o cartão «Frase do dia» aparece acima do conteúdo (`DailyQuoteCard`).

### 4.4 Sub-navegação do Painel NR-1 (`Nr1Frame` + `Nr1SubNav`)

O painel NR-1 não tem layout próprio: abre dentro do layout padrão do perfil (sidebar principal do Talents ou do portal, com a marca da empresa) e, na área de conteúdo, fica `[sidebar principal] | [sub-navegação do NR-1] | [cabeçalho e conteúdo do NR-1]`. A sub-navegação é uma trilha vertical integrada ao conteúdo (sem cartão nem sombra): título «Inteligência organizacional», um filete fino ligando as etapas, ícone de cada seção num quadrado pastel (acentos dos cartões do painel: lilás, verde, dourado, coral) e o item ativo com barra de 3 px à esquerda na cor da marca (`primary`, que segue o tema da empresa) e tinta suave de fundo (`aria-current`, landmark «Navegação do NR-1»; a sidebar principal é «Menu principal»). Selos só com o estado que já vem no cabeçalho: Publicado / Em revisão / Em edição em Documentos (V11) ou em Parecer e publicação (modelo anterior); Ativa / Encerrada em Campanha NR-1 quando a campanha não exige publicação. Em telas abaixo de `xl` vira uma barra de abas horizontal rolável acima do cabeçalho, com o mesmo ícone pastel e barra inferior no ativo (a aba ativa rola para a vista). **Troca de campanha no cabeçalho:** mantém a seção atual; se ela não existir para a nova campanha (ex.: Parecer e publicação indo para uma V11), cai em Visão geral; o conteúdo volta ao topo. A URL direta `/nr1/parecer` de uma campanha V11 continua levando a Documentos. Os itens vêm só do servidor (`shell.menu`, montado por `Nr1Shell::SECTIONS`/`MATRIX`/`allows()`), então uma seção nova entra sem mexer no layout. Cada item troca só o conteúdo (navegação Inertia; a moldura não recarrega). O Talents vê ainda «Trocar empresa» (`/nr1/empresas`). Na impressão, as duas sidebars, a barra de topo e as abas não aparecem (regra `:has(.nr1-shell)`, só nas páginas do NR-1). O layout padrão tem o link «Pular para o conteúdo», oculto até receber foco.

**Impressão.** O «Imprimir ↓» do cabeçalho (Visão geral, Resultados, Plano de ação e Parecer), os «Imprimir panorama ↓» e «Imprimir resultados ↓» e a página `/client/surveys/{s}/painel-psicossocial/imprimir` usam a impressão do navegador sem o cabeçalho e o rodapé dele (data, título e URL): a página impressa não tem margem (`@page { margin: 0 }`, colocado pelo `Nr1Frame` só enquanto o painel está na tela, para não afetar a impressão das outras telas) e as margens (14 × 12 × 16 mm) ficam no conteúdo, repetidas em cada página. Barra de carregamento e avisos não saem na impressão. As seções recolhidas (ex.: Plano de ação do Parecer) saem abertas e voltam ao estado anterior depois; botões de ação (Gerar parecer com IA, Atualizar medidas, Abrir inventário, Imprimir do Inventário, Salvar e publicar, Zona de perigo) não saem; o card do Inventário não se parte entre páginas. Sem o rodapé do navegador não há numeração de página nessa impressão; os documentos numerados são os PDFs do servidor. Os PDFs gerados no servidor (documentos da rodada, Inventário, relatórios do legado, questionário) são do dompdf e não têm cabeçalho nem rodapé do navegador.

| Ordem | Seção | Rota | Ícone |
|-------|-------|------|-------|
| 1 | Visão geral | `/nr1/visao-geral` (questões, dimensões e participação no topo) | ◫ |
| 2 | Resultados | `/nr1/resultados` | ▥ |
| 3 | Parecer | `/nr1/parecer` (V11 e modelo anterior; `/nr1/documentos` redireciona para cá) | ✎ |
| 4 | Plano de ação | `/nr1/plano-de-acao` | ☷ |
| — | Soluções Talents | título e os três serviços no fim da Visão geral (só Talents, `/nr1/visao-geral#solucoes-talents`); serviços do catálogo, recomendações e pedidos no bloco «Serviços que a empresa pode contratar» do Plano de ação (`/nr1/plano-de-acao#servicos-contrataveis`); `/nr1/solucoes` redireciona (Talents para a Visão geral, demais para o Plano de ação) | — |
| 5 | Minha jornada | `/nr1/jornada/{token}/minha-jornada` (só o colaborador, depois de Campanha NR-1) | ♡ |
| 6 | Oportunidades | `/nr1/oportunidades` | ↗ |
| — | Campanha NR-1 | `/nr1/campanha` (fora do menu gerencial; colaborador mantém no link da jornada) | ▶ |

Ícones: os da sub-navegação são Heroicons do sistema por seção; o glifo da tabela é a reserva para uma seção sem ícone mapeado. Cada item tem uma cor própria (fundo pastel e ícone, contraste AA, sem repetir): Visão geral lilás, Resultados dourado, Parecer azul, Plano de ação coral, Campanha NR-1 verde, Minha jornada cinza, Oportunidades verde-água; o estado ativo (barra roxa e fundo claro) é o mesmo para todos. Ordem fixa nos dois modelos e em todos os perfis: Visão geral → Resultados → Parecer → Plano de ação → demais itens. Cabeçalho (inalterado, dentro do conteúdo): «← Voltar à empresa» (Talents com empresa em foco → página da empresa; Empresa → Painel) ou «← Voltar ao Talents» (Comercial), monograma/logo da empresa, «NR-1 · PESQUISA PSICOSSOCIAL», nome da empresa, linha de contexto (respostas · campanha) e seletor de campanha quando há mais de uma. Não há seletor de empresa no cabeçalho: a empresa vem da entrada (`?empresa=&campanha=` nos links do menu, lembrada na sessão). «Trocar empresa» (`/nr1/empresas`) limpa o foco da sessão para a próxima escolha não devolver à empresa anterior.

### 4.5 Superfícies públicas (sem login)

| Rota | Fluxo |
|------|-------|
| `/pesquisa/{token}` → `/pesquisa/{token}/obrigado` | Questionário NR-1 |
| `/nr1/jornada/{token}/{campanha|minha-jornada}` | Jornada do colaborador no painel NR-1 |
| `/denuncia/{token}` → `/obrigado/{protocolo}`; `/acompanhar`; `/p/{protocolo}` | Canal de denúncias |
| `/sugestoes/{token}` → `/obrigado` | Canal de sugestões e dúvidas |
| `/desligamento/responder/{token}` → `/obrigado` | Pesquisa de desligamento |
| `/mapa-proposito/{token}` → `/obrigado` | Mapa de Propósito |
| `/avaliacao/{uuid}` → `/obrigado` | Avaliação de cliente (NPS) |
| `/feedback/assinar/{token}` | Assinatura de feedback |
| `/satisfacao/{token}` → `/obrigado` | Pesquisa de satisfação (Direcionamento Estratégico) |
| `/colaboradores/{token}` | Link dos colaboradores: vídeo do colaborador e, em seguida, a pesquisa NR-1 da campanha ativa (`/pesquisa/{token}`); sem campanha aberta, aviso (7.14) |
| `/boas-vindas/{token}` | Jornada do empresário pelo link da empresa: vídeo → 7 perguntas (uma conclusão por empresa e mês) → pesquisa NR-1 da campanha ativa (7.14) |

### 4.6 Padrões de interface comuns

| Padrão | Onde | Comportamento |
|--------|------|---------------|
| `FormPageHeader` | formulários e detalhes | título, voltar e ações principais |
| `PaginationBar` / `TableEmptyRow` / `ListEmptyState` | listas | paginação no servidor e estado vazio explícito |
| `CompanySearchSelect` | telas do admin que precisam de empresa | busca de empresa com digitação |
| Seletor de empresa da sessão | Feedbacks, Férias, Desligamento, Denúncias, Sugestões no admin | `POST …/company` grava a empresa escolhida; as rotas com `Ensure*CompanySelected` exigem essa escolha |
| `FullScreenOverlay` | modais longos (lead, conta, pagamento) | sobreposição de tela inteira |
| `MoneyInput` | valores | digitação em reais; o back-end grava centavos |
| `InfoTooltip` | campos com regra | explicação curta no ponto de uso |
| Sino de avisos | topo do admin e do cliente | contador de não lidos, lista recente, marcar lido, excluir |
| Drawer de notícias | topo | feed por categoria |
| Toasts | ações | confirmação ou erro; no painel NR-1, `ToastHost` |
| `prefers-reduced-motion` | animações (Home, landing, painel NR-1) | desliga transições |

### 4.7 Jornadas ponta a ponta

As jornadas abaixo atravessam módulos. Cada passo indica a tela e o efeito no sistema; as regras detalhadas estão nos capítulos citados.

#### 4.7.1 Do lead ao recebimento e à comissão

```mermaid
sequenceDiagram
    participant V as Visitante
    participant L as Landing
    participant C as Comercial (Talents)
    participant F as Financeiro (Talents)
    participant Z as ZapSign
    V->>L: preenche formulário de interesse
    L->>C: lead + aviso «novo lead» + e-mail
    C->>C: qualifica o lead (Leads)
    C->>C: cria proposta com produtos do catálogo (Gestão)
    C->>V: envia PDF da proposta
    C->>C: marca proposta como fechada
    C-->>C: cria Acompanhamento (se CNPJ = empresa cadastrada)
    C->>C: gera contrato pelo modelo
    C->>Z: envia contrato para assinatura
    C->>F: converte proposta em venda (parcelas + comissões)
    F->>F: recebe parcelas em Contas a receber (conta bancária e data)
    F->>F: paga comissão até o valor liberável (gera conta a pagar baixada)
```

| Passo | Tela | Efeito |
|-------|------|--------|
| 1 | `/` ou páginas de serviço | `landing_interest_submissions`, aviso `lead_received`, `LandingInterestMail` |
| 2 | Clientes → Leads | qualificação, responsável, notas |
| 3 | Comercial → Gestão → nova proposta | `commercial_proposals` + linhas de produto; aviso `proposal_created` |
| 4 | Gestão → PDF | PDF com validade e seções escolhidas |
| 5 | Gestão → status Fechada | aviso `proposal_won`; `hiring_processes` em Engenharia de Cargo quando aplicável |
| 6 | Gestão → Gerar contrato → ZapSign | `commercial_contracts`; documento na ZapSign |
| 7 | Gestão → Converter em venda | `commercial_sales`, `commercial_sale_installments`, `commercial_commissions`; aviso `sale_created` |
| 8 | Financeiro → Contas a receber | baixa da parcela com conta e data; aviso `installment_paid`; teto e liberável da comissão recalculados |
| 9 | Financeiro → Comissões | `commercial_commission_payments` + conta a pagar baixada (com adiantamento, se houver); aviso `commission_paid`; devolução pendente (`commercial_commission_refunds`) e aviso `commission_refund_due` quando o teto cai abaixo do pago ou na cobrança manual |
| 10 | (diário) | parcela vencida gera aviso `installment_overdue` |

#### 4.7.2 Implantação de uma empresa cliente

| Passo | Ator | Tela | Efeito |
|-------|------|------|--------|
| 1 | Talents | Clientes → Clientes → Nova empresa | empresa, assinatura do plano, primeiro `company_admin`, convite por e-mail |
| 2 | Talents | Editar empresa | modos de acesso por módulo, portal de entrada (portal ativo e slug; marca por cliente desativada) |
| 3 | Talents | Detalhe → Mapeamentos disponíveis | libera templates NR-1 para a empresa |
| 4 | Talents | Detalhe → Gestão de ponto | credenciais RHID (se contratado) |
| 5 | RH da empresa | link do convite → definir senha | `password_set_at`; entra em `/client/dashboard` (ou pelo `/entrar/{slug}`) |
| 6 | RH da empresa | Setores, Cargos | estrutura usada nas pesquisas e canais |
| 7 | RH da empresa | Usuários | cria usuários com permissões por módulo |
| 8 | RH da empresa | Painel / Voz do Time | copia os links públicos de denúncias e sugestões para divulgar ao time |
| 9 | Talents | Tarefas → Ativar processo para empresa | quadro compartilhado de implantação |
| 10 | Talents | Calendário | itens do público da empresa (rituais, campanhas do mês) |

#### 4.7.3 Campanha NR-1 V11

```mermaid
sequenceDiagram
    participant T as Talents
    participant E as Empresa (RH)
    participant P as Colaborador
    T->>E: libera o mapeamento V11
    E->>E: cria a campanha (/client/surveys/create)
    T->>T: elegíveis, links por público, treinamentos
    E->>P: divulga link/QR do público (Time ou Líderes)
    P->>P: Minha jornada: orientação e treinamentos liberados
    P->>T: responde 39 itens (anônimo)
    T->>T: Resultados + Revisão interna + Mia
    T->>T: Plano de ação sugerido (responsável e prazo sugeridos)
    T->>T: Documentos: iniciar rodada e gerar
    T->>E: publica a rodada
    E->>E: vê Visão geral, Resultados, Plano e Documentos
    E->>E: confirma medidas, executa, registra evidências e eficácia
    E->>T: registra ciência e integração ao PGR
    E->>T: solicita conversa em «Serviços que a empresa pode contratar» (Plano de ação)
```

#### 4.7.4 Denúncia

| Passo | Ator | Tela | Efeito |
|-------|------|------|--------|
| 1 | Colaborador | `/denuncia/{token}` | registra, anônima ou identificada; protocolo `DEN-AAAA-NNNNN` |
| 2 | Sistema | — | mensagem de sistema, auditoria, aviso `complaint_created` à empresa |
| 3 | RH da empresa (ou Talents com a empresa selecionada) | Denúncias → detalhe | lê (auditado), muda status, responde |
| 4 | Sistema | — | e-mail ao denunciante identificado; aviso `complaint_updated` |
| 5 | Colaborador | `/denuncia/{token}/acompanhar` → protocolo | lê respostas e responde |

#### 4.7.5 Feedback com assinatura

| Passo | Ator | Tela | Efeito |
|-------|------|------|--------|
| 1 | RH ou líder | Feedbacks → Novo feedback | sessão criada Em andamento, com colaborador, líder, modelo e data |
| 2 | Líder | Editar sessão | respostas por seção e perguntas extras (sessões concluídas ou canceladas não editam) |
| 3 | Líder | «Enviar para assinatura» | duas assinaturas com token e e-mail; status Aguardando assinaturas; aviso `feedback_awaiting_signature` |
| 4 | Colaborador e líder | `/feedback/assinar/{token}` | assinatura desenhada e declaração |
| 5 | Sistema | — | sessão Concluída; aviso `feedback_completed`; PDF disponível |

#### 4.7.6 Contratação de talentos

| Passo | Ator | Tela | Efeito |
|-------|------|------|--------|
| 1 | Comercial | proposta de Contratação de Talentos fechada | processo criado em Engenharia de Cargo |
| 2 | Talents | Contratação → Acompanhamento | avança etapas (anúncio, currículos, análise comportamental, entrevistas, visita, contratação), com notas e nº de candidatos |
| 3 | Talents | Contratação → Vagas | cria vagas dentro do processo (fora da fase Contratação), cada uma com etapas próprias; inclui candidatos já cadastrados ou por cadastro rápido e os move entre as etapas, com histórico e anotações |
| 4 | Talents | Banco de talentos / Candidatos | consulta candidatos da Sólides e os cadastra no Talents (7.4.6) |
| 5 | Talents | Entrevistas | entrevista vinculada ao candidato e à vaga (áudio, texto ou Plaud), sugestões da IA revisadas por pessoa, relatório PDF/DOCX |
| 6 | Talents | Avaliação da candidatura | perfil de sucesso, case, critérios com evidência e decisão humana; dossiê aprovado (`validate`) e enviado ao contato da empresa por e-mail |
| 7 | Talents → Empresa | «Comunicar etapa» no quadro da vaga | atualização de etapa ao contato elegível (sem dado de candidato), por e-mail ou texto para copiar |
| 8 | Talents | «Registrar admissão» (candidatura em Contratado) | colaborador na empresa (deduplicado por e-mail), cargo e gestor; com a data de admissão confirmada, nascem os marcos D15, D30, D60 e D90 |
| 9 | Talents | Contratação → Pós-contratação | «Enviar acompanhamento» em cada marco ao colaborador, ao gestor ou a ambos (e-mail ou copiar link e mensagem); pausa, desligamento e readmissão |
| 10 | Colaborador / gestor | `/pos-contratacao/{token}` | responde de 1 a 5 estrelas, comenta e pode pedir apoio; com o D90 concluído, o acompanhamento do ciclo fica concluído |
| 11 | Empresa | Acompanhamento (portal) | acompanha só a fase macro do processo e comenta; nunca vê vagas, candidatos, dossiê, histórico nem respostas do pós-contratação |

#### 4.7.7 Desligamento

| Passo | Ator | Tela | Efeito |
|-------|------|------|--------|
| 1 | RH (ou Talents) | Desligamento → novo registro | entrevista em Rascunho |
| 2a | RH | formulário presencial | preenche o roteiro de 10 seções |
| 2b | RH | «Link para o colaborador» | gera link; colaborador responde em `/desligamento/responder/{token}` |
| 3 | RH | detalhe | revisa, conclui, baixa PDF; pode revogar o link |


---

## 5. Glossário de domínio

| Termo | Definição no sistema |
|-------|----------------------|
| Campanha NR-1 | Um registro `surveys`: aplicação de um instrumento a uma empresa, com período, status e links |
| Instrumento | Template de pesquisa versionado (`survey_templates` + `survey_instrument_versions`) |
| Método | Regra de cálculo da campanha (`survey_method_versions`): `production_v1` ou `talents39_v1` |
| V11 / modelo novo | Campanha com método `talents39_v1` (39 itens, 7 dimensões, fluxo de revisão) |
| Modelo anterior / legado | Campanha com `production_v1` ou sem método (COPSOQ, Laudo) |
| Dimensão | Seção do instrumento; na V11 são 7 |
| Faixa | Nível calculado (`green`, `yellow`, `red`) com rótulo por método (8.4) |
| Grupo mínimo | Menor número de respondentes para exibir um recorte; piso 5 na V11 |
| Outros Setores | Agregado dos setores abaixo do grupo mínimo, recalculado com as respostas originais |
| Publicação | Ato da Talents que libera resultados e documentos à empresa |
| Rodada de revisão | Ciclo de documentos V11 (Em edição → … → Publicado) |
| PASSEG | Organização aprovadora (SST) que revisava os documentos da V11; a revisão externa foi removida do sistema em 04/12/2026 |
| Laudo | Fluxo do modelo anterior: Diagnóstico → Parecer → Publicar |
| Medida | Item do plano de ação psicossocial (`psychosocial_measures`) |
| Mia | Assistente de IA do sistema (OpenAI ou Anthropic) |
| Proposta | Registro comercial (`commercial_proposals`) com produtos do catálogo |
| Venda | Registro financeiro (`commercial_sales`) com parcelas |
| Comissão | Valor devido ao vendedor (`commercial_commissions`), proporcional ao recebido |
| Workspace | Contexto de acesso do usuário (Talents ou Empresa; o tipo Revisão externa ficou obsoleto em 04/12/2026) |
| Aviso | Notificação interna do sino (`company_notices`) |
| Espelho | Relatório de ponto do RHID em PDF, importado e analisado |
| Acompanhamento | Processo de contratação em kanban de 8 etapas |


---

## 6. Superfície pública: landing e páginas institucionais

### 6.1 Objetivo

Apresentar a consultoria, gerar leads qualificados e dar acesso ao login. A home (`/`) é uma página estática em Blade; as demais são Inertia sem autenticação, com `LandingLayout` e link «Entrar».

### 6.2 Páginas

| Rota | Página | Conteúdo principal |
|------|--------|--------------------|
| `/` | view `landing.home` (Blade, fora do Inertia) | HTML do protótipo aprovado (sem alterar texto, CSS ou JS; assets em `/landing/`, links «Entrar» e política de privacidade relativos, título sem a sobra «(Copy)» e a tag GA4 incluída antes do `</head>`), com CSS e JS próprios: botão «Entrar» no menu do topo, antes de «Fale conosco» (contorno branco no desktop, largura total no menu mobile; leva a `/login`, que manda quem já está logado ao painel), vídeo da CEO com «Ouvir a Suzane» (liga/desliga o som), logos de clientes rolando, menu mobile, calculadora e formulário que abre o WhatsApp. Assets em `public/landing/` (`video-ceo.webm`, `video-ceo.mp4`, `video-ceo-poster.jpg`, `logos/*.webp`). Visita Inertia a `/` recebe `Inertia::location` (navegação completa); links para a home vindos de páginas Inertia usam `<a href>`. A fonte do protótipo fica em `_prototipo/` (fora do Git) |
| `/para-empresas` | `ParaEmpresas` | Metamorfose Empresarial™, pilares, benefícios, apoio à NR-1 |
| `/para-pessoas` | `ParaPessoas` | Metamorfose Pessoal™, pilares e benefícios |
| `/nossos-clientes` | `NossosClientes` | Empresas atendidas e cases |
| `/sobre` | `Sobre` | Consultoria, valores e metodologias próprias |
| `/contato` | `Contato` | Canais de contato e formulário (`ContactForm`) |
| `/nr-1` | `Nr1` | Metodologia NR-1: governança, campanha, anonimato, indicadores, relatórios e parecer técnico |
| `/diagnostico-comportamental` | `DiagnosticoComportamental` | Benefícios, resultados e formulário de interesse |
| `/contratacao-de-talentos` | `ContratacaoTalentos` | Processo personalizado, benefícios e formulário |
| `/direcionamento-estrategico` | `DirecionamentoEstrategico` | Decisões priorizadas, alinhamento e formulário |
| `/politica-de-privacidade` | `PoliticaPrivacidade` | Política de privacidade (LGPD); texto provisório marcado com TODO até a versão definitiva |
| `/sitemap.xml` | `SitemapController` | As 11 URLs públicas acima (lista `App\Support\Landing\PublicPages`) com `lastmod` (data da última alteração do arquivo da página: a view da home ou o componente Inertia), `changefreq` e `priority` |
| `/robots.txt`, `/llms.txt` | arquivos em `public/` | `robots.txt` aponta para `https://talentsgestao.com/sitemap.xml`; `llms.txt` resume a Talents, os serviços e os links das páginas públicas para assistentes de IA |

As páginas públicas Inertia são registradas por `PublicPages::render()` (a home, por `PublicPages::home()`), que envia `canLogin`, `canRegister` e `seo` (`siteUrl` e `canonical`, absolutos a partir do `APP_URL`). O rodapé de todas elas traz o link da política de privacidade e a linha do CNPJ (`COMPANY_CNPJ` em `Components/Landing/seo.js`; vazia, a linha não aparece).

### 6.3 Formulário de interesse (lead)

| Item | Regra |
|------|-------|
| Endpoint | `POST /interesse` (`landing.interest`) |
| Limite | 5 envios por minuto por IP (`throttle:public-landing-interest`) |
| Campos | nome (obrigatório, 255), e-mail (obrigatório), telefone (40), empresa (255), mensagem (5.000), origem (obrigatória) |
| Origem (`LandingInterestSource`) | Site, Telefone, WhatsApp, Indicação, Evento, Outro (campo `LandingInterestSourceField`) |
| Efeitos | Cria `landing_interest_submissions` (ação `CreateLandingInterestSubmission`), publica aviso interno «novo lead» (`PublishLeadNotice`) e envia `LandingInterestMail` aos destinatários de `config('landing.interest_recipients')`; lista vazia ou falha de envio ficam registradas em `mail_error` do lead, sem bloquear o envio do formulário |
| Destino na operação | Admin → Clientes → Leads (7.3.1) |

### 6.4 Requisitos não funcionais da landing

- Home: animações, vídeo e interações são as do protótipo (CSS e JS inline); fontes do Google Fonts e links para `wa.me`. Não há CSP que bloqueie scripts inline ou essas origens (só `X-Frame-Options` no nginx).
- PWA (`vite-plugin-pwa`) com ícones e manifesto.
- SEO: `sitemap.xml` com as páginas públicas; a home traz o próprio `<head>` do protótipo; nas demais, `<head>` pelo `SeoHead` (título, descrição, canônica, Open Graph, Twitter e JSON-LD: trilha e serviço nas páginas de serviço).
- SSR do Inertia só nas páginas de `PublicPages`: o HTML do servidor já traz H1, conteúdo e `<head>` completos para buscadores e bots sem JavaScript. O gateway `PublicPagesSsrGateway` envia ao processo Node (`resources/js/ssr.js`, bundle em `bootstrap/ssr/ssr.js`, `php artisan inertia:start-ssr`, porta 13714, endereço em `INERTIA_SSR_URL`) só esses componentes, com a lista de rotas do Ziggy fora do `data-page`. Área logada, Node fora do ar ou bundle ausente: a página sai renderizada no navegador, como antes. Componentes das páginas públicas não acessam `window`/`document` no setup; na hidratação, o primeiro render repete o do servidor (`utils/ssr.js`), e a Hero mede o leiaute e liga o WebGL no `onMounted`.
- Google Analytics 4 só nas páginas públicas e só com `GA_MEASUREMENT_ID` (`services.google_analytics.measurement_id`), pelo partial `partials/ga4`: nas páginas Inertia, um `page_view` por navegação (app.js); na home estática, o próprio `gtag('config')` envia o `page_view`.

---

## 7. Admin Talents (`/admin`)

Todas as rotas do capítulo exigem login, workspace Talents e `super_admin` ativo. A permissão citada em cada módulo é a do middleware `admin.can`.

### 7.1 Home — Painel operacional (`/admin/dashboard`)

**Acesso:** `dashboard` (sempre concedido a `super_admin` ativo). **Página:** `Admin/Dashboard`. **Dados:** `AdminHomeDashboardBuilder`.

#### Estrutura da tela

| Bloco | Conteúdo |
|-------|----------|
| Cabeçalho «Painel operacional» | Saudação, Frase do dia (`AdminQuoteBanner`, cartas ativas da tabela `daily_quotes`, editáveis pelo Owner em Configuração → Frases do dia), CTAs para tarefas ADM abertas e **Pendências** (`alertsCount`) |
| Abas | «Operação de hoje», «Indicadores», «Leitura do mês» |
| Cartões do topo | **Financeiro** (com links para Contas a pagar e Contas a receber), **Tarefas · hoje**, **Calendário · hoje**. «Tarefas · hoje» (quadros Admin, data de hoje em America/Sao_Paulo, até 6 cartões): cartões abertos (não arquivados, não concluídos) com vencimento hoje ou atrasado em que o usuário é membro ou criador, e etapas de checklist não concluídas com vencimento hoje ou atrasado em que ele é o responsável ou membro do cartão. Cada cartão aparece uma vez, com as etapas do dia abaixo; o clique abre o cartão no quadro (`/admin/tarefas/quadros/{board}?cartao={id}`). Sem vencimento não entra |
| Indicadores (grade de 3 colunas) | Clientes ativos, Novos clientes (mês), MRR (mensal), Faturamento (mês), Contratações abertas, Tempo médio de contratação, Direcionamento ativo |
| Gráficos | Leads por origem no mês (`LeadsSourceDonut`), Funil comercial (`DashboardSalesFunnel`), Meta mensal (`MonthlyGoalGauge`) |
| Filtro do funil | Toggle «Neste mês / Total» e ícone de calendário «Filtrar por período» (data inicial e final, inclusive; final ≥ inicial). Com período aplicado, o funil conta leads e propostas criados no intervalo (mesmas contagens independentes), o toggle fica sem seleção e o subtítulo mostra as datas; «Limpar» ou clicar no toggle remove o período. Backend: `GET /admin/dashboard?data_inicio=aaaa-mm-dd&data_fim=aaaa-mm-dd` acrescenta `funnelRange`, `funnelLostRange` e `funnelRangePeriod`; sem os parâmetros o payload não muda |
| Estados vazios | Ilustrados (`HomeEmptyState`), nunca zeros falsos |

#### Regras

1. Números vêm do banco: parcelas, contas a pagar, leads, propostas, empresas, vendas e itens de calendário.
2. São heurísticas (não métricas contábeis): taxa de conversão, funil simplificado, fluxo previsto, tempo médio de contratação, hora do evento lida da descrição e «negociação» = propostas abertas.
3. **Meta mensal** editável na própria Home (`PATCH /admin/dashboard/meta-mensal`, campo `goal_reais`, ≥ 0), gravada em `admin_dashboard_settings.monthly_revenue_goal_cents`; sem valor, usa `TALENTS_DASHBOARD_MONTHLY_GOAL_CENTS` (padrão R$ 20.000).
4. Zero na tela significa ausência de dados ou filtro, nunca placeholder.
5. O layout dos cartões é configurável pelo usuário (`useAdminDashboardLayout`).
6. Contagem animada (`CountUp`) respeita `prefers-reduced-motion`.

### 7.2 Comercial

#### 7.2.1 Gestão de propostas (`/admin/comercial/propostas`)

**Acesso:** `comercial_propostas`. **Páginas:** `Admin/Commercial/Proposals/Index` (lista e kanban) e `Proposals/Form` (criação e edição). `GET /admin/comercial` leva à mesma gestão (dashboard legado).

**Visões da lista**

| Visão | Comportamento |
|-------|---------------|
| Kanban (`ProposalsKanbanBoard`) | Colunas: Leads, Abertas, Fechadas, Perdidas; até 100 cartões por coluna; proposta parada há 30 dias é destacada |
| Lista | Abas Todas / Abertas / Fechadas / Perdidas, com paginação |
| Métricas (`ProposalBoardMetrics`) | KPIs compactos acima do quadro |
| Filtros | Busca (texto e código `PROP-…`), vendedor, status, situação de venda (com/sem venda), período de criação |
| Expirando (`ExpiringProposalsModal`) | Propostas que vencem em até 3 dias (até 50 no modal) |

**Status da proposta** (`commercial_proposals.list_status`): `open` (Aberta), `closed` (Fechada), `ended` (Perdida). Registros antigos sem `list_status` derivam o status de `is_closed` e da venda. Filtros legados (`em_negociacao`, `em_andamento`, `aprovadas`, `encerradas`) continuam aceitos para não quebrar links.

**Formulário da proposta (seções)**

| Seção | Campos e regras |
|-------|-----------------|
| Dados do cliente | Nome do cliente (obrigatório), CNPJ, contato, número de funcionários (obrigatório, inteiro) |
| Produtos | Linhas do catálogo (`catalog_products.*`): habilitar, modalidade, salário, modo de taxa, unidades, valor customizado, ajuste, desconto (% ou valor) e observação por produto |
| Tipo de serviço | Público atendido, palestra (data do evento), permanência mínima |
| Seções opcionais no PDF | Liga/desliga blocos do PDF (`pdf_optional_sections.*`) |
| Descrições no PDF | Textos por produto (padrão vem das configurações) |
| Palestra — dados do evento | Dados que alimentam o contrato |
| Informações comerciais | Vendedor, forma de pagamento, comissão (%), recorrência (meses e valor mensal), fechada |
| Contratos gerados | Lista de contratos da proposta, PDF e envio ZapSign |
| Resumo | Total calculado em tempo real (`POST …/propostas/preview`) |

**Fluxos**

1. **Criar proposta:** preenche cliente e produtos; o preview recalcula o total a cada mudança; ao salvar, grava a proposta e o snapshot de comissão do vendedor; publica aviso «nova proposta».
2. **Marcar contato:** `PATCH …/contacted` registra que o cliente foi contatado.
3. **Notas:** `PATCH …/notes` (até 2.000 caracteres).
4. **Mudar status:** `PATCH …/status`. Para «Perdida» exige motivo (`ProposalLostReason`: Preço, Timing, Concorrência, Sem retorno, Escopo, Outros) e aceita justificativa (até 5.000).
5. **Fechar proposta:** confirma «Marcar proposta como fechada?»; publica aviso «proposta fechada» e cria o **Acompanhamento de contratação** na etapa Engenharia de Cargo quando o CNPJ da proposta corresponde a uma empresa cadastrada (`CreateHiringProcessFromClosedProposal`). Sem correspondência, não cria processo e mostra aviso.
6. **Reabrir:** `POST …/reabrir`, com confirmação. Não apaga o acompanhamento já criado.
7. **Comissões extras:** `POST …/comissoes-extra` adiciona outro vendedor com comissão na mesma proposta (`ExtraCommissionModal`).
8. **Gerar contrato:** `POST …/contratos` escolhe um modelo e preenche os placeholders (7.2.3).
9. **Converter em venda:** `POST …/converter` (modal «Converter em venda»): forma de pagamento, parcelas e datas; cria `commercial_sales` com parcelas e comissões (`ProposalSaleConversionService::convert`); publica «nova venda». Salvar com impacto no saldo pede confirmação.
10. **PDF da proposta:** `GET …/pdf` (`CommercialProposalPdfService`) com as seções opcionais escolhidas e a validade. **Timbrado** em todas as páginas: moldura roxa, logo Talents centralizado no topo, borboleta decorativa e rodapé com «Conectando Talentos e Transformando Negócios.», contatos, linha «Proposta … — gerada em …» (com «Página X de Y» discreto à direita) e faixa roxa com WhatsApp e e-mail. Conteúdo: capa com número, data, validade, «Proposta Comercial» e «Preparada para [cliente]»; Público Atendido (só com número de colaboradores maior que zero); seções com título roxo; serviços com o valor à direita; bloco «Investimento» (tabela com cabeçalho cinza e card de destaque); condições de pagamento. Blocos e tabelas não se partem entre páginas.
    - **Destaque do preço** (`ProposalPriceDisplay`, só apresentação, nada é gravado), igual no resumo do topo, nos serviços, no bloco Investimento, nas condições de pagamento e no resumo lateral do formulário: **recorrente** destaca «R$ X /mês» e «durante N meses»; os itens mostram o valor mensal. Sem valor mensal gravado, exibe total ÷ meses. **Parcelada** destaca «Nx de R$ X» (1ª parcela à parte quando o resto da divisão cai nela); como a proposta não guarda parcelas, elas vêm da venda vinculada (não cancelada, pagamento não misto, soma igual ao total). **Demais** destacam o total.
    - **Hierarquia obrigatória (recorrente e parcelada):** a parcela/mensalidade é o maior número do documento (28pt no PDF, `text-3xl` no formulário), em negrito e roxo. O total é só linha de apoio («Investimento total no período: R$ X» / «Investimento total: R$ X»), depois da parcela, com no máximo 40% do tamanho dela (10pt; `text-xs` na tela), peso normal e cinza; nunca em card, faixa colorida, título, cabeçalho ou linha de total da tabela. Coberto por `ProposalPdfPriceHighlightTest`.
11. **Excluir:** com confirmação «Excluir proposta?».

**Regras**

- Validade da proposta = data de criação + dias configurados no PDF (`pdf_validade_dias`, 1–365). Aviso de vencimento com 3 dias de antecedência.
- Comissão: percentual fixo do vendedor (cadastro na Equipe); a proposta guarda o snapshot (`commission_percent`). O registro em `commercial_commissions` só nasce na venda, quando há valor.
- Propostas recorrentes guardam meses e valor mensal; a venda herda a recorrência.
- Totais legados (`svc_*`) só existem em propostas históricas; o cálculo atual vem do catálogo (`CommercialPricingService`).

#### 7.2.2 Tabela de valores e configurações (`/admin/comercial/configuracoes`)

**Acesso:** `comercial_valores_contratos`. **Página:** `Admin/Commercial/Settings`, com abas:

| Aba | Conteúdo |
|-----|----------|
| Produtos | `CommercialProductsManager`: CRUD do catálogo (`commercial_products`) com tipo de precificação e configuração por tipo |
| PDF | Validade (dias), observações, texto de aceite, descrições padrão por produto, condições de pagamento, texto de encerramento |
| Empresa | Dados da Talents como CONTRATADA (nome, CNPJ, endereço, cidade/UF, telefone, e-mail, representação legal, foro, signatário e CPF, termos e prazo padrão) |
| Contratos | `ContractTemplatesManager`: modelos de contrato (7.2.3) e ZapSign (token, URL base, envio automático de e-mail). Acesso por «Tabela de valores» → aba «Contratos»; não há item próprio na sidebar |
| Vendedores | Comissão padrão (%) e lista de vendedores com liga/desliga (`PATCH /admin/comercial/vendedores/{user}`) |

**Tipos de precificação** (`CommercialProductPricingType`):

| Tipo | Rótulo | Uso |
|------|--------|-----|
| `fixed` | Valor fixo | preço único |
| `per_employee` | Por funcionário (valor único) | preço × funcionários |
| `tiered_per_employee` | Por funcionário (faixas) | preço por faixa de funcionários |
| `fixed_modality` | Modalidade (valor fixo por opção) | ex.: online / presencial |
| `salary_times_employees` | Salário × funcionários | contratação de talentos |
| `threshold_multiplier` | Base com multiplicador por faixa | base + multiplicador |
| `flexible_rates` | Hora / quantidade / unidade | modos Por hora, Por quantidade, Por unidade |

#### 7.2.3 Contratos e assinatura eletrônica

**Acesso aos modelos:** «Tabela de valores» (grupo Comercial) → aba «Contratos» (`admin.comercial.settings.edit?tab=contratos`, permissão `comercial_valores_contratos`). Não há item «Contrato» na sidebar.

| Item | Regra |
|------|-------|
| Modelos | `commercial_contract_templates`; três modelos canônicos com timbrado oficial (`CanonicalContractTemplates`), sincronizáveis pelo comando `commercial:sync-canonical-contract-templates` |
| Origem do modelo | `source_type` (HTML editado no editor ou DOCX convertido por `DocxToHtmlService`) |
| Editor | `GET …/contract-templates/{template}/editor`; download DOCX em `…/docx` |
| Placeholders | `ContractPlaceholderService`: mesmos dados do PDF da proposta; só serviços contratados aparecem; serviço não contratado vira linha vazia, «Não» ou «—»; valores por extenso (`BrlExtenso`) |
| Geração | `ContractGenerationService` cria `commercial_contracts` com o HTML preenchido; PDF em `GET /admin/comercial/contratos/{contract}/pdf` (`ContractPdfService`) |
| ZapSign | `POST /admin/comercial/contratos/{contract}/zapsign` envia o PDF em base64 (`ZapSignService`); telefone normalizado (`BrazilMobilePhone`); o envio automático de e-mail segue a configuração |
| Sem token ZapSign | O envio falha com mensagem; o contrato continua disponível em PDF |

#### 7.2.4 Assinaturas (planos SaaS) — Oculto no menu

**Acesso:** `plans`. **Rotas:** `/admin/plans` (CRUD). **Páginas:** `Admin/Plans/*`, título «Assinaturas».

| Campo | Regra |
|-------|-------|
| Nome | obrigatório |
| Máx. pesquisas por ano | opcional |
| Módulos | `module_ids` (tabela `modules`, vínculo `module_plan`) |
| Período de visão do calendário | `strategic_calendar_view_period` (2 meses, 3 meses, trimestre, anual) |
| Ativo | sim/não |

Preço mensal e máximo de colaboradores saíram da tela (colunas podem continuar no banco). A empresa recebe o plano via assinatura (`subscriptions`, status `active`). O item de menu está desligado por constante (`showAssinaturasMenu = false`); as rotas funcionam por URL.

#### 7.2.5 Oportunidades NR-1

Sem item na sidebar do Admin. Acesso pela navegação do painel NR-1 (`Nr1Frame`/`Nr1SubNav`, perfil Comercial) ou pela URL `/nr1/oportunidades` (painel NR-1, perfil Comercial ou Talents; permissão `nr1_oportunidades:view`). As rotas antigas `/admin/oportunidades-nr1/*` continuam para as ações (assumir, estado, próxima ação). Ver 8.13.

#### 7.2.6 Processos comerciais (Configuração → Processos)

**Acesso:** `comercial_processos`. **Rotas:** `/admin/comercial/processos` (CRUD, `show`, download). Documentos de processo com título, conteúdo em rich text (`RichTextEditor`) e arquivo anexo; seeds iniciais em `CommercialProcessSeeder`.

### 7.3 Clientes

#### 7.3.1 Leads (`/admin/interessados-landing`)

**Acesso:** `landing_interest`. **Página:** `Admin/LandingInterest/Index` (lista + modal «Novo Lead»).

| Ação | Regra |
|------|-------|
| Listar | Filtros: busca, origem, qualificado, período de criação |
| Incluir manualmente | Mesmos campos do formulário público + responsável (`assigned_to`) |
| Qualificar e anotar | `PATCH`: `is_qualified`, `admin_notes` (até 10.000) |
| Excluir | `DELETE` |
| Orçamentos solicitados (NR-1) | Botão «Orçamentos solicitados» com o contador de pedidos em aberto no cabeçalho, ao lado de «Novo Lead», só para admin Talents com `companies:view` (sem ela, a prop `actionPlanQuotes` nem chega). Abre o **mesmo modal** do Plano de ação do NR-1 (`ActionPlanQuotesDialog`, dados de `App\Support\Nr1ActionPlanQuotes`), com os pedidos de **todas as empresas**, do mais recente ao mais antigo. Clicar na empresa abre os detalhes: empresa (razão social, CNPJ e contato principal, se houver), quem pediu (nome, e-mail, telefone quando há contato da empresa com o mesmo e-mail; nada inventado) e data/hora, campanha (link para o Plano de ação no painel NR-1), medidas do plano (fator + faixa gravada) e a situação editável (mesma rota `admin.companies.surveys.action-plan-quotes.status`, `companies:edit`). Rodapé: «Cancelar» fecha; «Abrir lead» abre o formulário de **Novo Lead** já preenchido (empresa, nome, e-mail e telefone de quem pediu, mensagem «Orçamento das medidas do plano de ação — campanha «[nome]»»), com a origem em branco para o admin escolher; nada é criado até ele salvar. Sem migration e sem mudança na criação de leads |
| Converter em cliente | `POST …/{submission}/converter` (exige também `companies` com criar). Cria a empresa pelo mesmo fluxo do cadastro (`CreateCompanyWithAdmin`): nome = empresa do lead (ou o nome do lead), e-mail de contato = e-mail do lead, primeiro `company_admin` com o nome do lead e convite de acesso. Grava `converted_company_id` e `converted_at`; a lista mostra o selo «Cliente» com link para a empresa. Lead já convertido, ou e-mail da equipe interna, é recusado com mensagem; e-mail de uma conta de portal é vinculado à empresa nova (7.4) |

Lead incluído manualmente também gera aviso «novo lead».

#### 7.3.2 Empresas (`/admin/companies`)

**Acesso:** `companies`. **Páginas:** `Admin/Companies/Index`, `Create`, `Edit`, `Show`.

**Lista:** nome, CNPJ, status, paginação.

**Criar empresa (campos):** nome (obrigatório), e-mail de contato (obrigatório; recebe o convite do primeiro `company_admin`), Instagram, razão social, CNPJ (com **consulta ReceitaWS** em `GET /admin/companies/lookup-cnpj`), segmento, ramo de atividade, mês da data-base (convenção coletiva), endereço (rua, bairro, cidade, UF, CEP), regime tributário, estimativa de funcionários, plano, ativo. A empresa cliente não tem logo.

**Editar empresa:** os mesmos campos, mais os checkboxes de módulos (2.4; campo `modules`, também em Nova empresa) e **Portal de entrada** («Portal ativo» e `portal_slug`; a marca por cliente está desativada, 2.5).

**Fluxo de criação**

1. Talents cria a empresa com o e-mail de contato.
2. O sistema cria o primeiro usuário `company_admin` com workspace da empresa e envia `CompanyAdminInvitationMail`.
   **Um e-mail, várias empresas** (14/12/2026): se o e-mail já é de um usuário de portal do inquilino, nenhuma conta é criada: a existente ganha um vínculo `company_admin` na empresa nova (`companies.contact_email` pode se repetir) e o workspace principal não muda; quem já definiu senha recebe `CompanyAdminAddedMail` (link do login), quem não definiu recebe o convite de novo (o anterior deixa de valer). No login, escolhe a empresa em `/workspaces/selecionar`. E-mail da equipe interna é recusado («Este e-mail pertence a um usuário da equipe interna ou de outro ambiente e não pode ser administrador de empresa.»). Contas de outro inquilino não são vistas nem vinculadas: cada inquilino tem a sua. «Aguarda cadastro» e «Reenviar convite» acham o administrador pelo vínculo (`Company::registrationAdmin`), e excluir uma das empresas remove só o vínculo dela.
3. «Reenviar convite» (`POST …/resend-invitation`) gera novo link.

**E-mail de login na forma única** (`App\Support\EmailAddress`, 11/12/2026): no cadastro e na edição da empresa, na conversão de lead, nos Acessos e na Equipe Talents (Configuração → Equipe, 14/12/2026), o e-mail é gravado e procurado sem espaços e em minúsculas; «Ana@X.com » é a conta de «ana@x.com» (reaproveitada, nunca uma segunda), e e-mail já usado em outra grafia é a mesma conta. O login e o «Esqueci minha senha» aceitam o e-mail com maiúsculas e continuam achando contas antigas gravadas assim. Contas já duplicadas não são unidas sozinhas: `php artisan users:duplicate-emails` (somente leitura; em todos os inquilinos com `tenants:run "users:duplicate-emails"`) lista os grupos por `lower(trim(email))`, com ids e empresas, para a decisão manual.

**Falha no envio do convite** (cadastro da empresa, conversão de lead e «Reenviar convite»): a tela mostra só uma mensagem amigável («…o e-mail de convite não pôde ser enviado. Verifique o SMTP em Configurações e use «Reenviar convite».»), sem o texto técnico da exceção, que vai para o log; o link criado para esse envio é apagado, para não ficar valendo um convite que não saiu. No «Reenviar convite», motivos conhecidos (`InvitationNotSentException`: empresa sem administrador, ou SMTP não configurado em produção com driver `log`/`array`) mostram a própria mensagem, sem gerar link. Quando o envio de um reenvio falha, o link anterior também deixa de valer (o novo já o tinha substituído).

**Troca do e-mail do administrador** (campo «E-mail do administrador da empresa», que é também o contato, `companies.contact_email`): se o campo mudar e o cadastro do administrador estiver pendente, o login (`users.email`) muda junto, na mesma transação, e o convite do e-mail antigo deixa de valer; nada é enviado sozinho. E-mail já usado por outro usuário do inquilino é recusado sem gravar nada. Com o cadastro concluído, ou com o administrador tendo acesso fora da empresa, o login não muda e a tela avisa. Qualquer troca de `users.email` apaga os tokens de senha e convite do endereço anterior.
4. A empresa recebe a assinatura escolhida e os módulos marcados no cadastro (pré-preenchidos por ela); o portal segue os módulos da empresa (2.4).

**Detalhe da empresa (`Show`)** — abas:

| Aba | Conteúdo |
|-----|----------|
| **Empresa** | Painel operacional (alertas, KPIs, atalhos, atividade recente). A gestão abre num modal a partir do atalho |
| **Gestão de ponto** | Credenciais RHID da empresa (`CompanyRhidCredentialsForm`) e métricas (`GET …/rhid-metrics`); exige `rhid` |
| **Colaboradores** | Lista de colaboradores da empresa e atalho para o cadastro (7.3.4) |
| **Regulamento interno** | Regulamentos publicados (7.3.5) |
| **Contatos** | Contatos da empresa para comunicações da Talents (ver «Contatos da empresa» abaixo); exige `companies` |

**Setores no cadastro da empresa (Nova empresa e Editar empresa, Talents e /passeg):** botão «Gerenciar setores», com a contagem «N setores» ao lado, abre um modal com a lista dos setores, adicionar (nome), renomear e remover/desativar (remover só sem respostas ou registros vinculados; com vínculo, desativa e pode reativar). Na criação, os setores digitados vão junto com a empresa (`departments[]`, sem repetir); na edição, cada ação grava na hora (`admin.companies.departments.store|update|destroy`, `companies:edit`, setor de outra empresa dá 404). Mesmas regras do portal (`CompanyDepartments`). `?setores=1` em Editar empresa abre o modal. Pedido em JSON recebe a lista atualizada (`GET` `admin.companies.departments.index` lê), usado pelo modal «Criar nova pesquisa» do NR-1.

**Painel operacional (aba Empresa):** prop Inertia `dashboard` com contagens leves (usuários, campanhas NR-1, plano ativo, colaboradores, regulamentos, flags RHID/denúncias), atalhos tipados e listas curtas de campanhas/mapas. UI em `CompanyDashboardSummary` + `CompanyShortcutGrid`. Os atalhos de gestão não desenrolam bloco na página: abrem `CompanyShortcutDestinationModal` para escolher o destino. Acessos e Mapa de Propósito, que já eram atalhos de rotina, usam o mesmo modal. Excluir empresa abre a confirmação direto.

| Atalho | O que o modal oferece |
|--------|------------------------|
| Dados | Editar empresa e leitura do cadastro; link público de denúncias quando existe |
| Assinaturas | Alterar o plano na ficha, catálogo de planos e lista das assinaturas vinculadas |
| Direcionamento Estratégico | Planos, templates de satisfação e vincular/desvincular (`…/methodology-templates/{template}`) |
| Mapeamentos disponíveis | Catálogo de templates NR-1 e vincular/desvincular (`…/templates/{template}`); o template V11 (39 itens) tem também «Baixar questionário» (8.10.6) |
| **Pesquisas e parecer** | Uma opção por campanha com **«Abrir painel NR-1»** (`/nr1/visao-geral?empresa=&campanha=`) e «Excluir» (com `companies:delete`) |
| Mapa de Propósito | Dashboard (`/admin/mapa-proposito`) |
| Acessos | Gerenciar acessos, novo acesso e a ficha de cada vinculado (7.3.3) |
| Excluir empresa | Confirmação da exclusão, sem lista de destinos |

A revogação de compartilhamentos com revisores (`DELETE …/document-shares/{share}`) saiu com a revisão externa (04/12/2026).

**Excluir empresa** (`DELETE /admin/companies/{company}`, `App\Actions\Company\DeleteCompany`, tudo numa transação): some só o que é da empresa. Quem só tinha acesso a ela perde a conta; quem também tem acesso a outra empresa ou à equipe Talents perde apenas o vínculo com ela, e o workspace principal (colunas legadas `users.company_id`/`role`) passa para o vínculo que sobrou. Na empresa vinculada a um inquilino pelo CNPJ (PASSEG), os logins que os Acessos dela criaram lá são desativados na mesma transação (auditoria com motivo `empresa_excluida`; os dados de lá ficam). Qualquer falha desfaz tudo e a tela mostra «Não foi possível excluir a empresa. Nada foi alterado; tente de novo em instantes.».

**Excluir campanha NR-1:** `DELETE /admin/companies/{company}/surveys/{survey}` executa `ArchiveAndDeleteSurvey` (arquiva e faz soft delete, registrando quem excluiu).

**Contatos da empresa (aba «Contatos», `company_contacts`)**

**Acesso:** ver pela aba com `companies:view`; criar, editar, conferir, arquivar e restaurar com `companies:edit` (rotas `/admin/companies/{company}/contatos/*`, com `scopeBindings`: contato de outra empresa dá 404). **Componente:** `CompanyContactsTab`. **Regras:** `CompanyContactService` e `App\Support\Hiring\CompanyContactEligibility`.

| Item | Regra |
|------|-------|
| Campos | nome (obrigatório), função, e-mail, telefone internacional (com `+`, guardado também em `phone_digits`), canais autorizados (e-mail, WhatsApp), tópicos (`CompanyContactTopic`: Vagas, Pós-contratação, Pesquisas), habilitado, principal, responsável Talents (usuário `super_admin`), observações. Canal e-mail exige e-mail; canal WhatsApp exige telefone |
| Principal | só um por empresa: marcar um desmarca os demais (com registro no histórico); arquivado não pode ser principal |
| Conferência | «Conferir» grava `reviewed_at`/`reviewed_by`. Mudar e-mail ou telefone desfaz a conferência (regra no model) |
| Arquivar e restaurar | arquivar tira o contato das comunicações e do posto de principal; o histórico fica |
| Histórico | `company_contact_events`, só inserção: criado, alterado (só os nomes dos campos), conferido, arquivado, restaurado |
| Elegibilidade | um contato só recebe comunicação se estiver **habilitado, conferido, não arquivado, com o tópico e o canal certos** (canal marcado e com o dado preenchido). A regra fica só em `CompanyContactEligibility`, usada na aba (coluna «Pode receber»), nas telas de envio e no servidor |

#### 7.3.3 Acessos da empresa (pelo admin)

**Rotas:** `/admin/companies/{company}/users` (CRUD + reenvio de convite). **Páginas:** `Admin/Companies/Users/Index` e `Form`. Na tela, o cadastro se chama **«Acessos»** (botão «Gerenciar acessos» no topo da empresa, «Novo acesso», «Editar acesso»), para não confundir com **Colaboradores**: acessos são as pessoas que entram no sistema; colaboradores (7.3.4) não entram e são quem recebe feedback. A lista traz a linha de apoio «Pessoas que entram no sistema. Para quem recebe feedback, use a aba Colaboradores.»; a aba Colaboradores, «Colaboradores não entram no sistema. Para dar acesso, use Gerenciar acessos.». Rotas, classes, permissões e o papel `company_user` («Usuário da empresa») mantêm os nomes.

**Convite ao criar o Acesso.** Ao criar, o e-mail para definir a senha sai na hora (síncrono, sem fila), com o link de convite de sempre e a marca do inquilino; assunto «Defina sua senha de acesso — {empresa}». Na empresa vinculada a um inquilino (PASSEG), sai também o convite do sistema (`/passeg`), assunto «Convite — equipe administrativa PASSEG». Sem convite duplicado: conta reutilizada que já tem convite pendente (enviado e sem senha) não recebe outro, e a sincronização não reenvia o do sistema. Se o envio falhar, o Acesso continua criado, o erro vai para o log e a tela mostra o alerta, sem detalhe técnico. Mensagens no topo da tela (`FlashBanner`: ícone, somem em ~8 s, podem ser fechadas): «Acesso criado. Enviamos o e-mail para definir a senha para {e-mail}.»; na PASSEG, «Acesso criado. Enviamos o convite do portal e o convite do sistema PASSEG para {e-mail}.»; em falha, «Acesso criado, mas não foi possível enviar o e-mail para {e-mail}. Use "Reenviar convite" ou tente novamente em instantes.» (flash `warning`). «Reenviar convite» mostra sucesso ou falha com o e-mail e aceita no máximo 1 envio por minuto por Acesso (o mesmo vale para «Reenviar convite PASSEG»). Coluna «Convite» na lista: «Enviado em dd/mm hh:mm» (fuso de São Paulo), «Senha definida» ou «Não enviado». O horário vem de `users.invitation_sent_at`, gravado só quando o servidor de e-mail aceita o envio (`ResendUserInvitation` e `TenantAccessProvisioner::sendInvitation`).

**Fonte única de acessos ativos:** `User::withActiveCompanyAccess($companyId)` = conta ativa (`users.is_active`) **e** vínculo ativo na empresa (`user_workspaces` do tipo `company`, `is_active`). Não usa a coluna legada `users.company_id`: quem tem a conta-base em outra empresa e foi vinculado a esta entra; quem só tem `company_id` sem vínculo, não. O estado «Ativo» da lista de Acessos, o dropdown e a validação do «Líder responsável» de Feedbacks (9.8.2) usam esse escopo. Super admin da Talents sem vínculo com a empresa fica fora; com vínculo ativo, entra.

| Campo | Regra |
|-------|-------|
| Nome, e-mail | obrigatórios |
| Papel | `company_admin` ou `company_user` |
| Ativo | sim/não |
| Permissões | matriz módulo × ação (`PermissionsMatrix`), só para `company_user` |

#### 7.3.4 Colaboradores da empresa (`/admin/colaboradores`)

**Acesso:** `companies`. **Páginas:** `Admin/Employees/Index`, `Form`, `Show`.

Cadastro completo (`company_employees`) em seções: Dados pessoais, Contato de emergência, Dados profissionais, Documentos, Observações. Lookup de endereço por CEP (`GET /admin/colaboradores/lookup-cep`, ViaCEP). Datas de nascimento e admissão alimentam aniversários e tempo de casa no calendário.

#### 7.3.5 Regulamento interno (`/admin/regulamento-interno`)

**Acesso:** `companies`. Por empresa: título, conteúdo em rich text, publicado sim/não e anexo PDF/DOC/DOCX com download (`…/download`).

#### 7.3.6 Destaques do mês (`/admin/destaques-mes`)

**Acesso:** `companies`. Registro de pessoa destaque por empresa, ano e mês, com categoria (`MonthlyHighlightCategory`: Produtividade, Pontualidade, Engajamento, Atendimento, Comercial, Indicação), foto opcional e publicação. Filtros por empresa e mês. Sem item de menu (aba removida do detalhe da empresa); rota mantida.

#### 7.3.7 Avaliações de clientes (`/admin/avaliacoes-clientes`)

**Acesso:** `companies`. **Páginas:** `Admin/ClientEvaluations/Index`, `Create`, `Show`.

| Item | Regra |
|------|-------|
| Criar | Empresa, ciclo (ano 2020–2100 e trimestre 1º a 4º, ambos obrigatórios), respondente (nome, e-mail, telefone), expiração |
| Envio | Link público `/avaliacao/{uuid}`; «Enviar por e-mail» (`ClientEvaluationInvitationMail`) |
| Resposta | NPS (0–10) e notas de Atendimento, Qualidade da entrega e Comunicação, comentário, nome e cargo de quem respondeu |
| Status (`ClientEvaluationStatus`) | Pendente, Respondida, Expirada, Substituída. Criar nova avaliação no mesmo ciclo e empresa marca a pendente como Substituída; se já houver resposta no ciclo, a criação é recusada |
| Excluir | Só no admin |

O `company_admin` também cria e acompanha avaliações no portal (9.17).

#### 7.3.8 Diagnóstico empresarial (`/admin/diagnostico-empresarial`)

**Acesso:** `companies_diagnostico`. **Páginas:** `Admin/BusinessDiagnostics/*`. Formulário «Diagnóstico Gestão de Pessoas Talents» (empresa, responsável, e-mail e questionário sobre a empresa e o maior desafio em gestão de pessoas); lista, detalhe e edição.

#### 7.3.9 Contratos fechados (`/admin/contratos-fechados`)

**Acesso:** `companies_contratos_fechados`. Histórico das propostas fechadas, com badges de contrato gerado, status ZapSign e venda vinculada. Somente leitura, paginado.

### 7.4 Contratação

#### 7.4.1 Banco de talentos (`/admin/solides/curriculos`)

**Acesso:** `solides_banco_talentos`. **Página:** `Admin/Solides/Resumes/Index` («Sólides — Currículos e candidatos»).

| Item | Regra |
|------|-------|
| Fonte | API Gestão da Sólides (token e URL em Configuração → Geral) |
| Filtros | Período (`DateRangePicker`), texto da origem, texto do grupo |
| Visões | Lista ou agrupada por **vaga inferida** (`SolidesInferredVacancyGrouper`), porque a API não tem endpoint nativo de vagas |
| Paginação | Paginação da própria API |
| Sem integração | Mensagem de configuração pendente |
| «Cadastrar no Talents» | botão por linha (lista e agrupada) com `contratacao_candidatos:create`: cria ou reaproveita o cadastro por `solides_id` e abre a ficha, sem sobrescrever dados (7.4.6) |

#### 7.4.2 Acompanhamento de contratação (`/admin/acompanhamento`)

**Acesso:** `solides_acompanhamento`. **Página:** `Admin/HiringFollowUp/Index` (`HiringFollowUpBoard`). O mesmo quadro existe no portal da empresa (9.7).

| Etapa (`HiringProcessStage`) | Ordem |
|------------------------------|-------|
| Engenharia de Cargo | 1 |
| Anúncio de Vagas | 2 |
| Análise de currículo | 3 |
| Análise Comportamental | 4 |
| Entrevista Presencial | 5 |
| Entrevista com o Gestor | 6 |
| Visita à Empresa (Opcional) | 7 |
| Contratação | 8 |

| Ação | Rota | Regra |
|------|------|-------|
| Criar processo | `POST /admin/acompanhamento` | empresa, título (obrigatórios), etapa inicial, observações (2.000), nº de candidatos |
| Editar | `PATCH …/{hiringProcess}` | mesmos campos |
| Avançar / Recuar | `POST …/avancar`, `…/recuar` | registra entrada de etapa (`hiring_process_stage_entries`) com notas e candidatos |
| Reordenar | `POST …/reordenar` | ordem dos cartões dentro da etapa |
| Observações | `POST …/observacoes` | comentário (2.000) no histórico |
| Excluir | `DELETE` | — |

Processo também nasce automaticamente ao fechar proposta (7.2.1, passo 5), com aviso «acompanhamento criado».

Para quem tem `contratacao_vagas:view`, cada processo do quadro mostra o bloco **«Vagas deste processo»** (título, situação, nº de candidatos e link para a vaga) e o link «Abrir vagas» (filtrado pelo processo). Sem essa permissão, o payload não traz `vacancies` nem `vacancies_url`. O portal (9.7) nunca recebe esses dados.

##### Vagas (`/admin/contratacao/vagas`)

**Acesso:** `contratacao_vagas`, com ação explícita por rota (Apêndice A). **Páginas:** `Admin/Hiring/Vacancies/Index` e `Admin/Hiring/Vacancies/Show`. **Regras:** `App\Services\Hiring\HiringVacancyService` e `TalentCandidateResolver`, sempre em transação. Nesta fase nenhuma ação envia aviso ou e-mail.

O processo (`hiring_processes`) continua com as 8 fases macro acima; as **vagas** (`hiring_vacancies`) ficam dentro dele e copiam a empresa do processo. Cada vaga tem **etapas próprias** (`hiring_vacancy_stages`) e **candidaturas** (`hiring_applications`), com histórico só de inserção (`hiring_application_events`).

| Item | Regra |
|------|-------|
| Lista | filtros por empresa, processo, situação e busca (título da vaga, empresa ou processo); 20 por página; colunas de candidatos e contratados |
| Criar vaga | processo obrigatório e fora da fase Contratação; título (255), descrição (5.000). Nasce «Em andamento» com as etapas **Triagem, Entrevista, Finalistas e Contratado** (esta é a de contratado) |
| Situação (`HiringVacancyStatus`) | Em andamento, Pausada, Concluída, Cancelada; Concluída e Cancelada gravam `closed_at`; voltar para as outras o limpa |
| Adicionar etapa | entra logo antes da etapa de contratado; nome até 80, sem repetir na vaga (sem diferenciar maiúsculas); máximo de 20 etapas |
| Renomear etapa | mesmo limite e sem repetir nome |
| Marcar contratado | só uma etapa por vaga; ao trocar, `hired_at` é recalculado (quem está na nova etapa recebe a data, os demais a perdem) |
| Excluir etapa | só sem candidatos; nunca a única nem a de contratado |
| Reordenar etapas | exige a lista completa das etapas da vaga, sem repetição |
| Incluir candidato | busca entre os cadastrados (`GET …/candidatos-disponiveis`: até 10 ativos fora da vaga, por nome, e-mail ou telefone) ou cadastro rápido (nome obrigatório, e-mail, telefone; exige também `contratacao_candidatos:create`); etapa inicial escolhida ou a primeira. Um candidato entra uma vez por vaga; cadastro arquivado é recusado |
| Identificação do candidato | por `solides_id` e depois por e-mail normalizado (minúsculas, sem espaços); o nome nunca identifica a pessoa. E-mail já cadastrado reaproveita o cadastro existente; cadastro arquivado com o mesmo e-mail gera erro pedindo para restaurar, sem duplicar. Alterar o e-mail zera a conferência e a autorização do e-mail; alterar o telefone zera a conferência do telefone |
| Mover candidato | arrastar no quadro (vue-draggable-plus) ou seletor de etapa acessível no cartão; posição dentro da etapa; etapa de contratado grava `hired_at`, outra etapa o limpa; mudança de etapa registra o evento «Mudança de etapa» |
| Histórico e anotação | eventos «Incluído na vaga», «Mudança de etapa» e «Anotação» (2.000), com autor e data; não podem ser alterados nem excluídos |
| Retirar da vaga | apaga a candidatura e o histórico dela; o cadastro do candidato continua |
| Ficha | o nome do candidato no cartão leva à ficha (7.4.6) só para quem tem `contratacao_candidatos:view` |
| Isolamento | rotas com `scopeBindings`: etapa ou candidatura de outra vaga dá 404; etapa de destino de outra vaga é recusada na validação |

#### 7.4.3 Entrevistas IA (`/admin/entrevistas`)

**Acesso:** `entrevistas_ia`, com ação explícita por rota: ver (lista, entrevista, relatórios), criar (nova entrevista), editar (vincular, respostas, concluir revisão, reprocessar), excluir (excluir e restaurar). **Páginas:** `Admin/Interviews/Index`, `Create`, `Show`. **Regras:** `App\Services\Interview\InterviewService`, `InterviewTranscriptReader`, `InterviewAnswerExtractor`.

| Item | Regra |
|------|-------|
| Vínculo | a entrevista nasce ligada a um **candidato cadastrado** (busca só nos ativos, `GET /admin/entrevistas/candidatos`) e, opcionalmente, a uma candidatura dele (vaga). A empresa vem da vaga; `candidate_name` e `position_title` são preenchidos a partir do vínculo. Candidatura de outro candidato é recusada |
| Entrevistas antigas | ficam sem vínculo (selo «Sem vínculo»); a ação «Vincular a candidato» exige escolher o cadastro e confirmar explicitamente candidato e vaga. **Nada é vinculado automaticamente pelo nome** |
| Fontes (`InterviewTranscriptSource`) | `audio_whisper`: áudio até 500 MB (`interview.max_upload_mb`), `ffmpeg` + Whisper. `manual_text`: texto colado. `file_upload`: TXT ou VTT até 2 MB; VTT vira texto sem marcações de tempo («<v Nome>» vira «Nome: »). `plaud`: texto colado ou TXT exportado do Plaud, lido pelo mesmo parser dos Feedbacks (`PlaudTranscriptExtractor`). O áudio só é exigido na fonte de áudio; fontes de texto pulam a transcrição (limite de 1.000.000 caracteres) |
| Confirmação | antes de gravar texto (criação com fonte de texto ou «Vincular a candidato»), a tela mostra candidato e vaga e exige a caixa de confirmação; o servidor confere que o candidato e a vaga confirmados são os do vínculo |
| IA | só roda com a IA habilitada e com chave em Configuração → Geral. Sem IA, entrevista de texto fica «Concluída» e pronta para preenchimento manual; a de áudio é transcrita e fica pronta para preenchimento. A IA só sugere: sem trecho literal da transcrição que sustente a resposta, a resposta fica vazia e marcada `evidence_missing` (texto sem evidência, «Não mencionado» ou trecho que não existe na transcrição são descartados) |
| Respostas e revisão humana | por pergunta: resposta, evidência (`raw_quote`) e observação; «Salvar rascunho» a qualquer momento depois do processamento. Resposta ou evidência alterada vira «Revisão humana»; a da IA aparece como «Sugestão da IA não revisada» até «Concluir revisão», que grava `reviewed_at` e `reviewed_by`. Alterar resposta depois de concluir reabre a revisão |
| Status (`InterviewStatus`) | Na fila → Transcrevendo → Gerando relatório → Concluída \| Falhou |
| Relatórios | PDF (`…/relatorio.pdf`) e DOCX (`…/relatorio.docx`) depois de concluída; mostram a situação da revisão humana, «Sugestão da IA não revisada» nas respostas da IA ainda não revisadas, «Sem evidência na transcrição», a evidência e a observação |
| Exclusão recuperável | «Excluir» é soft delete (áudio, texto e respostas ficam); filtro «Excluídas» na lista, com «Restaurar». Entrevista em processamento (na fila, transcrevendo ou gerando relatório) não pode ser excluída, revinculada, editada nem reprocessada. Excluir entrevista nunca exclui o candidato |
| Ligações | ficha do candidato (7.4.6) lista as entrevistas dele; o quadro da vaga tem o atalho «Entrevistas (N)» por candidatura (lista filtrada por `hiring_application_id`, com «Nova entrevista» já vinculada) |

Dependências: chave de transcrição em Configuração → Geral (só para áudio); worker da fila com timeout de 1.800 s.

#### 7.4.4 Roteiros de entrevista (`/admin/entrevistas/roteiros`)

**Acesso:** `entrevistas_roteiros`. Roteiros com nome, padrão (sim/não) e seções com perguntas; o seeder cria um roteiro padrão de 7 seções (`InterviewQuestionnaireSeeder`).

**Versionamento:** roteiro com entrevistas (inclusive excluídas, que podem ser restauradas) fica «Em uso»: seções e perguntas não podem ser alteradas nem removidas no lugar (antes, apagar pergunta apagava as respostas em cascata), e o roteiro não pode ser excluído. Nome, descrição e «padrão» continuam editáveis. «Duplicar como nova versão» (`POST …/roteiros/{questionnaire}/duplicar`, ação Criar; o botão só aparece com `entrevistas_roteiros:create`) copia seções e perguntas (mesmas chaves) para um roteiro novo, não padrão, com `version` seguinte e `parent_id` na raiz da família, livre para edição até ter entrevistas.

##### Avaliação e dossiê da candidatura (`/admin/contratacao/vagas/{vacancy}/candidaturas/{application}/avaliacao`)

**Acesso:** `contratacao_vagas` — ver (`view`), editar (`edit`), aprovar o dossiê (`validate`, ação «Validar» da matriz, disponível só neste módulo). **Página:** `Admin/Hiring/Assessments/Edit`. **Regras:** `HiringAssessmentService` e `HiringDossierRenderer`. Uso interno: nada vai para o portal da empresa.

| Item | Regra |
|------|-------|
| Registro | uma avaliação por candidatura (`hiring_assessments`), aberta pelo atalho «Avaliação» no cartão do quadro da vaga |
| Campos | perfil de sucesso; case (descrição e resultado); critérios `[{criterio, evidencia, origem, avaliacao}]` com avaliação Atende, Atende parcialmente, Não atende ou Sem evidência (`HiringAssessmentRating`; critério avaliado sem evidência é recusado); síntese da entrevistadora; limites da avaliação; decisão humana (`HiringAssessmentDecision`: Pendente, Recomendado, Não recomendado, Em espera) |
| Aprovação | exige avaliação salva, decisão diferente de Pendente e síntese preenchida; grava `approved_at`/`approved_by`. Alterar o conteúdo depois desfaz a aprovação. Candidatura com dossiê aprovado não pode ser retirada da vaga |
| Dossiê em PDF | `GET …/dossie.pdf` (dompdf, padrão visual do relatório de entrevista) só depois de aprovado (antes: 422). Contém identificação do candidato (nome, cargo e empresa atuais), vaga, empresa, processo, etapa, avaliação, lista das entrevistas da candidatura (data, roteiro e versão, fonte, revisão) e a nota metodológica fixa: decisão humana; a IA não decide; anexos internos, protocolos psicológicos e dados financeiros, criminais ou jurídicos não entram. Não lê anexos, observações nem contato do candidato |
| Isolamento | rotas com `scopeBindings`: candidatura de outra vaga dá 404; o atalho `…/candidaturas/{application}/entrevistas/{interview}` só abre entrevista da própria candidatura (404 para outra) |
| Enviar dossiê ao cliente | na avaliação aprovada, com `contratacao_vagas,validate`: só contatos elegíveis da empresa da vaga com o tópico «Vagas» e o canal e-mail; o PDF é gerado do conteúdo aprovado no momento do envio e vai anexado; registro em `hiring_communications` com `kind = dossier` e a mesma idempotência e limite diário da comunicação de etapa (a chave inclui a data da aprovação: nova aprovação permite novo envio). O portal da empresa continua sem ver o dossiê |

##### Comunicação de etapa (`/admin/contratacao/vagas/{vacancy}/comunicacoes`)

**Acesso:** `contratacao_vagas,edit` (o histórico aparece para quem vê a vaga). **Componentes:** `StageCommunicationModal` («Comunicar etapa» no quadro da vaga) e `CommunicationHistory`. **Regras:** `HiringCommunicationService`; e-mail `HiringCommunicationMail`.

| Item | Regra |
|------|-------|
| Destinatários | contatos da empresa da vaga elegíveis para o tópico «Vagas» no canal escolhido (`CompanyContactEligibility`). Contato de outra empresa ou inelegível é recusado (422). A tela mostra quantos contatos não podem receber e leva à aba «Contatos» |
| Texto | modelo editável com nome da vaga, etapa e quantidade de candidatos na etapa. Nunca leva nome nem dado de candidato: texto que cite nome, e-mail ou telefone de candidato da vaga é recusado |
| Revisão | antes do envio, `POST …/comunicacoes/revisar` mostra destinatários, motivos de inelegibilidade e se o mesmo texto já saiu para cada contato |
| Idempotência | chave `sha256` de tipo + vaga + etapa (ou candidatura e aprovação, no dossiê) + contato + canal + texto, única em `hiring_communications.idempotency_key`. O mesmo conteúdo não sai duas vezes; para repetir, muda-se o texto ou confirma-se «Enviar novamente», que gera e registra uma chave nova. Rascunho ou falha anterior com o mesmo conteúdo é reaproveitado na nova tentativa |
| E-mail | pelo SMTP do painel (`MailSetting`); sem SMTP ligado, o envio por e-mail é recusado. Limite fixo de **20 e-mails de comunicação por dia** (`HiringCommunicationService::DAILY_EMAIL_LIMIT`, fuso America/Sao_Paulo, etapa + dossiê); acima disso o envio inteiro é recusado com a quantidade restante. Falha do servidor de e-mail vira `failed` com o motivo, sem quebrar a tela |
| WhatsApp | o sistema não envia: gera o texto (rascunho) e registra «Texto copiado» quando o usuário clica em «Copiar» (`POST …/comunicacoes/{communication}/copiado`). Nunca marca como enviado nem entregue |
| Status (`HiringCommunicationStatus`) | Rascunho, Enviado ao servidor de e-mail, Falhou, Texto copiado. Nunca «entregue» nem «lido» |
| Histórico | seção «Comunicações com a empresa» no quadro da vaga (tipo, canal, contato, destinatário, etapa, texto, status, motivo da falha, autor e data); na avaliação, «Envios do dossiê» |
| Isolamento | `scopeBindings`: comunicação de outra vaga dá 404 |

##### Pós-contratação (`/admin/contratacao/pos-contratacao`)

**Acesso:** `contratacao_pos` — ver (`view`); registrar admissão, confirmar admissão, editar o vínculo, pausar, retomar, anotar, pular marco e enviar convites (`edit`); desligar e readmitir (`delete`). Rotas com `scopeBindings` (marco de outro ciclo e convite de outro marco dão 404); gestor e colaborador de outra empresa são recusados (422). **Páginas:** `Admin/Hiring/Followup/Index` (fila) e `Show` (ciclo); componentes `AdmissionModal` e `FollowupSendModal`. **Regras:** `EmploymentCycleService`, `FollowupInvitationService`, `FollowupResponseService` e a classe pura `App\Support\Hiring\FollowupMilestoneStatus`. Nada aqui vai ao portal da empresa.

| Item | Regra |
|------|-------|
| Registrar admissão | no quadro da vaga, em candidatura na etapa de contratado: colaborador da empresa da vaga, escolhido ou criado (mesmo e-mail na empresa reaproveita o cadastro; o nome não identifica); cargo; gestor = contato da empresa com o tópico «Pós-contratação» (7.3.2), mostrado em destaque; e-mail, telefone e autorização do colaborador. O colaborador fica ligado ao candidato (`company_employees.talent_candidate_id`). Uma admissão por candidatura |
| Ciclo de vínculo (`employment_cycles`) | `EmploymentCycleStatus`: Admissão pendente (sem data confirmada, sem marcos), Ativo, Pausado, Desligado. Só um ciclo em aberto por colaborador e empresa. Desligar aceita data opcional (não anterior à admissão) e revoga os convites em aberto. Readmitir exige data válida, depois do desligamento anterior, e cria um ciclo novo; os anteriores ficam («Ciclos anteriores» no detalhe). Histórico só de inserção em `employment_cycle_events`, que também guarda o registro de acompanhamento (anotações) |
| Marcos (`hiring_followup_milestones`) | D15, D30, D60 e D90 = admissão + N dias, criados ao confirmar a admissão. Status (`FollowupStatus`): Programado (antes da data), Devido (da data até + 7 dias), Vencido · revisar (depois), Pausado (ciclo pausado), Concluído (com resposta ou pulado com motivo), Desligado (ciclo encerrado). Depois do D90 concluído, o ciclo fica Concluído na fila. **Sem retroativo:** admissão antiga cria marcos já vencidos que só pedem revisão; não existe envio agendado |
| Fila | filtros por status (inclusive Admissão pendente), empresa e busca (colaborador, empresa ou cargo); colunas colaborador, empresa, cargo, gestor, admissão, próximo marco e status; botão «Enviar acompanhamento» no próximo marco |
| Enviar acompanhamento | ação única no marco: destino Colaborador, Gestor ou Ambos; canal E-mail ou Copiar link e mensagem. Cada destino é avaliado sozinho: sem elegibilidade, é pulado com o motivo («Gestor não definido», «Gestor sem conferência», «Colaborador sem autorização de e-mail»…) e o outro segue (envio parcial explícito). A tela nunca trava pedindo contato da empresa: num marco vencido sem gestor, mostra o motivo e deixa enviar ao colaborador. Ciclo pendente, pausado ou desligado e marco pulado não enviam |
| Elegibilidade | colaborador: autorização de convite e e-mail (no canal e-mail) ou e-mail/telefone (no copiar). Gestor: `CompanyContactEligibility` com o tópico «Pós-contratação» e o canal (e-mail no canal e-mail; WhatsApp no copiar link e mensagem) |
| Convites (`hiring_followup_invitations`) | um convite válido por marco e destino, com o destinatário registrado no momento, token UUID e validade de 30 dias. Tentar de novo reaproveita o existente; destinatário diferente (outro gestor, e-mail alterado) revoga o antigo com o motivo e gera outro. Estados mostrados separadamente, sem confundir (`FollowupInvitationState`): Gerado, Link copiado, Enviado ao servidor de e-mail, Falhou, Respondido, Expirado, Revogado. Copiar registra `copied_at` sozinho, sem confirmação, e nunca `emailed_at` |
| E-mail | pelo SMTP do painel (`HiringFollowupInvitationMail`), síncrono, com falha registrada no convite; conta no **mesmo limite diário de 20 e-mails de Contratação** da comunicação de etapa e do dossiê (fuso America/Sao_Paulo). Acima do limite, o envio inteiro é recusado com a quantidade restante |
| Respostas | aparecem só no detalhe do ciclo (Talents): nota, comentário e pedido de apoio. O comentário do colaborador nunca vai ao gestor nem ao portal da empresa |
| Ligações | a ficha do candidato mostra «Vínculo e pós-contratação» (empresa, cargo, gestor, status e link do ciclo) e o quadro da vaga mostra «Vínculo · status» na candidatura, com link para o ciclo |
| União de cadastros | `MergeCompanyEmployees` (Feedbacks) também move os ciclos, na mesma transação, idempotente e com a contagem em `feedback_audit_logs`. Os ciclos ficam fora da pré-visualização (ela aparece no portal) e a união é recusada se os dois cadastros tiverem ciclo em aberto |

#### 7.4.5 Profiler — Planejado

`/admin/em-breve/profiler` (`Admin/ComingSoon`) e a permissão `solides_profiler` existem; não há funcionalidade.

#### 7.4.6 Candidatos (`/admin/contratacao/candidatos`)

**Acesso:** `contratacao_candidatos`, com ação explícita por rota (Apêndice A); anexos internos exigem também `contratacao_anexos`. **Páginas:** `Admin/Hiring/Candidates/Index`, `Show`, `Form` (criar e editar) e `Attachments`. **Regras:** `TalentCandidateService`, `TalentCandidateResolver`, `TalentCandidateAttachmentService` e `TalentCandidateAuditor` (`App\Services\Hiring`).

| Item | Regra |
|------|-------|
| Lista | busca por nome, e-mail ou telefone (com 3 ou mais dígitos, compara só os dígitos: `phone_digits`); filtro Ativos (padrão) / Arquivados / Todos; 20 por página; nº de vagas por candidato. Ícones Visualizar, Editar, Arquivar/Restaurar e Anexos, com `title` e `aria-label` em PT-BR; Anexos só com `contratacao_anexos:view` |
| Ficha | dados completos e conferências; vagas em que o candidato está (empresa, vaga, situação da vaga, etapa atual, link para a vaga só com `contratacao_vagas:view`); histórico de cada candidatura; bloco «Entrevistas» (vazio até a Fase 3); «Histórico do cadastro» (auditoria, até 100 registros); botão «Anexos internos (N)» só com `contratacao_anexos:view` |
| Campos | nome (obrigatório, 255), e-mail, telefone internacional (começa com `+`, 8 a 15 dígitos; também exigido no cadastro rápido da vaga), e-mail conferido, telefone conferido, autoriza convites por e-mail, preferência de contato (E-mail, WhatsApp ou Telefone), origem (120), cargo atual, empresa atual, observações (5.000) |
| Criar | não duplica: se o e-mail normalizado ou o `solides_id` já existir, recusa com «Já existe um cadastro…» e o link «Abrir o cadastro existente» |
| Editar | e-mail igual ao de outro cadastro é recusado da mesma forma. Mudar o e-mail zera «e-mail conferido» e «autoriza convites»; mudar o telefone zera «telefone conferido» (regra no model, vale também fora da tela) |
| Arquivar e restaurar | arquivar grava `archived_at`/`archived_by`; restaurar limpa. Nenhum dos dois apaga candidaturas, entrevistas ou anexos. Arquivado não entra em vaga nova (seleção ou cadastro rápido) nem aparece em «candidatos disponíveis». Restaurar é recusado se outro cadastro ativo tiver o mesmo e-mail. **Não existe exclusão definitiva** |
| Cadastro arquivado em outra tela | a mensagem do `TalentCandidateResolver` («Já existe um cadastro arquivado…») traz o link da ficha, onde fica «Restaurar», só para quem tem `contratacao_candidatos:view` e `delete` |
| «Cadastrar no Talents» (Banco de talentos, 7.4.1) | botão por linha, nas visões lista e agrupada, com `contratacao_candidatos:create`. Cria (nome, e-mail, telefone, origem «Sólides») ou reaproveita por `solides_id` e depois por e-mail e leva à ficha. Reaproveitar nunca sobrescreve dados; só grava o `solides_id` num cadastro que ainda não o tinha. E-mail inválido vindo da Sólides é descartado; o telefone é guardado como veio |

##### Anexos internos (`/admin/contratacao/candidatos/{candidate}/anexos`)

| Item | Regra |
|------|-------|
| Arquivos aceitos | PDF, PNG, JPG ou JPEG até 5 MB. O tipo é conferido pelo conteúdo (`finfo`) e precisa bater com a extensão (PNG com extensão `.pdf` ou texto com extensão `.pdf` são recusados) |
| Campos obrigatórios | profissional ou pessoa que entregou (255), data de recebimento (não futura), finalidade administrativa (1.000) e a caixa «Confirmo que o arquivamento deste documento tem finalidade administrativa e foi conferido quanto à privacidade» (grava `privacy_confirmed_at`) |
| Deduplicação | mesmo `sha256` no mesmo candidato é recusado («Este arquivo já foi anexado a este candidato.»); em outro candidato é permitido |
| Armazenamento | disco `local` (privado, `storage/app/private`) em `candidates/{id}/`, com nome gerado (UUID); o nome original fica só no banco. O caminho nunca vai ao frontend |
| Download | só pelo controller, `Content-Disposition: attachment`, `X-Content-Type-Options: nosniff`, sem cache; auditado |
| Exclusão | apaga registro e arquivo; auditada |
| Uso | nunca entram em exportação, relatório, IA, dossiê nem portal da empresa, e não são analisados automaticamente |
| Isolamento | rotas com `scopeBindings`: anexo de outro candidato dá 404 |

### 7.5 Reuniões IA (`/admin/reunioes`) — Oculto no menu

**Acesso:** `entrevistas_reunioes`. **Páginas:** `Admin/Meetings/*`. Criar reunião (título, empresa, participantes), enviar áudio, transcrição e geração de ata (`ProcessMeetingAudioJob`), edição da ata (até 100.000 caracteres), reprocessar e excluir. Status (`MeetingStatus`): Rascunho, Na fila, Transcrevendo, Gerando ata, Concluída, Falhou. O item de menu está desligado (`showReunioes = false`); as rotas funcionam por URL.


### 7.6 Módulos do admin que operam «por empresa selecionada»

Feedbacks, Férias, Desligamento, Denúncias e Sugestões são **as mesmas telas e controllers do portal do cliente**, servidos no admin com outro prefixo de rota (concerns `Resolves*Routes`). A Talents escolhe a empresa uma vez e a escolha fica na sessão:

1. Ao abrir a lista (`/admin/feedbacks`, `/admin/ferias`, `/admin/desligamento`, `/admin/complaints`, `/admin/sugestoes`), aparece o seletor de empresa (`FeedbackCompanyPicker`, `FeriasCompanyPicker` etc.).
2. `POST /admin/{módulo}/company` grava a empresa (`company_id`) no contexto (`*CompanyContext`).
3. As rotas de detalhe e escrita exigem a empresa selecionada (`Ensure*CompanySelected`); sem ela, redirecionam para a lista.
4. Toda leitura e escrita é filtrada pela empresa selecionada (isolamento coberto por testes de IDOR).

As regras de cada módulo estão no capítulo 9; aqui ficam só as diferenças do admin.

| Módulo | Permissão admin | Diferença em relação ao portal |
|--------|-----------------|--------------------------------|
| Feedbacks | `feedbacks` | A Talents atua como administradora da empresa (vê todas as sessões, inclusive a seção do líder). Modelos criados ou duplicados no admin são universais (todas as empresas), mesmo com empresa selecionada; a lista de modelos mostra os universais e os da empresa selecionada, todos editáveis pela Talents (9.8). O seletor lista toda empresa **ativa** que não esteja com Feedbacks forçado como desabilitado, com ou sem assinatura (`FeedbackCompanyContext::availableCompanies()`); selecionar empresa bloqueada dá 403. No card «Trocar empresa» do painel, ao lado do botão «Aplicar», o botão «Escolher outra empresa» (`DELETE /admin/feedbacks/company`) limpa a empresa da sessão e volta à tela «Selecione a empresa». Só aparece para a Talents (`super_admin`) na tela do admin e não aparece quando a empresa vem do workspace da empresa com Feedbacks habilitado (aí não há tela de seleção); a rota recusa os demais perfis. O cabeçalho mostra só o chip «Empresa: …» |
| Férias | `ferias` | Mesmo cadastro; alimenta o calendário da empresa |
| Desligamento | `desligamento` | Acesso também por Voz do Time → Pesquisas |
| Denúncias | `denuncias` | Lista por empresa; mensagens e status como no portal |
| Sugestões | `sugestoes` | Lista por empresa; status como no portal |

### 7.7 Voz do Time (admin)

#### 7.7.1 Pesquisas / Mapeamentos (`/admin/survey-templates`)

**Acesso:** `survey_templates` (item «Pesquisas» também aparece com `desligamento`). **Páginas:** `Admin/SurveyTemplates/Index` («Mapeamentos»), `Create` («Novo mapeamento»), `Edit`, `Show`.

| Campo | Regra |
|-------|-------|
| Título, descrição | título obrigatório (255) |
| Seções (dimensões) | ao menos uma; título obrigatório |
| Perguntas | ao menos uma por seção: enunciado, inversão (`reverse_score`), peso (0–100), escala (`frequency` ou `agreement`) |
| Ativo | só na edição |

**Regras de versionamento** (`SurveyTemplateLock`, `SurveyTemplateVersioningService`):

- Depois que uma campanha começa a coletar (no instrumento V11, depois que é aberta), texto, dimensão, polaridade, escala, peso e ordem **não mudam no lugar**: a alteração vira nova versão do template.
- No início da campanha, a matriz do template é congelada em `survey_instrument_versions` (`SurveyInstrumentVersionResolver`), reutilizando a versão existente quando a matriz (hash) coincide.
- O instrumento V11 entra pelo comando `nr1:import-instrument-v11` como o template «Talents NR-1 (39 itens)» (idempotente; renomeia o template que ainda estiver com o nome anterior «Talents NR-1 V11 (39 itens)» e troca a descrição antiga «Instrumento Talents NR-1 V11: …» por «Instrumento Talents NR-1: …» (só se ainda for o texto antigo), sem mexer no conteúdo nem nas versões; recusa se a matriz diferir de um template travado) e nasce com polaridade **pendente de homologação** (liberada por `nr1:accept-polarity`).

A lista também mostra, em acordeões, o roteiro fixo de Feedback e o roteiro da Pesquisa de Desligamento (somente leitura).

#### 7.7.2 Mapa de Propósito (`/admin/mapa-proposito`)

**Acesso:** `companies`. **Página:** `Admin/PurposeMap/Show` (`PurposeMap/DashboardPanel`).

- Dashboard por empresa com as respostas abertas da campanha (9.5) e temas extraídos.
- «Analisar» (`POST /admin/mapa-proposito/analisar`) dispara `GeneratePurposeMapThemesJob`: temas por IA (Mia) quando configurada; senão, por frequência de palavras (`PurposeMapThemeAnalyzer`).
- Resultados em `/admin/mapa-proposito/resultados`.

#### 7.7.3 Canal de denúncias e Sugestões

Ver 7.6 e 9.3/9.4.

### 7.8 Calendário estratégico, avisos e notícias

#### 7.8.1 Calendário estratégico (`/admin/calendario-estrategico`)

**Acesso:** `strategic_calendar`. **Páginas:** `Admin/StrategicCalendar/Index`, `Create`, `Edit`.

| Elemento | Regra |
|----------|-------|
| Tipos (`StrategicCalendarItemKind`) | Evento, Ritual, Aniversário |
| Origem (`StrategicCalendarSource`) | Talents (criado pela consultoria) ou Empresa (criado no portal) |
| Público | Uma ou várias empresas (`CompanyAudienceMultiSelect`, tabela `strategic_calendar_item_company`) |
| Datas | Data única ou intervalo (`DateRangeFields`) |
| Recorrência (`StrategicCalendarRecurrence`) | Semanal, Quinzenal, Mensal, Anual; ocorrências expandidas na leitura (`StrategicCalendarOccurrenceExpander`) |
| Anexos | Vários arquivos por item, com download e exclusão |
| Mudança de data | Arrastar (`PATCH …/{item}/data`) ou mudar a data de início ou de fim no formulário de edição publica o aviso «data alterada» às empresas do público, no lugar do genérico «Calendário atualizado» (um aviso por empresa) |
| Temas mensais | Janeiro Branco, Fevereiro Laranja, Março Azul-claro, Abril Azul, Maio Amarelo, Junho Vermelho, Julho Amarelo, Agosto Dourado, Setembro Amarelo, Outubro Rosa, Novembro Azul, Dezembro Vermelho (`strategicCalendarThemes.js`) |
| Mistura de fontes | Tarefas com prazo e férias (`StrategicCalendarLeaveEnricher`) aparecem no calendário, com rótulos próprios |
| Filtro | Por tipo, por empresa e por origem («Ambas» / «Talents» / «Empresa», parâmetro `agenda`, igual ao portal); os três combinam. Com origem específica, férias e afastamentos não aparecem (não pertencem a nenhuma das duas agendas) |
| Importação | `php artisan calendar:import-csv` (export de agenda) |

#### 7.8.2 Avisos às empresas (`/admin/avisos`)

**Acesso:** `strategic_calendar` para criar e listar avisos manuais. **Páginas:** `Admin/Notices/Index` («Avisos às empresas») e `Create` (empresa, título até 255, corpo até 5.000). O sino (abrir, marcar lido, marcar todos, excluir, excluir todos, recentes) não exige permissão de módulo. Catálogo de eventos automáticos em 12.1.

#### 7.8.3 Notícias (`/admin/noticias`)

Feed externo por categoria (`NewsCategory`: RH, Empreendedorismo, Contabilidade, Saúde, Tendências, Lançamentos, Datas importantes, Eventos), com cache, exibido no drawer do topo. Também em `/client/noticias`.

### 7.9 Tarefas (`/admin/tarefas`)

**Acesso:** `tarefas` (reordenar quadros e partilhar cartões exigem `tarefas:edit`). **Páginas:** `Admin/Tasks/Boards/*` e `Admin/Tasks/Processes/*`.

#### 7.9.1 Conceitos

| Conceito | Tabela | Descrição |
|----------|--------|-----------|
| Processo-modelo | `task_process_templates` | Modelo reutilizável com listas e cartões-modelo (nome, slug, descrição, cor, ativo) |
| Lista-modelo | `task_template_lists` | Nome, visibilidade padrão (interna/empresa), permitir que a empresa solte cartões |
| Cartão-modelo | `task_template_cards` | Título, descrição, visibilidade padrão, prazo relativo em dias |
| Quadro | `task_boards` | Interno da Talents ou por empresa (instanciado de um processo) |
| Lista | `task_lists` | Coluna do quadro, com visibilidade e cor |
| Cartão | `task_cards` | Tarefa com membros, labels, checklists, anexos, comentários, datas e recorrência |

#### 7.9.2 Telas e navegação

| Tela | Rota | Conteúdo |
|------|------|----------|
| Tarefas (tela única) | `/admin/tarefas/quadros` e `/admin/tarefas/quadros/{board}` | Todos os quadros na mesma tela, empilhados e recolhíveis, em grupos: «Favoritos» primeiro, depois «Quadros internos» e «Quadros por empresa» (cada quadro aparece uma vez), na ordem definida pela reordenação. Topo fixo (`TaskBoardsNav`): busca por nome do quadro, empresa ou descrição; atalhos para pular até cada quadro (Ctrl/Cmd+clique abre a rota do quadro em outra aba); «Expandir todos» / «Recolher todos»; «Ordenar» (arrastar dentro de cada grupo, com `tarefas:edit`); «Novo» (novo quadro interno, ativar processo, modelos de processo). Cada quadro (`BoardSection`) tem um cabeçalho de uma linha (`BoardHeader`; no celular rola na horizontal): chevron para recolher/expandir, nome (renomear), favoritar, selo Interno/empresa, «Ver descrição», membros + Convidar (quando o conteúdo já carregou), Partilhar com empresa (quadro interno, com resumo de quem da empresa terá acesso antes de confirmar), «Acesso da empresa» (quadro de empresa: `CompanyAccessPanel`, somente leitura — status do módulo Tarefas e a regra que o define, usuários da empresa com papel, nível em Tarefas, situação Ativo/Convite pendente/Inativo, data do último convite, se acessam este quadro e por quê, contato principal, aviso quando ninguém tem acesso com atalho para Acessos da empresa, «Reenviar convite» e «Editar permissões» para quem tem a permissão de empresas), e, expandido, Ver arquivados e Kanban/Lista; menu «⋯» com renomear, cor de capa e excluir quadro (com confirmação). Recolhido, mostra um resumo em uma linha (listas, cartões por lista, % concluídos, atrasados, próximo prazo), calculado no servidor sem carregar cartões. Expandido, mostra o Kanban completo (`KanbanBoard`) ou a Lista; com alguma lista acima de 4 cartões, o Kanban tem altura máxima (70% da janela, a partir de 640 px) e as colunas rolam por dentro; o quadro rola na horizontal. Estado inicial: favoritos e o último quadro usado expandidos, os demais recolhidos; a escolha de cada quadro (expandido/recolhido e Kanban/Lista) fica guardada por usuário no navegador. Em `/quadros/{board}` o quadro pedido abre expandido e a tela rola até ele (links, notificações e favoritos seguem valendo). Carregamento sob demanda: a página traz a lista com os resumos e o conteúdo só do último quadro usado; o de cada quadro expandido é pedido quando ele chega perto da área visível, por recarga parcial do Inertia (prop `boardPayloads`, ids no cabeçalho `X-Task-Boards`, no máximo 12 por pedido, só ids que o usuário pode ver), com esqueleto enquanto carrega. Cartão: etiquetas com nome, prazo, recorrência, progresso do checklist, comentários, anexos, membros e «Ver descrição» (oculta por padrão); edição completa no `CardModal` |
| Novo quadro interno | `/admin/tarefas/quadros/create` | nome, descrição, cor |
| Ativar processo para empresa | `/admin/tarefas/quadros/ativar` | escolhe empresa e processo; cria quadro da empresa (`InstantiateProcessTemplateForCompany`). Ao escolher a empresa, mostra quantos usuários terão acesso (administradores ativos da empresa; usuários comuns só como membros) e que nenhum e-mail é enviado: ativar processo e partilhar cartões não disparam e-mail; o acesso ao portal vem do convite enviado no cadastro da empresa (contato principal) e no cadastro de cada usuário |
| Processos | `/admin/tarefas/processos` | «Modelos de processo»: criar, editar listas e cartões-modelo, ativar |

#### 7.9.3 Regras do cartão

| Regra | Detalhe |
|-------|---------|
| Visibilidade do cartão (`TaskCardVisibility`) | `internal` (só Talents), `company` (aparece no portal), `inherit` (segue a lista) |
| Visibilidade da lista (`TaskListVisibility`) | `internal` ou `company` |
| Cartão visível ao portal | Regra única em `PortalTaskAccess` (listagem, resumo, conteúdo sob demanda, modal, ações e «Tarefas» da Home). Cartão não arquivado, em lista e quadro não arquivados, visibilidade `company`/`inherit` (`internal` nunca aparece, nem atribuído), e: o cartão é da empresa (`company_id` da empresa, em lista `company` ou `internal`); **ou** não tem `company_id`, está numa lista `company` e o usuário é membro do cartão (atribuído). Cartão sem `company_id` nunca aparece só por estar em lista `company`: num quadro interno compartilhado com várias empresas, vazaria entre elas. `company_user` fora dos membros do quadro vê só os cartões em que é membro |
| Quadro no portal | Quadro da empresa (para o administrador da empresa); **ou** o usuário é membro (convidado) do quadro; **ou** há pelo menos um cartão visível a ele. Quadro interno sem nada disso não é listado. Membros mostrados no portal: só quem está atribuído a cartões visíveis (nome, sem e-mail), nunca a equipe inteira do quadro |
| Empresa mover cartão | só para lista `company` com `allow_company_drop_in` |
| Membros (`TaskBoardMemberRole`) | Dono, Editor, Comentarista, Leitor. O que o usuário do portal (administrador ou usuário da empresa) faz num cartão visível depende, cartão a cartão, da **atribuição** e do papel, sempre cruzado com a permissão do módulo `tarefas` (vale o mais restritivo; sem `tarefas:edit` não edita nem atribuído). **Atribuído ao cartão** (membro do cartão), seja qual for o papel no quadro, inclusive Leitor e Comentarista: edita título, descrição, datas e conclusão, cria, edita e marca itens das checklists existentes, anexa e remove anexos, comenta e move o cartão para listas da empresa que aceitam cartões; vale só para aquele cartão. **Não atribuído:** Dono e Editor fazem o mesmo; Comentarista só comenta; Leitor só lê; quem vê o cartão sem ser membro do quadro só comenta. Pelo calendário (visão de toda a empresa), só o convidado do quadro como Leitor ou Comentarista não atribuído ao cartão fica impedido de concluir; o atribuído e quem não é membro do quadro concluem. O portal nunca arquiva, exclui, muda a visibilidade do cartão, atribui ou remove membros do cartão, convida membros, partilha nem cria checklists, listas ou quadros. Ações do portal ficam no log de atividade do quadro (`task_activity_logs`) com o autor |
| Empresa do cartão e dos membros | pelos vínculos, nunca pela última empresa escolhida (14/12/2026): no admin, um cartão sem empresa só assume uma quando os vínculos ativos de todos os membros apontam para uma única (quem administra duas não define nenhuma; a escolha é manual); em cartão de uma empresa, continua membro quem tem vínculo ativo nela |
| Recorrência (`TaskCardRecurrence`) | Diária, Semanal, Mensal, Anual, com data de término; ao concluir, o próximo cartão é criado (`DuplicateTaskCardForRecurrence`) |
| Checklists | vários por cartão; itens com descrição, prazo e responsável; reordenação |
| Comentários | até 10.000 caracteres, com menções (notificação `TaskCommentMentionNotification`) |
| Atribuição | notificação `TaskCardMemberAssignedNotification` |
| Arquivar / restaurar | cartões e listas |
| Atividade | trilha em `task_activity_logs` (`LogTaskActivity`) |
| Lembrete | job diário às 08:00 (`RemindUpcomingTaskDueDatesJob`) com `TaskDueReminderNotification` |
| Partilhar cartões | `POST …/partilhar-cartoes` associa à empresa **todos** os cartões ativos sem `company_id` do quadro (de qualquer lista, e troca `internal` por `company`), que passam a ser vistos pelo administrador da empresa; também `php artisan tasks:share-board-cards` (`--dry-run` mostra quantos) |

### 7.10 Financeiro (`/admin/financeiro`)

#### 7.10.1 Resumo (`/admin/financeiro`)

**Acesso:** `financeiro_resumo`. **Página:** `Admin/Finance/Dashboard`. Períodos 30 dias, 90 dias, 12 meses e Tudo. Cartões de entradas e saldo (`FinanceCashflowMetrics`, que também alimenta a Home), Próximos vencimentos, Vencidos, Vendas recentes, total de **perda assumida** de comissões no período e link «Ver comissões pendentes» (abre Comissões com o filtro Pendentes).

#### 7.10.2 Vendas (`/admin/financeiro/vendas`)

**Acesso:** `financeiro_vendas`. **Páginas:** `Admin/Finance/Sales/Index`, `Form`, `Show`.

| Item | Regra |
|------|-------|
| Origem | Conversão de proposta (7.2.1) ou venda avulsa (`POST /admin/financeiro/vendas`, `ProposalSaleConversionService::createManual`) |
| Campos da avulsa | cliente (obrigatório), CNPJ, e-mail, telefone, vendedor, total (R$), forma de pagamento (PIX, Boleto, Cartão), nº de parcelas |
| Edição | cliente, contatos, vendedor, data da venda, observações; salvar com impacto no saldo pede confirmação |
| Status da venda | `aberta`, `parcial`, `quitada`, `cancelada` |
| Parcelas | `pendente`, `pago`, `cancelado`; parcelas canceladas não entram no total nem no status (todas canceladas → «aberta») |
| Parcela | editar vencimento, valor, método e status (`PATCH /admin/financeiro/parcelas/{id}`); registrar pagamento com comprovante (`…/pagamento`, `…/comprovante`) |
| Exclusão | bloqueada se a venda tem pagamento de comissão registrado |
| Detalhe | blocos Comissão (status, histórico, pagar) e Parcelas/cobranças |
| Código | `VENDA-…` pesquisável (`CommercialCodeSearch`) |

#### 7.10.3 Comissões (`/admin/financeiro/comissoes`)

**Acesso:** `financeiro_comissoes`. Pagar antes do recebimento e assumir devolução como perda exigem também `financeiro_comissoes_adiantamento` (ação Criar; «Financeiro · Comissões · Pagar antes do recebimento»), que o Owner tem por padrão e os demais recebem em Configuração → Equipe (não vem do grant legado `financeiro`). **Página:** `Admin/Finance/Commissions/Index`.

| Regra | Detalhe (fonte única: `CommissionPayoutCalculator`) |
|-------|-------------------------------------------------------|
| Teto | `round(percentual × soma das parcelas não canceladas)`; recalculado quando o total da venda muda |
| Pago | pagamentos ativos − devoluções registradas (valor líquido com a colaboradora) |
| Liberável | `floor(percentual × valor recebido) − pago`, nunca negativo nem acima do saldo; venda quitada libera `teto − pago`. Continua como indicador para todos |
| Pagamentos | vários por comissão. Sem a permissão de adiantar: até o liberável. Com ela: até o **saldo** (`teto − pago`), independentemente do recebido; nunca acima do teto |
| Adiantamento | a parte acima do liberável exige confirmação explícita no modal («Você está pagando R$ X acima do que o cliente já pagou. Se o cliente não pagar, esse valor deverá ser devolvido pela colaboradora.») e campo de observação; o servidor recusa sem `confirm_advance`. Fica em `commercial_commission_payments.advance_cents` |
| Adiantado em aberto | `max(0, min(pago, teto) − ganho)`, ganho = `floor(percentual × recebido)` limitado ao teto (venda quitada = teto); diminui sozinho quando o cliente paga |
| Devolução (teto abaixo do pago) | parcela cancelada depois do repasse: devolução pendente = `pago − teto` (`origin = ceiling_drop`), criada no recálculo, com aviso `commission_refund_due`; nada vira perda automaticamente. Se o teto voltar a cobrir o pago, a parte pendente é cancelada automaticamente (com registro) |
| Cobrar devolução | cliente que não pagou: ação manual sobre o adiantado em aberto ainda não cobrado, com justificativa obrigatória (`origin = client_default`), aviso `commission_refund_due`. Se o cliente pagar depois, a cobrança pendente é cancelada automaticamente |
| Registrar devolução | total ou parcial, com conta ativa e data; entra no saldo da conta (`FinanceBankAccountBalance`), **não** entra em `FinanceCashflowMetrics`, e reduz o pago |
| Assumir como perda | total ou parcial da devolução pendente, justificativa obrigatória; aviso `commission_loss_assumed`. Exige `financeiro_comissoes_adiantamento` |
| Histórico e auditoria | `commercial_commission_refunds` + `commercial_commission_refund_entries` (devolvido, perda, cancelado; autor, data, conta). Em `finance_audit_logs`: cada pagamento (`commission_payment` ou `commission_payment_advance`, liberável no momento → valor, autor, observação), cobrança, devolução e perda |
| Status | `a_pagar`, `parcial`, `paga` |
| Conta bancária | cada pagamento exige conta ativa e gera uma **conta a pagar já baixada** (origem comissão) que reduz o saldo; esse lançamento fica travado em Contas a pagar (sem editar, pagar, excluir ou mudar data) |
| Desfazer | só o último pagamento pode ser excluído (exclusão lógica com autoria, `DeleteLatestCommissionPayment`), desfazendo a conta a pagar vinculada; bloqueado quando a comissão já tem devolução registrada ou perda assumida |
| Legado | pagamentos antigos aparecem como «sem conta (legado)», sem movimento retroativo. Comissões que já estavam acima do teto com o aviso antigo de perda (`loss_notified_at`) continuam como perda assumida e não viram devolução |
| Filtros | Pendentes (a pagar + parcial), **Devoluções pendentes** (`status=devolucoes`) e os status |
| Cartões do topo | **Saldo da comissão** (Σ teto − pago, com «R$ X aguardando recebimento» = saldo − liberável), **Liberável agora**, **Adiantado em aberto** (com atalho para as devoluções pendentes) e **Pagas (filtro atual)** (com a perda assumida); respeitam os filtros e usam os mesmos totais do Resumo do Financeiro |
| Linha | sob o status, sempre visível: «Adiantado: R$ X, aguardando o cliente pagar», «Aguardando recebimento de R$ X» (total da venda − recebido) e «Devolução pendente: R$ X». Sem a permissão de adiantar e sem liberável, «Registrar pagamento» fica bloqueado (`aria-disabled`, focável) com o motivo num tooltip (`aria-describedby`; hover, foco ou toque; Esc fecha) |
| Linha expandida | resumo (total da venda, recebido, % recebido, teto, pago, liberável, adiantado, devolução pendente), parcelas pendentes com vencimento e valor (vencida = antes de hoje, em destaque), devoluções com histórico e ações, e pagamentos |
| Mensagens | «O valor liberável agora é R$ X; o restante depende do recebimento da venda.» (sem permissão); «O valor não pode passar do saldo da comissão: R$ X.»; limites de cobrança e devolução com o valor |
| Observações | `PATCH …/{commission}` (até 2.000) |
| Fluxo de caixa | pagamento e devolução de comissão **não** entram em `FinanceCashflowMetrics` (o Resumo segue só com entradas) |
| Resumo do Financeiro | «Comissões a pagar» com liberável e adiantado em aberto; «Perda assumida (comissões)» no período; «Devoluções de comissão pendentes» com atalho para o filtro |
| Saneamento | `php artisan commercial:recalculate-sale-statuses` (dry-run por padrão; `--apply` grava) realinha status, totais e tetos de dados antigos |

#### 7.10.4 Contas bancárias (`/admin/financeiro/contas-bancarias`)

**Acesso:** `financeiro_contas_bancarias`. CRUD (nome, tipo `FinanceBankAccountType`: Corrente, Poupança, Caixa, Outra; saldo inicial; ativa) e **Transferir entre contas** (`POST …/transferir`, gera `finance_bank_transfers`).

Saldo atual (`FinanceBankAccountBalance`) = saldo inicial + recebimentos manuais pagos na conta + parcelas pagas na conta + transferências recebidas + devoluções de comissão registradas na conta − contas a pagar pagas na conta − transferências enviadas. Pendentes não movimentam saldo.

#### 7.10.5 Contas a pagar (`/admin/financeiro/contas-a-pagar`)

**Acesso:** `financeiro_contas_a_pagar`. Campos: título, valor, vencimento (só o dia, de 01/01/2000 a 31/12/2100: `FinanceDueDate` no servidor e `min`/`max` no campo), conta bancária (obrigatória), status (`FinancePayableStatus`: pendente, pago, cancelado) e recorrência mensal (nº de meses; vencimentos sem transbordar o fim do mês, `MonthlyRecurrenceDates`). «Registrar pagamento» pede conta e forma de pagamento e a data efetiva (`PaymentDateFields`). Lançamentos de origem comissão ficam travados.

#### 7.10.6 Contas a receber (`/admin/financeiro/contas-a-receber`)

**Acesso:** `financeiro_contas_a_receber`. **Página:** `Admin/Finance/Receivables/Index`, com abas Pendentes, Recebidas, Todas.

| Regra | Detalhe |
|-------|---------|
| Ledger unificado | parcelas de venda + recebimentos manuais numa lista só, montada em SQL (`UNION ALL`), ordenada e paginada no banco (`FinanceReceivableLedger`) |
| Ordenação | por vencimento (sem data no fim) ou por data de recebimento (pendentes no fim) (`FinanceListSort`) |
| Receber | modais «Receber parcela» e «Receber conta», com conta bancária obrigatória e data efetiva |
| Data de pagamento | editável depois da baixa (`ChangeFinancePaymentDate`): muda só `paid_at`, sem mexer em valor, conta, status ou comprovante; toda alteração fica em `finance_audit_logs` |
| Datas e fuso | vencimento de conta manual e de parcela (criar e editar): só o dia, de 01/01/2000 a 31/12/2100 (`FinanceDueDate`; `min`/`max` no campo); a data de recebimento informada é o dia no calendário de São Paulo e grava 00:00 desse dia (`FinancePaymentDate`) |
| Retorno à lista | após salvar, volta à lista com a mesma busca, aba, ordenação e página (`FinanceListReturn`) |
| Avisos | parcela paga gera aviso «parcela paga»; o comando `commercial:notify-overdue-installments` (diário, 08:15) cria «parcela vencida» uma vez por parcela |

#### 7.10.7 Formas de pagamento (`/admin/financeiro/formas-pagamento`)

**Acesso:** `financeiro_formas_pagamento`. CRUD simples (nome, ativa), usado na baixa de contas e na proposta.

#### 7.10.8 DRE gerencial (`/admin/dre`)

**Acesso:** `financeiro_dre` (`view`, `edit`, `validate`), incluído no perfil «Administrador Talents» (`super_admin` no vínculo `talents`, ou seja, todo membro da Equipe, Owner ou não): acesso total sem concessão, derivado em tempo de execução (`AdminPermissionModule::includedInTeamProfile()`, sem gravar em `admin_user_permissions`); em Configuração → Equipe a linha aparece marcada e travada, com «incluído no perfil». Só na Talents: fora de `TenantModules::ROUTES`, responde 404 na PASSEG; usuários de empresa recebem 403. **Menu:** item próprio «DRE», logo depois do grupo Financeiro (não é subitem). **Página única:** `Admin/Finance/Dre/Index`; as URLs antigas `/admin/financeiro/dre[/lancamentos|contas|exportar/*]` redirecionam com 301. É uma visão gerencial da operação da própria Talents, por lançamento manual, sem ligação com vendas, contas a pagar ou comissões; não é o DRE legal (art. 187 da Lei 6.404/76). Nota exibida na tela, no PDF e no Excel: «DRE gerencial: inclui investimentos e pró-labore como linhas próprias».

**Estrutura (ordem fixa, `DreGroup`):** (+) Receitas − Devoluções − Impostos = **Receita líquida** − Custos = **Lucro bruto** − Despesas administrativas = **Lucro 1** (operacional) − Investimentos = **Lucro 2** − Despesas da diretoria = **Lucro líquido**. Não há IR/CSLL nem resultado financeiro (juros e tarifas entram em Despesas administrativas).

**Página:** sempre sobre um mês, com os tokens e componentes do design system (`resources/css/dre.css`, só `--ui-*`). Cabeçalho fixo com «DRE gerencial», situação do mês (Aberto/Fechado), mês e ano com setas ‹ ›, o alternador «Mês | Acumulado do ano | Mesmo mês do ano anterior» (no «Ver DRE»), o botão «Lançar valores» (só com `edit`; no lançamento vira «Ver DRE») e o menu «Mais»: Exportar PDF, Exportar Excel, Plano de contas (`edit`), Importar planilha (`edit`), Histórico e Fechar/Reabrir mês (`validate`). No modo «Lançar valores», o cabeçalho também mostra «Importar planilha».

- **Ver DRE** (grade de 12 colunas): faixa de destaque com o lucro líquido do período em número grande, margem líquida e variação sobre a base do alternador (seta e cor), e três indicadores com a minitendência dos últimos 6 meses (receita líquida, margem bruta, peso dos impostos); os demais em «Mais indicadores», recolhido; «—» sem lançamento. Depois, cascata do período (8 colunas) e «Para onde vai cada R$ 100 de receita» (4); o demonstrativo (Tópico, valor, % da receita, comparação, variação; tópicos expandem as contas, Receitas por linha de serviço; resultados em faixa, negativos em vermelho, fórmula num ícone; cabeçalho da tabela fixo ao rolar); por fim, evolução no ano (8) e receita por linha de serviço (4). «Ver ano inteiro» troca o demonstrativo pelos 12 meses, só leitura. No celular a ordem é destaque, cada R$ 100, demonstrativo, cascata, evolução e linhas; cascata e evolução rolam dentro do próprio quadro; «% da receita» vai sob o valor e a coluna de comparação fica oculta.
- **Gráficos** (ApexCharts; dados de `DreChartData`, só a partir do `DreReportBuilder`, inclusive o resumo mês a mês `DreReportBuilder::monthly`): (1) cascata Receitas → Devoluções → Impostos → Receita líquida → Custos → Lucro bruto → Despesas adm. → Lucro 1 → Investimentos → Lucro 2 → Diretoria → Lucro líquido, deitada, com as deduções flutuando, rótulo curto em cada barra e título-resposta («R$ 106 mil de receita viraram R$ 26,1 mil de lucro»); (2) cada R$ 100 de receita bruta numa barra 100% (impostos e devoluções, custos, despesas adm., investimentos, diretoria, lucro), valores inteiros que somam 100; com prejuízo o lucro sai, a barra vira o total dos gastos com uma marca onde a receita acaba e o aviso «Prejuízo: os gastos superaram a receita em R$ X»; (3) evolução nos 12 meses, receita líquida em barras e lucro líquido em linha no mesmo eixo, mês escolhido em destaque e mês sem lançamento em branco (nunca zero); (4) receita por linha de serviço, da maior para a menor («Outras receitas» por último), com valor e %. Cascata, cada R$ 100 e linhas seguem o alternador (Mês ou Acumulado; «Mesmo mês do ano anterior» usa o mês). Cores só de tokens: resultados na marca, gastos em tons rosados e neutros, prejuízo no vermelho semântico, a mesma categoria com a mesma cor em todos; tooltip com o valor completo; resumo em texto para leitor de tela e «Ver dados» com a tabela; esqueleto até carregar; animação curta, desligada com movimento reduzido; período sem lançamento mostra «Lance os valores do mês para ver este gráfico».
- **Lançar valores:** só o mês escolhido, um cartão por tópico com um campo por conta (prefixo R$; Enter avança para o próximo campo), totais ao vivo (`utils/dreLive.js`; o servidor recalcula ao salvar) e um painel fixo ao lado com receita líquida, lucro bruto, lucro 1, lucro 2 e lucro líquido e o botão «Salvar» (no celular, barra inferior recolhível com o lucro líquido); estados «não salvo», «Alterações salvas» e erro discretos; aviso ao sair ou trocar de mês com valores não salvos; mês fechado trava os campos («Mês fechado — reabra para editar»).
- **Gavetas:** «Plano de contas» (tópicos, contas e linhas de serviço) e «Histórico» (paginado, 20 por página, filtros de valores, contas e fechamento; a criação do plano padrão aparece numa linha só, `DreHistory`).
- **Importar planilha** (`DreImportModal`, `DreImportController`, `App\Services\Dre\Import\*`; 17/12/2026): modal em três etapas, com JSON para o modal (sem recarregar a página até o fim).
  - **Envio:** ano dos lançamentos («Ano da planilha» por padrão, que lê a célula «Ano» do modelo; sem ela, o ano corrente), «Baixar modelo de AAAA» e a escolha do arquivo. Com valores não salvos na tela, pede para salvar ou descartar antes.
  - **Prévia (nada gravado):** contadores Novos, Alterados, Sem mudança, Ignorados e Com erro; erros por linha e célula, com ícone e a dica «Adicione a conta em Plano de contas e importe de novo» na conta inexistente; avisos (mês fechado); e a tabela «O que vai mudar» (linha, conta, mês, atual → novo, situação; no celular, mês, linha e situação ficam na célula da conta e o valor anterior sob o novo). Lista até 500 mudanças; os contadores são sempre completos. O ano pode ser trocado na própria prévia, que é refeita. «Confirmar importação (N)» só com algo a gravar.
  - **Resumo:** valores gravados (novos e alterados), sem mudança, ignorados e não importados por erro.
  - **Modelo** (`DreTemplateExporter`, `GET /admin/dre/importacao/modelo?ano=`): `.xlsx` com a aba «Lançamentos» (ano em B2; cabeçalho Grupo | Conta | Linha de serviço | Jan … Dez | Total (informativo), com fórmula que a importação ignora; mês fechado marcado «(fechado)»; uma linha por conta ativa na ordem do DRE, já com os valores gravados no ano, vazio onde não há lançamento; valores em R$; Grupo, Conta e Linha em cinza) e a aba «Instruções». Baixar e reimportar sem editar não muda nada.
  - **Leitura** (`DreImportReader`, `DreImportPlanner`):
    - arquivo `.xlsx` ou `.csv`, até 5 MB e 1.000 contas; a primeira aba que não é «Instruções»; o cabeçalho é achado nas 20 primeiras linhas;
    - conta casada por Grupo + Conta (e na receita também pela Linha de serviço), sem diferenciar maiúsculas, acentos, espaços extras e o sinal «(+)/(−)/(=)»;
    - conta inexistente, desativada, repetida ou ambígua é erro e nunca é criada; linha com qualquer erro fica inteira de fora; as linhas válidas são gravadas;
    - célula vazia não altera; zero explícito grava zero; número do Excel ou texto pt-BR (1.234,56 / 1234,56 / R$ 1.234,56); fórmula vale o resultado gravado pelo Excel (nunca recalculada no servidor); negativo, mais de 2 casas, acima de R$ 999.999.999,99 ou texto inválido é erro com «Linha N, Mês: …»;
    - mês fechado é ignorado com aviso (não reabre); linhas de resultado (Receita bruta/líquida, Lucro bruto, Lucro 1, Lucro 2, Lucro líquido, Total) e títulos de grupo são ignorados.
  - **Gravação:** a confirmação relê o arquivo guardado e refaz a prévia com o estado atual (não confia na tela) e grava só pelo `DreEntryWriter`, numa transação (tudo ou nada), com o histórico por valor (`dre_amount`) e uma entrada agrupada `dre_import` («Importação de planilha (AAAA): N valores alterados — arquivo X», no Histórico, filtro Valores). Mês fechado entre a prévia e a confirmação: ignorado na nova prévia. Reimportar a mesma planilha não grava nada.
  - **Segurança:** tipo real conferido (`.xlsx` = pacote com a pasta de trabalho, sem `vbaProject` nem tipo `macroEnabled`; `.csv` = texto sem bytes binários); `.xlsm` e demais com macro recusados; `.csv` lido como texto puro (célula com «=» é texto). O arquivo fica no disco privado do inquilino (`dre-imports/`), ligado ao usuário pela sessão, e é apagado ao confirmar, ao cancelar ou depois de 24 h (rotina `dre:prune-imports`, de hora em hora, em cada inquilino). Mensagens sem detalhe técnico.
- **Primeiro uso** (ano sem lançamentos): no lugar da faixa de destaque, três passos ilustrados (conferir as contas, lançar o mês, fechar o mês), sem gráficos.

Os números da tela vêm do `DreReportBuilder`, compostos para o destaque e a tabela por `DreView` e para os gráficos por `DreChartData`; o ano inteiro e o histórico chegam por recarga parcial da própria `/admin/dre`.

| Regra | Comportamento |
|-------|---------------|
| Cálculo | `DreCalculator` é a fonte única; subtotais, AV% e margens nunca são digitados nem gravados. Centavos inteiros; percentuais com 1 casa, meio para cima; base zero = «—» |
| Competência | o mês do lançamento é o de competência; exercício = ano civil; a tela mostra o mês e o acumulado (janeiro até o mês); o trimestre segue só nas exportações (`?modo=quarter`) |
| Contas | dentro dos 7 grupos fixos: criar, renomear, desativar; apagar só sem lançamentos. Plano padrão só pela ação «Criar plano de contas padrão» (nunca por migration) |
| Linhas de serviço | NR-1, Contratação, Direcionamento e outras; classificam só a receita (uma conta por linha); «Outras receitas» fica sem linha. Devoluções e impostos não são rateados |
| Lançamentos | um mês por vez, um campo por conta; valores positivos em pt-BR (1.234,56), vazio = 0, máximo R$ 999.999.999,99; gravação tudo ou nada e sem duplicar (`DreEntryWriter`) |
| Fechamento | mês fechado trava os lançamentos; reabrir exige `validate` e motivo de 10 caracteres ou mais |
| Auditoria | `finance_audit_logs` (`dre_*`): valor anterior e novo, contas, linhas, fechamento e reabertura com motivo; importação de planilha (`dre_import`, uma por importação, além do `dre_amount` de cada valor) |
| Importação | planilha `.xlsx`/`.csv` do ano com prévia antes de gravar; só grava pelo `DreEntryWriter` (mesmas validações, mês fechado ignorado, sem criar conta); idempotente; arquivo temporário privado, apagado em até 24 h |
| Percentuais | na tela, «% da receita» (sobre a receita líquida) e a variação sobre a coluna comparada; no PDF e no Excel, AV% e AH% (sobre o mês anterior no mês, ou o mesmo período do ano anterior) |
| Comparativos | mês × mês anterior; mês × mesmo mês do ano anterior; acumulado × acumulado anterior; base parcial é avisada |
| Indicadores | receita líquida; margens bruta, operacional, após investimentos e líquida; peso dos impostos (sobre a receita bruta); crescimento da receita no mês e no acumulado; participação por linha |
| Gráficos | cascata do período; cada R$ 100 de receita; evolução no ano; receita por linha de serviço; cada um com tabela equivalente («Ver dados») |
| Exportação | PDF e `.xlsx` do período, gerados no servidor a partir do mesmo relatório da tela (`DreReportBuilder`), sem gravar em disco; nome `dre-gerencial-AAAA-MM-a-AAAA-MM` |

### 7.11 Configuração

#### 7.11.1 Geral (`/admin/settings`)

**Acesso:** `settings`. **Página:** `Admin/Settings/Index`, com três blocos e botão de teste em cada um:

| Bloco | Campos | Teste |
|-------|--------|-------|
| Mia (IA) | provedor (`openai` ou `anthropic`), modelo, chave de API, chave de transcrição OpenAI (Whisper) separada, máximo de tokens (100–16.000), temperatura (0–2) | `POST …/ai/test` e `…/ai/test-transcription` |
| Mia (IA) → Provedor aprovado para dados de Feedbacks | status («Liberado: provedor · modelo» ou «Processamento por IA ainda não liberado», com o motivo), provedor que vai receber os dados (o provedor atual da Mia; «Demonstração local» só com `APP_ENV=local`), caixa «Confirmei contrato, retenção, região dos dados e não uso para treinamento deste provedor» (obrigatória), quem aprovou e quando, «Revogar aprovação»; «Limite mensal de IA por empresa» (empresas ativas com Feedbacks: usado no mês × limite, valor em reais, em branco = padrão R$ 50,00, zero bloqueia) | — (ver 9.8.3) |
| E-mail (SMTP) | host, porta, criptografia, usuário, senha, remetente (e-mail e nome), habilitado | `POST …/mail/test` (envia para um e-mail informado) |
| Sólides (Integração) | URL base, locale (`pt`), token, habilitado | `POST …/solides/test` |

Regras: segredos são criptografados com `APP_KEY` (`SafelyDecryptsAttributes` evita quebra se a chave mudar; `php artisan app:check-encryption` diagnostica). Com SMTP habilitado, os valores do banco substituem `MAIL_*` após o boot (`MailSetting::applyToRuntimeConfig`). A antiga `/admin/ai-settings` continua respondendo e leva ao mesmo conteúdo.

#### 7.11.1.1 Frases do dia (`/admin/frases-do-dia`)

**Acesso:** só o Admin Talents (Owner), pelo mesmo `admin.can:settings`; item «Frases do dia» no grupo Configuração. **Páginas:** `Admin/DailyQuotes/Index` (lista com carta, palavra, frase e status; «Nova frase», «Editar», «Excluir» com confirmação) e `Form`.

| Campo | Regra |
|-------|-------|
| Número da carta | obrigatório, inteiro ≥ 1, único («Já existe uma carta com este número.»); define a ordem do rodízio |
| Palavra | obrigatória, até 60 caracteres |
| Frase | obrigatória, até 500 caracteres |
| Ativa | padrão sim; só as ativas entram no rodízio |

Regras: a frase do dia (`MetamorfoseDailyQuote`, prop `dailyQuote`) é a carta ativa de posição `(dia do ano − 1) mod total de ativas`, em ordem de número, com o rótulo «Carta P de T», em que P é a posição da carta entre as ativas e T o total de ativas (o número da carta não entra no rótulo, porque pula quando há inativas). Sem cartas ativas, o bloco não aparece. A lista fica em cache até a próxima edição (cache separado por inquilino). A tabela nasce com as 52 cartas do Baralho da Metamorfose 2026 em cada banco; cada inquilino edita as suas (2.7).

#### 7.11.2 Equipe (`/admin/users`)

**Acesso:** `equipe`. **Páginas:** `Admin/Users/Index` («Equipe Talents») e `Form`.

| Campo | Regra |
|-------|-------|
| Nome, e-mail | obrigatórios; e-mail recebe convite |
| Ativo | sim/não |
| Comercial | `is_commercial` (aparece como vendedor) |
| Comissão | com/sem comissão e percentual fixo (`OptionalCommissionFields`) |
| Permissões | matriz módulo × ação (2.3) |
| Ações | reenviar convite, excluir |

#### 7.11.3 Revisores externos (removido em 04/12/2026)

A tela `/admin/revisores-externos`, o item «Revisores externos» do menu Equipe, o cadastro de organização aprovadora e o convite do revisor (`ExternalReviewerInvitationMail`) foram removidos com a revisão externa (capítulo 11). As contas e organizações cadastradas ficam no banco, sem uso.

#### 7.11.4 Empresa Talents (`/admin/empresa-talents`)

**Acesso:** `empresa_talents`. **Página:** `Admin/PlatformCompany/Edit` («Empresa Talents (CONTRATADA)»), com blocos Identificação, Representação legal nos contratos, Foro padrão e Termos comerciais padrão. Os dados aparecem nos PDFs de proposta e nos contratos.

#### 7.11.5 Processos e Certificados

Processos: ver 7.2.6. Certificados: link externo para o site de certificados (abre em nova aba).

### 7.12 Gestão de ponto (`/admin/ponto`)

**Acesso:** `rhid`. **Páginas:** `Admin/TimeClock/Index` e `Settings`. `/admin/rhid/*` redireciona para cá.

| Área | Conteúdo |
|------|----------|
| Painel | «Empresas com RHID», com métricas por empresa (`RhidAdminPortfolioMetricsService`) e estado vazio quando nenhuma empresa tem credenciais |
| Empresa em foco | Abas Aderência, Banco de horas, Justificativas, Equipe; últimas marcações; pessoas (ativas/inativas) |
| Justificativas | CRUD (`JustificationsCrudPanel`): pessoa, tipo, texto (2.000), início, fim, minutos diurnos e noturnos |
| Escala | configuração de horários (`punch-schedule`) e preferência de segundo intervalo de almoço por pessoa (em lote) |
| Espelhos | importação de PDF por pessoa e período, lote assíncrono, reprocessar, parse síncrono, download do arquivo |
| Relatórios | geração assíncrona na Control iD (`reports/start` → `status` → `download`) |
| Configuração | `/admin/ponto/companies/{company}/configuracao` (`PontoConfigPanel`): credenciais e teste de conexão |

Regras: credenciais RHID por empresa com senha criptografada; toda chamada auditada em `rhid_audit_logs`; importação automática do dia fechado às 00:30 (`rhid:import-closed-day`). Detalhes de análise no módulo do portal (9.15).

### 7.13 Direcionamento Estratégico e Soluções NR-1 (sem item de menu)

| Tela | Rota | Acesso | Conteúdo |
|------|------|--------|----------|
| Direcionamento Estratégico | `/admin/metodologia` | `methodology` | Stepper da metodologia (`MethodologyStepper`) e templates recentes |
| Templates de satisfação | `/admin/methodology-templates` | `methodology` | CRUD: título, seções e perguntas (tipo, obrigatória, escala máxima) |
| Regras de Soluções NR-1 | `/admin/solucoes-nr1` | `methodology` | «Regras de recomendação por dimensão»: serviço, serviços elegíveis, texto consultivo, confiança (Alta/Média/Baixa), ativa, responsável comercial; botão «Revisar» marca a regra como revisada (8.12) |

Os templates de satisfação são vinculados à empresa no acordeão «Direcionamento Estratégico» do detalhe da empresa. A pesquisa pública `/satisfacao/{token}` existe, mas o módulo no portal do cliente está oculto (9.20).


---

### 7.14 Boas-vindas com vídeo e questionário de percepção

**Fluxo definitivo:** empresário (portal, modal do primeiro login ou link do empresário) e admins da Talents e da PASSEG veem o vídeo do empresário e respondem as 7 perguntas, sem seguir para a pesquisa NR-1; o colaborador, pelo link que o empresário compartilha, vê o vídeo do colaborador e responde a pesquisa NR-1 de 39 perguntas da campanha ativa.

Vale para os dois inquilinos, com a marca de cada um (logo e cor primária). Configuração em `config/perception.php` (vídeos, enunciados, perguntas, escala e piso do grupo mínimo); regras em `App\Support\Perception\*`. Separado do NR-1: não usa `surveys`/`survey_results`.

**Fluxo do empresário (modal no primeiro login, uma vez por usuário).**

- Quem vê: quem está no workspace da equipe interna em `/admin` (Talents e PASSEG, Owner ou não) e o Administrador da empresa (`company_admin`) no portal. O Usuário da empresa (`company_user`) não vê. Não aparece nas páginas públicas por token nem em `/nr1/jornada` (o modal só existe no `AdminLayout` e no `ClientLayout`).
- A prop Inertia compartilhada `welcome` vem preenchida enquanto o usuário não tem resposta em `perception_onboarding_responses`; o modal some só depois de salvar. Saiu no meio (fechou a aba, fez logout): reaparece no próximo acesso.
- Abertura: a página (dashboard do admin ou do portal) carrega normalmente e o modal abre ~400 ms depois, por cima. O overlay é translúcido (roxo bem escuro a 55% + `backdrop-filter: blur(4px)`, fade-in de 300 ms) e o dashboard continua visível ao fundo.
- Etapa 1: vídeo do empresário num modal centralizado (até 90vw × 90vh, cantos arredondados, fundo preto só dentro do modal; a proporção vem dos metadados do vídeo, então o vídeo vertical ocupa a altura do modal com largura proporcional). Botão «Assistir» (precisa do clique para tocar com som), controles nativos sem avançar além do já assistido (voltar é permitido), progresso discreto embaixo. A página pública dos colaboradores (sem dashboard atrás) mantém o preto em tela cheia: vídeo vertical inteiro no centro, laterais com o próprio vídeo ampliado, desfocado e escurecido; no celular em retrato ocupa a tela toda; com `prefers-reduced-motion`, laterais pretas, sem o vídeo de fundo. Falha de vídeo registra no console `[boas-vindas] falha no vídeo` com URL, código do `MediaError` e estados de rede. O poster aparece antes do «Assistir». Tela inicial: só logo da marca do inquilino em branco (`filter: brightness(0) invert(1)` só nesta tela, pois não há versão negativa; ~56 px no celular e ~80 px no computador, 32 px de respiro até o título), título e botão; sem logo, o nome em texto branco. Vale também para a página dos colaboradores. Se o vídeo não carregar ou não tocar: «Continuar para o questionário». Ao terminar (`ended`), crossfade para o questionário (escala 0,98 → 1).
- **Modal de sucesso** (empresário/admin e colaborador): só depois que o POST das respostas volta com sucesso. Em erro, o questionário fica na tela com as respostas, a mensagem e o botão «Tentar novamente» (também em falha de rede ou do servidor). Mesmo overlay translúcido; card de até 420 px com check verde (círculo de 88 px, cor de sucesso do sistema, traço desenhado em ~600 ms e leve escala de entrada; sem animação com `prefers-reduced-motion`), título «Respostas enviadas!», mensagem e botão «Continuar» na cor primária do inquilino. Empresário/admin: «Obrigado por responder! Suas respostas foram registradas.»; «Continuar» fecha e deixa o usuário no dashboard; fecha sozinho após 6 s. Colaborador: «Obrigado por responder! Suas respostas são anônimas e ajudam a empresa a melhorar o ambiente de trabalho.». Sem ESC nem clique fora; `role="dialog"`, `aria-modal`, foco no «Continuar», texto em `aria-live`. Recarregar não traz o modal de volta (a conclusão já está salva). Lógica em `utils/perceptionQuestionnaire.js` (`submitReducer`, `submitLabel`, `successAutoCloseMs`).
- Etapa 2: questionário do empresário. Enunciado «Considere os últimos meses e responda com base no que você percebeu na sua empresa.» e 7 perguntas, uma por dimensão (`demandas_sobrecarga`, `autonomia_organizacao`, `lideranca_gestao`, `seguranca_psicologica`, `relacionamentos_clima`, `esgotamento_saude_emocional`, `percepcao_organizacional`), com o termo da dimensão em destaque. Escala obrigatória: Nunca (1) · Raramente (2) · Frequentemente (3) · Sempre (4). «Enviar» só habilita com as 7 respondidas; o servidor recusa resposta faltando, fora de 1–4 ou com chave a mais.
- Uma pergunta por vez, com avanço automático ao escolher, «Voltar» e «Avançar», barra e contador «3 de 7». Opções em 4 botões grandes (lado a lado no computador, empilhados no celular), a escolhida na cor primária do inquilino; teclado: 1–4 escolhem, setas movem o foco, Enter escolhe.
- Diálogo `role="dialog"` com `aria-modal`, sem botão de fechar, sem ESC nem clique fora, foco preso; `prefers-reduced-motion` desliga as animações; legenda `.vtt` quando configurada.
- Gravação (`POST /boas-vindas`): admin do `/admin` grava com `company_id` nulo (não libera link). `company_admin` grava com a empresa do workspace ativo e, se a empresa ainda não tem link, libera o **link dos colaboradores** (o primeiro que concluir; os demais respondem o próprio fluxo, uma vez cada). Uma resposta por usuário no inquilino; envio repetido não duplica.

**Link dos colaboradores.**

- Um por empresa (`perception_employee_links`), com token aleatório de 48 caracteres. O banco busca pelo hash SHA-256; o token fica criptografado com a chave do inquilino só para ser mostrado de novo. O prefixo define o inquilino: `/colaboradores/{token}` na Talents e `/passeg/colaboradores/{token}` na PASSEG (token de um lado dá 404 no outro).
- Portal, Painel (9.1), só para `company_admin`: card «Convide sua equipe» com o link, «Copiar link», WhatsApp, e-mail (`mailto:`), QR code (SVG, com download), número de respostas, «Desativar» e «Gerar novo link». Antes da liberação, o card explica que é preciso concluir o questionário. Quem já respondeu em outro workspace e é `company_admin` de uma empresa ainda sem link vê «Liberar link». A empresa vem sempre do workspace ativo, nunca da requisição.
- Admin: Clientes › empresa › «Boas-vindas» (`/admin/companies/{company}/boas-vindas`, `admin.can:companies`; desativar e gerar novo link com `companies,edit`): link, QR, quem liberou e quando, número de questionários do empresário da empresa, número de respostas dos colaboradores e o resultado agregado.
- Desativar: o link para de responder (404). Gerar novo link: troca o token e reativa; o anterior deixa de funcionar.

**Fluxo do colaborador (página pública, sem login): vídeo do colaborador → pesquisa NR-1.**

- O colaborador recebe do empresário o link dos colaboradores (`/colaboradores/{token}`; `/passeg/colaboradores/{token}` na PASSEG), assiste ao vídeo do colaborador (`Perception/Employee`, só o vídeo, com a mesma regra de assistir sem avançar além do já visto) e segue, por redirecionamento do navegador, para a **pesquisa NR-1 de 39 perguntas** da campanha ativa da empresa, pela rota pública que já existe (`/pesquisa/{token}`, sem fluxo paralelo), que termina na tela de agradecimento dela (`Survey/ThankYou`). Sem vídeo configurado, o link vai direto para a pesquisa. A marca é a do inquilino e a página só mostra o nome da empresa.
- **O colaborador não responde mais as 7 perguntas.** A etapa saiu do fluxo, «Questionário em preparação» não aparece para ele e o `POST /colaboradores/{token}` responde 404 sem gravar. A tabela `perception_employee_responses`, as respostas já gravadas, a configuração das perguntas (`perception.employee.*`, ainda com textos provisórios) e o resultado agregado no admin continuam.
- **Campanha usada** (`PerceptionJourney::employeeState`): a mais recente da empresa com status ativo, dentro da janela e sem convite de uso único. Se a campanha tem links por público, o endereço é o do «Time» aberto; senão, o link geral. Havendo mais de uma, vale a mais recente.
- **Situações do link** (o colaborador vê um aviso simples, `Perception/EmployeeNotice`, nunca erro técnico):
  - campanha ativa e no período: vídeo → pesquisa; a resposta é gravada pela pesquisa (setor escolhido na pesquisa quando a empresa tem setores);
  - rascunho, em edição, ainda não iniciada, links por público sem «Time» aberto ou nenhuma campanha: «A pesquisa ainda não foi aberta» (avisaremos quando estiver disponível);
  - última campanha encerrada ou fora do período: «A pesquisa foi encerrada»;
  - só campanha por convite de uso único: «Esta pesquisa é por convite» (usar o convite individual);
  - NR-1 desligado na empresa: «A pesquisa ainda não foi aberta»;
  - link desativado, trocado, inexistente, de empresa inativa ou do outro inquilino: página «Link indisponível» com status 404.
- **Card «Convide sua equipe»** (portal, `company_admin`; e Clientes › empresa › Boas-vindas no admin): avisa antes de compartilhar quando a pesquisa não está aberta para quem abrir o link («A pesquisa ainda não está ativa; o link só funcionará quando a {Talents/PASSEG} liberar», por convite, encerrada). Com o NR-1 desligado na empresa, o portal não mostra o card. No admin, com a campanha aberta, o card diz qual campanha o link usa.
- Anonimato, grupo mínimo (`Nr1GroupPrivacy`), limite de envios e resposta única por dispositivo ou convite são os da pesquisa (`SurveyDuplicateGuard`); a página do link não pede nem guarda nada de quem a abre.

**Link do empresário (vídeo do empresário → 7 perguntas → agradecimento).**

- Um por empresa (`perception_owner_links`, mesma mecânica do link dos colaboradores: token de 48 caracteres, hash SHA-256, token criptografado só para exibir). Página pública `GET/POST /boas-vindas/{token}` (`/passeg/boas-vindas/{token}` na PASSEG; `Perception/Owner`), sem login; só expõe o nome da empresa e a marca do inquilino. Link desativado, trocado, inexistente, de empresa inativa ou do outro inquilino: 404. Envio com limite `public-perception-store`; leitura com `public-token-page`; respostas fora da escala 1–4, dimensão faltando ou sobrando são recusadas. Enquanto o enunciado ou uma pergunta do empresário tiver «PROVISÓRIO», abre a página «Questionário em preparação» e o POST dá 404.
- **O empresário não segue para a pesquisa NR-1** (nem pelo modal do primeiro login nem pelo link): termina no agradecimento «Obrigado por responder! Suas respostas foram registradas.» e, ao concluir, passa a ver a tela «Esta etapa já foi respondida». Os admins da Talents e da PASSEG também respondem só o vídeo e as 7 perguntas, no modal do primeiro login.
- **Uma conclusão por empresa e mês, no servidor.** `perception_owner_responses` (empresa, respostas, `video_completed`, mês) tem único (`tenant_key`, `company_id`, `completed_month`) e a gravação confere antes (`PerceptionOwnerResponses`). Sem `user_id`, IP ou data exata. Segunda visita ou segunda tentativa de envio no mês: «Esta etapa já foi respondida», sem gravar. No mês seguinte a empresa pode concluir de novo.
- **Agregação com o modal do primeiro login.** O modal (`perception_onboarding_responses`, uma por usuário) segue como está. Para a mesma empresa e o mesmo mês o empresário conta **uma vez**: «meses respondidos» une as duas origens por mês (a do link, no nível da empresa, vale sobre a do modal). O número «Questionários do empresário» do admin continua sendo a contagem do modal.
- **Público «Gestão» antigo.** Respostas já gravadas pelo empresário na pesquisa (`survey_audience_links` com público `gestao`, resposta sem setor) continuam valendo nos resultados; nenhum link novo desse público é criado.
- **Onde se gerencia.** Admin: Clientes › empresa › Boas-vindas, card «Link do empresário» (`admin.companies.perception.owner.*`; gerar, desativar e gerar novo com `companies,edit`). Portal: card «Link do empresário» no painel do `company_admin` (`client.owner-invite.*`, sempre a empresa do workspace ativo). Os dois com copiar, WhatsApp, e-mail, QR code (SVG) e contagem de conclusões.

**Vídeos.** Dois pontos configuráveis (`perception.owner.video` e `perception.employee.video`): MP4 H.264 + AAC com `faststart`, poster em JPG e legenda opcional. O do empresário é o final, o mesmo na Talents e na PASSEG (`public/videos/empresario-talents.mp4`, vertical 720×1280, 1 min 28 s, poster `empresario-talents.jpg`); `perception.owner.video_by_tenant` permite um vídeo próprio por inquilino (hoje vazio). Player vertical: no desktop até ~80vh de altura com largura proporcional, no celular a largura toda; controles nativos, `playsinline`, `preload="metadata"`, poster e som só depois do clique em «Assistir». O do colaborador (`public/videos/colaborador.mp4` e `colaborador.jpg`, antes da pesquisa NR-1) é o final, o mesmo na Talents e na PASSEG, no mesmo player vertical.

## 8. NR-1 — Gestão de riscos psicossociais

### 8.1 Objetivo e escopo

Apoiar a empresa cliente no gerenciamento dos fatores de risco psicossociais exigidos pela NR-1 (GRO/PGR), com uma pesquisa de percepção anônima, resultados agregados, interpretação técnica, plano de ação acompanhado e documentos versionados.

**A Talents fornece:** preparação da campanha, aplicação da pesquisa, resultados agregados, interpretação, proposta de plano de ação, relatório técnico integrado e serviços associados.

**A Talents não fornece:** classificação de risco ocupacional (matriz 4×4) nem declaração automática de conformidade legal. A classificação, quando houver, é feita no GRO/PGR pela organização e por seu prestador de SST. A aprovação documental da PASSEG não equivale, por si, à integração concluída ao PGR.

### 8.2 Regras de produto que não podem mudar

Estas regras vêm do Caderno V11 (§2) e valem para qualquer evolução:

1. A interface é a do dia a dia: nada de texto explicando o sistema ao programador nas telas do usuário.
2. Três opções visíveis ao cliente: Orientação NR-1 (sempre incluída) e Treinamento Online e Presencial para Time e/ou Líderes, contratáveis por público.
3. O colaborador vê apenas orientação, treinamentos liberados para seu público e o questionário; nunca resultados nem ofertas.
4. Resultados de percepção (escala 1–5) ficam separados da classificação ocupacional do PGR.
5. Todas as dimensões em atenção aparecem, sem limite de três.
6. «Outros Setores» é recalculado com as respostas originais, nunca por média de médias nem com supressão de respondentes do total.
7. A Talents sugere responsáveis e prazos; a empresa confirma ou altera; tudo fica no histórico com evidências.
8. Só dois documentos finais na V11: relatório executivo e relatório técnico integrado ao plano de ação.
9. A revisão e a publicação vivem dentro do Parecer, não como aba separada (8.9.6). Não há revisão externa: a revisão da PASSEG foi removida em 04/12/2026.
10. Resultados e documentos oficiais só ficam visíveis à empresa após a publicação.
11. Soluções comerciais só depois da publicação, por critério de pertinência, nunca venda automática por nota.
12. Sem matriz 4×4 no painel e sem selo automático de conformidade legal.

### 8.3 Jornada operacional

| Ordem | Ator | Evento e resultado | Onde no sistema |
|-------|------|--------------------|-----------------|
| 01 | Talents | Libera o mapeamento (template) para a empresa | Empresa → Mapeamentos disponíveis |
| 02 | Empresa ou Talents | Cria a campanha (template, título, período, status, grupo mínimo) | `/client/surveys/create` |
| 03 | Talents | Preenche elegíveis (modelo atual), links por público, convites e treinamentos contratados | Painel NR-1 → Campanha NR-1; telas de apoio do admin (8.10) |
| 04 | Colaboradores | Respondem pelo link ou QR do seu público, de forma anônima | `/pesquisa/{token}` ou `/nr1/jornada/{token}` |
| 05 | Sistema | Calcula resultados a cada envio e no recálculo | `SurveyResultCalculator` |
| 06 | Talents | Revisa dados (Revisão interna), propõe o plano de ação, gera a análise da Mia | Resultados, Plano de ação |
| 07 | Talents | Gera os documentos da rodada e confere as pendências | Parecer → Revisão e publicação |
| 08 | Talents | Publica a rodada; a empresa passa a ver resultados, plano e documentos | Parecer |
| 09 | Empresa | Confirma responsáveis e prazos, executa, registra evidências e eficácia; registra ciência e integração ao PGR | Plano de ação, Parecer |
| 10 | Sistema e Comercial | Libera recomendações de serviços e trata oportunidades | Plano de ação («Serviços que a empresa pode contratar»), Oportunidades |

### 8.4 Métodos, instrumentos e faixas

#### 8.4.1 Método da campanha (`survey_method_versions`)

| Código | Nome usado no produto | Características |
|--------|----------------------|-----------------|
| `production_v1` | Modelo anterior (COPSOQ, Laudo) | Campanha criada com qualquer template que não seja o V11; média Likert 1–5 com inversão por item; fluxo Laudo (Diagnóstico → Parecer → Publicar) |
| `talents39_v1` | V11 | Instrumento de 39 itens e 7 dimensões; índice agregado por soma; fluxo de revisão e dois documentos finais; jornada do colaborador |

Regras:

- O método da campanha nova segue o template (hook `creating` do model `Survey`, `Survey::methodCodeForTemplate`): o instrumento de 39 itens (código de instrumento `talents39`, template «Talents NR-1 (39 itens)»; a identificação é pelo código, não pelo nome) cria a campanha em `talents39_v1`; qualquer outro template, em `production_v1`. Quem grava o método explicitamente (seeders, testes) continua decidindo.
- Na criação (`/client/surveys/create` e, pelo admin, `/admin/companies/{company}/campanhas/criar`), o template V11 aparece no topo da lista e já vem selecionado quando está vinculado à empresa; sem ele, nada vem pré-selecionado. Os demais modelos aparecem como «(modelo anterior)» (só na lista; o título gravado não muda). Toda empresa nova, nos dois inquilinos, já nasce com os templates V11 ativos do inquilino vinculados (`CreateCompanyWithAdmin` → `CreateSurveyCampaign::currentInstrumentTemplateIds`); nas empresas antigas, o V11 entra pelo «Mapeamentos disponíveis» da ficha.
- O método nunca muda depois de criada a campanha, nem na edição (o model recusa a troca). Campanhas existentes ficam como estão: sem migration nem conversão de dados.
- `Survey::usesReviewFlow()` é verdadeiro só para `talents39_v1`; é ele que separa V11 e modelo anterior em todo o painel.
- A versão do instrumento é congelada na criação (`instrument_version_id`) a partir do template.

#### 8.4.2 Instrumento V11 (39 itens)

Fonte: `database/seeders/Talents39InstrumentData.php` (transcrição do Apêndice A do Caderno). Escala de frequência: Nunca (1), Raramente (2), Às vezes (3), Frequentemente (4), Sempre (5).

| Dimensão | Itens |
|----------|-------|
| Demandas e Sobrecarga | 6 |
| Autonomia e Organização | 5 |
| Liderança e Gestão | 6 |
| Relacionamentos e Clima | 6 |
| Segurança Psicológica | 6 |
| Esgotamento e Saúde Emocional | 5 |
| Percepção Organizacional | 5 |

Polaridade: enunciado **desfavorável** = escore direto (igual à resposta); enunciado **favorável** = escore invertido (6 − resposta). Texto, dimensão e polaridade dependem de homologação da responsável técnica; qualquer mudança exige nova versão do instrumento. Enquanto a polaridade não é aceita (`nr1:accept-polarity`), os documentos AEP/PGR da campanha não são liberados.

#### 8.4.3 Cálculo

| Elemento | Regra |
|----------|-------|
| Resposta bruta | 1 a 5 (obrigatória em todos os itens no envio) |
| Escore de sinalização | direto ou `6 − resposta`, conforme polaridade |
| Média por dimensão | soma dos escores válidos da dimensão ÷ respostas válidas dos itens da dimensão |
| Índice geral `talents39_v1` | soma dos escores orientados dos 39 itens ÷ respostas válidas, arredondado **meio para cima** em centésimos sobre a fração exata; a faixa é decidida **depois** do arredondamento (`Nr1PooledItemScore`) |
| Média `production_v1` | média ponderada Likert 1–5 com inversão por item (`Nr1Scoring`, `config/nr1.php`) |
| % favorável | itens positivos: Frequentemente + Sempre; itens desfavoráveis: Nunca + Raramente; sempre sobre a base válida da pergunta |
| % desfavorável | o inverso |
| Participação (adesão) | respostas completas ÷ elegíveis da campanha × 100; contagem de **pessoas**, não de respostas. Elegíveis só do card «Elegíveis cadastrados» da campanha no modelo atual (`SurveyCampaignRegistration::eligibleFor`); sem eles, e sempre no modelo anterior (cuja única fonte era o cadastro técnico, removido), a Adesão mostra só «N respostas», sem percentual nem barra. Nunca estimado |
| Benchmark por segmento | tecnologia 2,68 · saúde 2,92 · educação 2,80 · indústria 2,80 · padrão 2,80 (`segment_risk_benchmarks`); alerta com margem de 0,20 |
| Tendência | variação considerada relevante a partir de 0,25 (`trend_change_threshold`) |

Cortes das faixas (iguais nos dois métodos): até 2,33 = `green`; até 3,66 = `yellow`; acima = `red`.

#### 8.4.4 Rótulos das faixas (`Nr1BandLabels`)

O valor gravado em `survey_results.risk_level` é sempre `green|yellow|red`. Só o texto muda pelo método da campanha:

| Faixa | V11 (`talents39_v1`) | Modelo anterior |
|-------|----------------------|-----------------|
| `green` | Menor sinalização | Leve |
| `yellow` | Atenção | Moderado |
| `red` | Maior sinalização | Grave |

Os rótulos da V11 deixam claro que a faixa é percepção do questionário, não classificação de risco do PGR (aviso exibido no painel).

#### 8.4.5 Recálculo e manutenção

| Comando | Função |
|---------|--------|
| `nr1:recalculate` | Recalcula `survey_results` (COPSOQ/V11) |
| `nr1:audit-scoring` | Audita dimensões, `reverse_score` e distribuição |
| `nr1:diagnostic` | Diagnóstico do estado das pesquisas e respostas |
| `nr1:method-versions-report` | Lista instrumento e método por template e campanha (só leitura) |
| `nr1:import-instrument-v11` | Importa o instrumento V11 como template versionado «Talents NR-1 (39 itens)» e atualiza nome e descrição do template anterior (idempotente) |
| `nr1:accept-polarity` | Registra a homologação da polaridade |
| `nr1:generate-invites` | Gera convites de uso único (só o hash fica no banco) |
| `nr1:coarsen-completed-dates` | Reduz `completed_at` antigos ao mês (irreversível; exige `--force`) |
| `nr1:reconstruct-answers` | Reconstrói respostas a partir de `survey_responses` (estimativa estatística, não dado original) |
| `nr1:seed-profile-responses` | Insere respostas de perfil favorável/desfavorável (demonstração e testes) |
| `nr1:dedupe-engine-measures` | Lista (dry-run, padrão) ou unifica (`--apply`) medidas duplicadas no plano de ação (mesma campanha + dimensão normalizada, em qualquer origem: sugestão do motor e medida manual), com a mesma regra da ação «Unificar sugestões duplicadas» da tela (8.9.5); `--survey=` limita a uma campanha |
| `nr1:backfill-engine-measures` | Lista (dry-run, padrão) ou preenche (`--apply`) só os campos vazios do catálogo V11 (indicador, responsável sugerido, origem e justificativa do prazo) nas sugestões do motor de campanhas V11 ainda «A aprovar»; `--survey=` limita a uma campanha |

**Limpeza e backfill das medidas (8.9.5).** Os dois comandos só alteram o banco com `--apply` e sempre exportam o conteúdo completo (IDs, campos, eventos e evidências) para `storage/app/nr1-exports/` (fora do Git). `nr1:dedupe-engine-measures` aplica a regra única de `PsychosocialMeasureDeduplicator` (8.9.5): mantém, em cada grupo, a medida que saiu de «A aprovar» > a manual ou editada por pessoa > a com mais campos preenchidos > a mais antiga; só remove sugestão do motor intocada (sem evento com autor além da criação e da junção, «A aprovar», sem evidência), e a mantida recebe o evento «Junção de sugestões duplicadas» (sem autor, só com os IDs removidos; o conteúdo descartado fica no export). A ação descartada só entra no texto da mantida se ela mesma for sugestão intocada; senão, o texto não muda. **Requer decisão manual** (listado e nunca removido): medida manual, editada, confirmada ou com evidência que não é a mantida; o grupo inteiro fica assim quando nenhuma medida pode ser removida. Eventos existentes nunca são alterados. Em produção, a unificação se faz pela tela (8.9.5), sem comando no servidor. `nr1:backfill-engine-measures` grava um evento sem autor por campo («Preenchimento automático do catálogo»); o N da justificativa do prazo é a diferença em dias entre a criação e o prazo gravado.

O recálculo foi otimizado em 25× (PR #117), com teste de equivalência. O botão «Recalcular» também existe no painel (Talents e empresa com `pesquisas:edit`).

### 8.5 Confidencialidade e grupos pequenos

Política única em `Nr1GroupPrivacy`; toda saída por setor (painel, PDFs, exportações e IA) passa por ela.

| Regra | Detalhe |
|-------|---------|
| Grupo mínimo | `max(5, min_group_size da campanha)`. O model recusa gravar campanha com mínimo menor que 5 |
| Setor abaixo do mínimo | não aparece isolado; entra em «Outros Setores» |
| Outros Setores | recalculado sobre as respostas originais do grupo (`survey_group_results`, grupo `others`) |
| Supressão em cascata | se a soma dos setores ocultos ficar abaixo do mínimo, o menor setor visível também é ocultado, para que nenhum grupo saia por subtração |
| Composição | nomes dos setores agregados e `department_id` nunca vão no payload da empresa |
| Amostra total insuficiente | abaixo do mínimo, a empresa não vê setores nem número/participação: «Amostra insuficiente: com menos de N respostas, o número e a participação não são exibidos.» A Talents vê |
| Demografia | campanhas V11 não coletam faixa etária nem tempo de casa; antigas mantêm o dado, mas o painel gerencial não os exibe |
| Data da resposta | `completed_at` gravado só com o mês (início do mês) |
| Exportação da empresa | só agregada, sem linhas de resposta |
| Dado bruto | exportação CSV linha a linha só no admin, com `nr1_dados_brutos:view` e registro em `psychosocial_access_logs` |
| Comercial | vê só metadados e agregados de campanhas liberadas (`Nr1CommercialSerializer`, lista branca) |
| Auditoria de acesso | `psychosocial_access_logs` registra painel, download de documento, exportações, impressão do panorama e dado bruto |

### 8.6 Ciclo de vida da campanha

#### 8.6.1 Estados

| Campo | Valores | Efeito |
|-------|---------|--------|
| `status` | `draft`, `active`, `closed` | Só `active` aceita respostas |
| Janela | `starts_at`, `ends_at` | Antes do início: «não iniciada»; depois do fim: «encerrada» |
| `requires_publication` | `true` em toda campanha nova; `false` nas anteriores ao gate | Com `true`, a empresa só vê resultado após publicar |
| `published_at` / `published_by` | data e autor | Marca a campanha como Publicada |
| `requires_passeg_review` | sim/não | **Obsoleto desde 04/12/2026**: fica no banco, o código não lê nem grava; a publicação não depende dele |
| `uses_invitations` | sim/não | Ativa o convite único |
| `commercial_released_at` | data | Libera a campanha ao Comercial |
| `deleted_at` | soft delete | Campanha excluída e arquivada |

Selo de status no cabeçalho do painel: **Publicado** (verde), **Em revisão** (âmbar; rodada em revisão, alteração solicitada ou aprovada), **Em edição** (cinza); campanha que não exige publicação: **Ativa** ou **Encerrada**.

#### 8.6.2 Criação

`POST /client/surveys` (permissão `pesquisas`):

| Campo | Regra |
|-------|-------|
| Template | obrigatório; precisa estar liberado para a empresa |
| Título | obrigatório (255) |
| Início / fim | padrão: agora e +1 mês; fim ≥ início |
| Status | padrão `active` |
| Grupo mínimo | padrão 5; mínimo 5, máximo 1.000 |
| Setores | a empresa precisa ter **ao menos um setor ativo** (regra única em `CreateSurveyCampaign`, para portal, admin da Talents e /passeg): sem setor, recusa com «Não é possível criar uma pesquisa sem ao menos um setor cadastrado. Cadastre os setores da empresa e tente novamente.»; o formulário mostra o aviso no topo e desabilita «Criar», e, no modal «Criar nova pesquisa» (/nr1/empresas), a empresa sem setor fica clicável, com um ícone de alerta ao lado da contagem de campanhas: o clique abre o alerta «Cadastre um setor primeiro» (`alertdialog`, foco em «Cadastrar setores», «Agora não» ou Esc/clique fora fecham), e «Cadastrar setores» abre o modal de setores da empresa ali mesmo (JSON em `admin.companies.departments.index|store|update|destroy`, `companies:edit`); ao fechá-lo, a lista recarrega com a empresa liberada (no portal, a tela Setores). Campanhas existentes não mudam. |

Efeitos: gera `public_token` (UUID), congela a versão do instrumento, grava `requires_publication = true` e leva à tela da campanha.

#### 8.6.3 Gate de publicação (`SurveyPublicationGate`, middleware `survey.published`)

- Campanha que exige publicação: resultados, impressão, exportações, plano e documentos respondem 404 à empresa até estar «Publicada» (`allows` / `scopeVisible` / `isPublished` usam a mesma regra).
- «Publicada» = `surveys.published_at` preenchido **ou**, no modelo anterior (`production_v1`), parecer disponibilizado (`action_plans.admin_published_at`). Parecer salvo na V11 **não** libera a campanha.
- Campanhas anteriores ao gate (`requires_publication = false`) continuam visíveis como antes (decisão D9, sem backfill).
- Na V11, a publicação grava `published_at` pela rodada de revisão (8.11). No modelo anterior: botão «Publicar» do Laudo (`POST /admin/companies/{c}/surveys/{s}/publicar`) **ou** disponibilizar o parecer (grava `admin_published_at` e, se ainda nulo, `published_at`).
- Publicar dispara o aviso «relatório publicado» à empresa (sino e, com SMTP, e-mail).

### 8.7 Coleta pública

#### 8.7.1 Entradas

| Entrada | Rota | Regra |
|---------|------|-------|
| Link geral | `/pesquisa/{public_token}` | Vale enquanto a campanha não tem links por público |
| Link por público | `/pesquisa/{token do link}` | Públicos `time` (Time) e `lideres` (Líderes), com janela e liga/desliga próprios; com links por público, o link geral deixa de abrir (toda resposta tem público) |
| Jornada no painel | `/nr1/jornada/{token}/{campanha|minha-jornada}` | Só campanhas V11; mesma regra de abertura do link público |
| QR | `GET /client/surveys/{s}/audiencias/{link}/qr` | Mesmo destino do link do público |

Resolução do token: `SurveyPublicEntry`. Token inexistente → 404. Campanha inativa, não iniciada ou encerrada → tela «Pesquisa indisponível» (`Survey/Closed`). Na V11, link e QR só são mostrados à empresa enquanto a campanha e o link estão abertos.

#### 8.7.2 Tela do questionário (`Survey/Take`)

Blocos: Treinamentos para o seu grupo (só os contratados e liberados para o público), Objetivo, Sigilo, Como responder, Orientação NR-1 e as perguntas. Envio:

| Campo | Regra |
|-------|-------|
| `answers.{id}` | obrigatório para cada item, inteiro 1–5 |
| Setor | obrigatório quando a empresa tem setores cadastrados; precisa ser da empresa |
| Faixa etária / tempo de casa | aceitos só em campanhas que coletam demografia (não V11) |
| `invitation` | código do convite único, quando a política exige |
| `submission_key` | chave do envio para evitar duplo clique (a primeira resposta vale) |

Gravação em transação: consome o convite e cria `survey_responses` (com `session_token` aleatório, setor, público e mês de conclusão) e `survey_answers`. Limites: 30 envios/min por IP+token; páginas públicas com `throttle:public-token-page`.

#### 8.7.3 Envio duplicado (`config('nr1.collection.duplicate_policy')`)

| Política | Comportamento |
|----------|---------------|
| `none` (padrão) | só limite de taxa; nada novo é coletado |
| `device_cookie` | marca o navegador após o envio; sem identificador no servidor (burlável) |
| `one_time_token` | convite de uso único; no banco só o hash, o público e o mês de uso |

`NR1_CLIENT_DRAFT` (padrão desligado) guarda rascunho só no navegador do respondente. Nenhuma política liga pessoa e resposta.

#### 8.7.4 Convite único (opção da Talents)

`POST /admin/companies/{c}/surveys/{s}/campanha-nr1/convite-unico` liga a opção; `…/convites` gera N códigos (por público). O código aparece **uma vez**; no banco fica só o hash (`survey_invitation_tokens`), sem ligação com resposta, sessão, aparelho ou pessoa.

### 8.8 Painel NR-1 (`/nr1`) — estrutura comum

**Entrada:** Talents pelo item «NR-1» da sidebar do Admin ou pela empresa («Pesquisas e parecer» → «Abrir painel NR-1», já com `?empresa=&campanha=`); Comercial pela navegação do painel NR-1 (perfil Comercial) ou pela URL `/nr1/oportunidades` (7.2.5); Empresa pelo menu Voz do Time → Pesquisas NR1 (sem item novo); colaborador pelo link da jornada. `GET /nr1` redireciona para a seção inicial do perfil (403 se não houver nenhuma), repassando a query. Talents sem empresa em foco (nem na URL nem lembrada na sessão) e com mais de uma empresa com campanha vai antes para **`/nr1/empresas`**: faixa de destaque no estilo do banner do painel («NR-1 · Escolha a empresa»), busca por nome sem acento (com destaque do trecho e contador «N empresas», atalho «/»), filtros rápidos (Todas / Com campanha ativa / Em revisão / Publicadas; sem filtro por modelo, que é da campanha e aparece no chip do cartão) e cartões em grade (3/2/1 colunas) com monograma na cor da marca da empresa, chip de estado da campanha mais recente (os mesmos do cabeçalho), chip do método, «N campanhas NR-1», nome e período da campanha mais recente e «Outras campanhas» quando houver mais de uma. «Abertas recentemente» (empresas abertas no painel nesta sessão) vem primeiro; depois, ordem alfabética. Os cartões chegam como prop adiada (skeleton, estado de erro com «Tentar de novo», vazio e sem resultado). Payload só com identificação (nome, marca, estado, método, quantidade, título e período das campanhas), em consultas fixas (`Nr1ShellCompanyPicker`, sem N+1); nenhum resultado, índice, resposta, setor ou dado de colaborador. O cartão inteiro abre a Visão geral da campanha mais recente. Só o perfil Talents com `companies:view` abre (`Nr1Shell::canPickCompany`); empresa, Comercial e Admin sem permissão recebem 403.

**Contexto (`Nr1ShellContext`):**

- Talents: empresa e campanha vêm da query `empresa`/`campanha` e ficam lembradas na sessão (os itens do menu também levam a query). Padrão: a campanha de coleta mais recente (por data de início). Abrir `/nr1/empresas` limpa o foco (`clearTalentsFocus`); «Abertas recentemente» permanece.
- **«Criar nova pesquisa»** (em `/nr1/empresas`): para quem tem `companies:delete` (a mesma permissão que exclui campanha; só visualizar não basta). O seletor lista empresas **ativas com o módulo NR-1** do inquilino, com busca e teclado; mostra a quantidade de campanhas e «Já tem campanha ativa» (que não impede criar outra) e desabilita a empresa «Sem modelo vinculado». Abre `/admin/companies/{company}/campanhas/criar`, com o mesmo formulário e as mesmas regras do portal (`CreateSurveyCampaign`), recusando no servidor empresa inativa, sem NR-1, de outro inquilino ou modelo que não seja dela; depois de criar, abre o painel NR-1 da campanha.
- Empresa: entra direto na própria empresa (ignora `empresa` da URL) e só enxerga campanhas **publicadas** (ou que não exigem publicação). Padrão: a mais recente publicada. Uma campanha mais nova ainda não publicada nunca é padrão, não entra no seletor, não abre por `?campanha=` e o nome dela não vai no payload.
- Comercial: sem empresa em foco.

**Página única:** `Pages/Nr1/Section.vue` renderiza a seção pelo `section.key` dentro do `AdminLayout` (Talents, Comercial) ou do `ClientLayout` (Empresa), na moldura `Components/Nr1Shell/Nr1Frame.vue` (sub-navegação `Nr1SubNav`, cabeçalho `ShellHeader`, `ToastHost` e barra de carregamento entre seções), com componentes em `Components/Nr1Shell/*` (V11) e `Legacy*View` (modelo anterior). A jornada do colaborador usa só a moldura mínima (abas da jornada, sem sidebar, marca nem links de gestão). Tema escopado em `.nr1-shell` (`resources/css/nr1-shell*.css`, carregado só pelo `Nr1Frame`), aplicado ao cabeçalho e ao conteúdo; a moldura usa os tokens do Talents. O miolo da seção (escolha da tela pelo payload) fica em `Components/Nr1Shell/Nr1SectionBody.vue`, usado pela página e pela prévia «Ver como o cliente» (abaixo). Botões padronizados (`Nr1Button`: primary, secondary, inverse, ghost-on-dark, ghost-on-light, link, icon, chip; `disabledReason` explica o botão desabilitado na dica e para leitor de tela). Títulos de seção num componente único, `Nr1SectionHeader` (título, subtítulo opcional, ícone de linha opcional e ações à direita), em todas as telas do fluxo.

**Tokens do tema (`resources/css/nr1-shell.css`, só em `.nr1-shell`):** escala tipográfica (`--n1-text-page` 30 px, `--n1-text-section` 18 px, `--n1-text-subtitle` e `--n1-text-body` 13 px, `--n1-text-caption` 11 px, com pesos e entrelinhas); mínimos de legibilidade dos textos pequenos em negrito, com a hierarquia página > seção > bloco > cartão: `--n1-text-block` 17 px (título interno de bloco), `--n1-text-card` 16 px (título de cartão e de accordion), `--n1-text-action` 14 px (botões, links de ação e campo da campanha), `--n1-text-badge` 13 px (pílulas e chips, peso 600 `--n1-weight-label`), `--n1-text-support` 13 px (textos de apoio no cinza `--n1-support`, AA também sobre lavanda) e `--n1-text-eyebrow` 12 px (rótulos em caixa alta, `--n1-tracking-eyebrow` 0,08 em); no celular o título de seção mantém 18 px e pílulas longas quebram linha; espaçamento em grade de 4/8 px (`--n1-space-1` a `--n1-space-10`); raios (`--n1-radius-xs` a `--n1-radius-full`) e bordas (`--n1-border`, `--n1-border-strong`); superfícies tonais no estilo Material 3 (`--n1-surface`, `--n1-surface-dim`, `--n1-surface-container-low/-/-high`); elevação 0 a 4 (`--n1-elevation-*`: plano, cartão, destaque, menu, modal); estados (`--n1-state-hover`, `--n1-state-pressed`, anel de foco `--n1-focus-ring` de 3 px, `--n1-disabled-opacity`) e movimento (`--n1-duration*`, `--n1-ease`, zerados com `prefers-reduced-motion`). Cartões, accordions, abas, badges e `Nr1Button` usam esses tokens; a identidade (roxo da marca, fonte, cores dos ícones da sidebar) não mudou.

**«Ver como o cliente» (só Talents):** botão roxo da marca com ícone de olho no header principal (barra «Administração»), à esquerda do ícone de jornal, em Visão geral, Resultados, Parecer e Plano de ação (só quando há campanha em foco); no celular, só o ícone (com nome acessível e dica). O layout oferece áreas de ações vazias (`#app-header-actions` e `#app-header-actions-mobile`) e só o NR-1 as preenche, por Teleport; nas outras telas o header não muda. Abre um modal quase em tela cheia (`ClientPreviewDialog`, `<dialog>` nativo: foco preso, Esc fecha, `aria-modal`, título rotulado) com a faixa «Pré-visualização — visão do cliente · Empresa · Campanha», o alternador Desktop / Celular (no Celular, o conteúdo fica num quadro de 390 px que é o próprio container das quebras de layout) e abas na ordem da sidebar do cliente, abrindo na seção atual. Campanha não publicada: o conteúdo aparece como ficará, com o aviso «O cliente ainda não vê esta seção: os resultados ficam visíveis só após a publicação.». Os dados vêm de `GET /nr1/previa-cliente/{secao}?empresa=&campanha=` (`nr1.preview`, JSON): `ShellController::preview` monta a seção pelo mesmo caminho da tela da empresa (perfil Empresa, mesmos presenters, gate, `Nr1GroupPrivacy`, amostra insuficiente e só soluções revisadas) com um gestor da empresa em memória (`Nr1ShellPreview`: `company_admin` nunca salvo; seção cujo módulo não está no plano da empresa aparece como indisponível). Só o perfil Talents com `companies:view` abre (empresa, Comercial e visitante recebem 403/401); empresa e campanha precisam combinar (404). Somente leitura: rota só GET, sem trilha de acesso (`psychosocial_access_logs`) e sem mexer na empresa em foco da sessão. Na tela, as ações do cliente continuam visíveis (Solicitar Orçamento Talents, confirmar, baixar, enviar), mas links, envios e visitas do Inertia são bloqueados com o aviso «Ação desabilitada na pré-visualização» (`useNr1PreviewGuard`). Textos de apoio das seções não ficam soltos: viram um ícone de ajuda ao lado do título (`Nr1HelpTip`, botão `Nr1Button` icon), com o texto num tooltip acessível (`role="tooltip"`, `aria-describedby`, abre por hover, foco ou toque e fecha com Esc).

**Matriz seção × modelo da campanha:**

| Seção | V11 (`talents39_v1`) | Modelo anterior |
|-------|----------------------|-----------------|
| Visão geral | Cartões, pontos fortes, dimensões, prioridades, próximas ações, grupos | Dados da campanha (período, cenário de risco, mínimo por setor, última publicação, coleta; sem os títulos «Laudo NR-1» e «Cabeçalho do laudo»), índice geral e dimensões |
| Campanha NR-1 | Etapas, orientação, treinamentos por público, links/QR, elegíveis | Etapas, período, coleta, respostas e link |
| Minha jornada | Link do colaborador | Não existe (404) |
| Resultados | Abas Dimensões / Setores / 39 perguntas + Revisão interna (Talents) | Laudo 01 Diagnóstico (radar, setores, mapa de calor, perguntas, insights). No Detalhamento por pergunta, a média exibida é índice de risco (1–5): enunciado favorável inverte (`6 − resposta`, via `reverse_score`), igual ao `Nr1Scoring`. As barras e o selo de cada pergunta seguem a polaridade (fonte única `reverse_score`): verde = enunciado favorável, âmbar = desfavorável; com o instrumento em `polarity_audit_status = pending_audit` (`polarityPending` no payload), tudo cinza: a Talents vê o selo «Polaridade pendente de auditoria» e a legenda; a empresa vê só o cinza neutro, sem selo nem legenda sobre auditoria. Legenda curta no topo. A barra «Ir para» é estática: faz parte do fluxo e rola com o conteúdo (não fica fixa no topo); no celular fica em uma linha com rolagem horizontal; os atalhos rolam suave até a seção, que para com um pequeno respiro (`scroll-margin-top`). No painel da empresa não aparecem a Mia nem o convite de parecer com especialista |
| Parecer | Parecer técnico (Talents, com a Mia) → Revisão e publicação (Iniciar, Gerar documentos, Voltar para edição quando a rodada parou na antiga revisão externa, Publicar) → Inventário de Riscos Psicossocial (8.9.6) | Laudo 02 Parecer + 03 Publicar → Inventário de Riscos Psicossocial com o histórico (8.9.7) |
| Plano de ação | Medidas V11 | Plano do legado (itens do parecer) |
| Visão geral → Soluções Talents | Último bloco: título e os três serviços numerados, só Talents (8.9.8) | Mesmo bloco, também no legado |
| Plano de ação → Serviços que a empresa pode contratar | Bloco depois das ações: serviços do catálogo, regras dimensão → serviço e pedidos (8.9.8) | Mesmo bloco, também no legado |
| Oportunidades | Fila comercial | Fila comercial |

A seção **Documentos** saiu do painel: o conteúdo que ainda é usado foi para o **Parecer** (antes «Parecer e publicação»; a rota `/nr1/parecer` não mudou), que agora existe nos dois modelos, logo depois do Plano de ação. Não há mais seção só do modelo anterior (`ShellController::ONLY_LEGACY` e o equivalente no JS saíram): trocar de campanha no cabeçalho mantém o Parecer. Ícone de publicação na sub-navegação (Publicado / Em revisão / Em edição): sempre no Parecer.

URLs antigas (`/admin/companies/{c}/surveys/{s}/action-plan`, `/client/surveys/{s}/results`, `…/painel-psicossocial`, `…/action-plan`, `…/plano-de-acao`) só redirecionam para o painel (`LegacyUrlRedirectController`), para não quebrar favoritos e e-mails já enviados. O mesmo vale para Documentos: `/nr1/documentos` (`shellDocuments`, mantém `empresa`/`campanha`), `/admin/companies/{c}/surveys/{s}/documentos` e `/client/surveys/{s}/documentos` levam ao Parecer da campanha (com as mesmas checagens de empresa, campanha V11, publicação e permissão de antes). As páginas `Admin/Documents/Central` e `Client/Surveys/Documents` foram apagadas; o aviso «Relatório publicado» e o link «Parecer» da tela de resultados do admin apontam para o Parecer.

### 8.9 Painel NR-1 — seções

#### 8.9.1 Visão geral

| Elemento | Regra |
|----------|-------|
| Cabeçalho | empresa, campanha, respostas, status (8.6.1) |
| 4 cartões (`Nr1OverviewCards`) | Índice geral (`ScoreGauge` com as 3 faixas), Adesão (respondentes válidos ÷ elegíveis, `ProgressRing`; sem elegíveis, só «N respostas»), Dimensões em atenção (N de 7), Execução do plano |
| Pontos fortes | 3 maiores % favoráveis (desempate: maior base, depois ordem da pergunta), com enunciado, percentual e base N; só com base ≥ grupo mínimo. No legado, estado honesto (sem sentido do enunciado) |
| Dimensões | 7 barras ordenadas por índice, clicáveis, com as perguntas da dimensão (`DimensionBars`, `DimensionBadge` com cor e ícone próprios) |
| Prioridades | lista completa das dimensões em atenção, em ordem decrescente |
| Próximas ações | do plano (prazo em data) |
| Participação por grupo | rosca (`GroupDonut`) ordenada por tamanho, com Outros Setores agregado |
| Ações | «Acompanhar ações →» (Plano), «Imprimir panorama ↓» (registrado no log de acesso) |
| «(exemplo)» | nunca aparece: não existe elegível estimado |
| Soluções Talents | último bloco da página, só Talents com `methodology:view` (`SolutionsBlock`, âncora `#solucoes-talents`), nos dois modelos: título com ícone e ajuda e os três serviços numerados (8.9.8). O resto das Soluções fica no Plano de ação |

#### 8.9.2 Campanha NR-1

| Elemento | Regra |
|----------|-------|
| Etapas | Configuração → Coleta → Resultados → Publicação, lidas do que está gravado (`Nr1ShellCampaignFacts`) |
| Período, grupo mínimo, publicação | fatos da campanha |
| Orientação NR-1 | sempre «incluída» (texto fixo); vídeos de abertura e/ou encerramento opcionais por campanha, escolhidos na biblioteca global da Talents (`nr1_orientation_videos`); quando exigidos, o colaborador precisa assistir até o fim (~95%) para avançar |
| Vídeos da jornada | Talents configura em Campanha NR-1 (shell ou `/admin/companies/{c}/surveys/{s}/campanha-nr1`): exigir abertura e/ou encerramento + selecionar da biblioteca; empresa só consulta o estado; biblioteca em `/admin/nr1/videos` (`survey_templates`) |
| Treinamentos (`TrainingCards`) | Online e Presencial × Time e Líderes. Contratado: destacado com escopo, datas, link/arquivo, local, facilitador, capacidade, presença. Não contratado: discreto, com «Solicitar proposta» (empresa) |
| Solicitar proposta | cria oportunidade com origem `training_request`, estado «Novo»; nunca por visualização; bloqueia pedido aberto duplicado para a mesma modalidade e público; o botão vira «Proposta solicitada» |
| Links e QR | por público, com janela própria; «Copiar link da pesquisa»; QR em SVG |
| Elegíveis | número e fonte (Talents) |
| Participação | contagem por público, respeitando a amostra mínima |

Ações da Talents nesta seção usam as rotas de apoio (8.10.1).

#### 8.9.3 Minha jornada (colaborador)

Entrada simples pelo link/QR do público. Exibe objetivo, sigilo e instruções; Orientação NR-1 sempre; Online/Presencial só se contratados e liberados para aquele público (`Nr1JourneyBuilder`); material por `GET /pesquisa/{token}/treinamento/{training}/arquivo`; se a campanha exigir vídeo de abertura, o CTA «Responder questionário →» só libera após assistir até o fim. No questionário (`/pesquisa/{token}`): vídeo de abertura na etapa inicial (quando exigido) e vídeo de encerramento após «Revisar e enviar», antes do POST (quando exigido); stream em `GET /pesquisa/{token}/video/{video}`. Progresso do gate fica só no navegador (`localStorage` por token), sem vínculo pessoa↔vídeo no servidor. Nunca mostra resultados, rankings, ofertas, preços, nome da empresa no cabeçalho ou dados de outros colaboradores.

#### 8.9.4 Resultados (V11)

| Aba | Conteúdo |
|-----|----------|
| Dimensões | barras clicáveis com as perguntas de cada dimensão e «Interpretação dos indicadores» (Menor sinalização 1,00–2,33 · Atenção 2,34–3,66 · Maior sinalização 3,67–5,00) |
| Setores | «Onde estão os participantes»: cartões por grupo com nível (`LevelPill`, ícone + texto) e as 7 dimensões; Outros Setores sem composição |
| 39 perguntas | cartões com distribuição nas 5 frequências, % favorável/desfavorável, busca por texto, filtro por dimensão e ordenação; 12 iniciais com «ver todas as 39» (`QuestionsExplorer`) |
| Revisão interna (só Talents) | categorias fixas + uma por dimensão em atenção, com checkbox; decisão (Solicitar informação ou documento · Sugerir avaliação complementar · Informações suficientes para esta etapa) e nota (5.000); gravação por `InternalReviewService` |

Abas com `role=tablist`, setas, Home e End. Também: cartão da **Mia** (`MiaCard`): estado da análise de IA, gerada por `GenerateAiAnalysisJob` com limite por hora e payload só agregado; «Recalcular»; relatórios e exportações (empresa com `relatorios`).

#### 8.9.5 Plano de ação (V11)

**Tela do painel (`PlanView`).** Só leitura, para todos os perfis. Contador «Ações propostas»; cada medida é um item de accordion (`MeasureAccordionItem`): o cabeçalho mostra o fator/dimensão e a faixa (rótulo do método por `Nr1BandLabels`); aberto, mostra só o texto da ação a ser realizada. A tela não tem mais campos de preenchimento (indicador, ação, responsável, prazo, origem do prazo, andamento), «Salvar sugestão», chips «Sugestão Talents»/«Proposta»/status, o bloco «Execução, evidências e histórico» nem os contadores «Responsáveis confirmados» e «Aguardando confirmação». A mudança é só de interface: colunas, models e rotas de sugestão, confirmação e execução continuam (a Talents edita as sugestões no cadastro de medidas, 8.10.3, e no parecer). A impressão é só pelo «Imprimir ↓» do cabeçalho (`window.print()`; o «Ver impressão do plano» saiu por fazer o mesmo) e abre todas as medidas antes de imprimir (evento `beforeprint`, vale também para Ctrl+P). No modelo anterior, «Ver impressão do plano ↓» continua: abre o PDF do plano gerado no servidor (`admin.companies.surveys.action-plan.pdf` / `client.surveys.reports.action-plan`).

**Ordem da página (V11 e modelo anterior):** 1. Ações (accordion das medidas; no modelo anterior, a lista do plano legado), com o botão **«Solicitar Orçamento Talents»** dentro do card «Medidas preventivas e acompanhamento», logo depois da última medida (único botão desse tipo na página; vale para os dois modelos); 2. bloco **«Serviços que a empresa pode contratar»** (8.9.8, `ServicesBlock`, âncora `#servicos-contrataveis`), logo depois do card das ações, com título de seção no padrão do NR-1 (ícone de maleta, ajuda, subtítulo e «Gerado em …» como texto de apoio). O título «Soluções Talents» e os três serviços numerados ficam no fim da Visão geral (8.9.1). O rodapé «Para incluir medidas e registrar a revisão da Talents, use o cadastro de medidas.» aparece só para a Talents.

**«Solicitar Orçamento Talents» (empresa).** Botão roxo da marca (primary), largura total do card, mais alto que os botões comuns, com ícone de carrinho à esquerda, foco visível e contraste AA. Aparece sempre para o usuário da empresa quando o plano tem medidas e já chegou a ela, nos dois modelos (V11: campanha publicada; modelo anterior: também o parecer publicado), seja qual for o status da campanha. Com `planos_acao:edit` o botão pede o orçamento; só com «ver», fica desativado com o motivo «Peça a um gestor com permissão de edição do Plano de ação.» (o servidor continua recusando). Na prévia «Ver como o cliente» aparece igual, e o clique mostra «Ação desabilitada na pré-visualização». Grava um pedido na fila de oportunidades NR-1 (8.9.9) com origem `action_plan_quote` («Orçamento do plano de ação»): empresa, campanha, solicitante, data/hora e a lista das medidas do plano naquele momento (fator e ação, em `need`). Mostra o toast «Orçamento solicitado. A Talents entrará em contato.» e dispara o aviso «Nova solicitação de proposta» para a Talents (8.13) e «Nova oportunidade NR-1» para o Comercial. Sem duplicidade: com pedido em aberto (Nova ou Em análise) para a mesma campanha, o botão fica desativado com a data e a situação do pedido, e o servidor responde «Já existe uma solicitação de orçamento em aberto para esta campanha. A Talents entrará em contato.» (chave `open_key` com índice único). Pedido «Respondida» (ou encerrado na fila) libera novo pedido. Rota `POST /client/surveys/{s}/plano-de-acao/orcamento` (`can.module:planos_acao,edit` + `survey.published`; no modelo anterior, o serviço exige também o parecer publicado; campanha de outra empresa: 404).

**«Orçamentos solicitados» (só Talents).** Botão com o contador de pedidos em aberto, que abre um modal com empresa, campanha, solicitante, data e situação (Nova / Em análise / Respondida) dos pedidos da campanha em foco (o mesmo modal aparece em Leads com os pedidos de todas as empresas e os detalhes de cada um, 7.3.1), com troca de situação para quem tem `companies:edit`. Situação × estágio da fila: Nova = Novo; Em análise = A qualificar ou Em contato (grava Em contato); Respondida = Proposta enviada (Ganho e Perdido aparecem só para leitura, decididos na fila). Voltar uma respondida para Nova/Em análise é recusado se a campanha já tem outro pedido em aberto. A lista só vai nas props da Talents (a empresa recebe só o próprio pedido em aberto, sem lista nem URL da Talents). Rota `PATCH /admin/companies/{c}/surveys/{s}/plano-de-acao/orcamentos/{opportunity}` (`admin.can:companies,edit`; empresa, campanha ou origem que não batem: 404; usuário da empresa: 403).

**Cartão de medida (`MeasureCard`, parecer do modelo anterior):** dimensão com índice, faixa e setores apontados (casados com a medida pela chave normalizada da dimensão, `Nr1MeasureCatalog::dimensionKey`: caixa, acento e espaços não importam; o título da dimensão segue uma regra só, `Nr1DimensionTitle`, para painel, plano e prompt da Mia), chips «Sugestão Talents» × «Confirmada pela empresa», status, linha do tempo, responsável e prazo sugeridos e confirmados, aferição, evidências e histórico antes/depois (`PsychosocialMeasurePresenter`).

| Campo | Comportamento |
|-------|---------------|
| Fator/dimensão | referência ao resultado; descrição do problema organizacional, sem diagnóstico clínico |
| Ação proposta | texto revisável pela Talents. «Objetivo» e «Resultado esperado» saíram do plano (telas, impressão, validação e catálogo); colunas e dados antigos ficam no banco, e documentos já emitidos não mudam |
| Responsável sugerido | área/função sugerida pela Talents; não equivale a aceite |
| Responsável confirmado | usuário da empresa ou texto livre |
| Prazo sugerido | data, origem e justificativa; editável pela Talents até a publicação |
| Prazo confirmado | data aprovada pela empresa |
| Base de evidência | `questionnaire_indication` (indicação do questionário) ou `validated_factor` (fator validado) |
| Origem | `manual` ou `engine_suggestion` (sugerida pelo motor) |
| Aferição | indicador, evidência, verificação de eficácia (Eficaz · Parcialmente eficaz · Não eficaz), data e nota |
| Histórico | eventos com autor, data, antes/depois e justificativa (`psychosocial_measure_events`); inclui «Junção de sugestões duplicadas» (8.4.5). Atualizações automáticas (Mia, catálogo) aparecem sem autor |

**Formulário da sugestão (Talents):** «Justificativa da alteração» só aparece, e é obrigatória, quando um valor já registrado é trocado ou apagado (preencher campo vazio não exige). «Origem do prazo» e «Justificativa do prazo sugerido» são informação automática, recolhida e só de leitura; ficam editáveis apenas se a Talents mudar o prazo sugerido. O motivo obrigatório da empresa (confirmar, ajustar, replanejar) não muda.

**Sugestões do motor (`ActionMeasuresGenerator`).** Idempotente por campanha + dimensão normalizada (sem caixa, sem acento e sem espaços repetidos; `Nr1MeasureCatalog::dimensionKey`): uma medida por dimensão, em qualquer origem. Se a IA devolver duas medidas para a mesma dimensão, a segunda ação é juntada ao texto da primeira, sem repetir frase (validado no código, sem depender da IA; limite de 6). Ao regerar (agendamento ou «Atualizar medidas»/«Atualizar com a Mia»):

| Situação da dimensão | O que acontece |
|----------------------|----------------|
| Já tem medida fora de «A aprovar» (confirmada, em andamento, replanejada, concluída) | pulada |
| Já tem medida manual da Talents | pulada |
| Sugestão do motor editada por pessoa (critério: algum evento com autor além de `created`) | pulada; nunca é apagada nem sobrescrita |
| Sugestão do motor intocada | atualizada no lugar, com evento sem autor («Atualizada pela Mia») |
| Sem nenhuma medida | sugestão criada «A aprovar» |
| Sugestão intocada de dimensão que a IA não devolveu mais | removida (substituição, como antes) |

Depois de atualizar, o gerador junta na hora as duplicatas da campanha pela regra única abaixo (só sai sugestão do motor intocada). Uma trava na linha da campanha serializa execuções simultâneas; continuam a trava de 15 minutos em cache do botão e o controle por `action_measures_generated_at`. Prompt da Mia (`Nr1AiAnalyzer::actionMeasuresSystemPrompt`): no máximo 6 medidas e no máximo 1 medida por dimensão, com `factor_label` igual ao nome da dimensão.

**Uma medida por dimensão (`PsychosocialMeasureDeduplicator`).** Regra única usada pelo gerador, pela tela e pelo `nr1:dedupe-engine-measures` (8.4.5). Grupo = mesma campanha + mesma dimensão normalizada, em qualquer origem.

| Medida do grupo | Tratamento |
|-----------------|------------|
| Mantida | a que saiu de «A aprovar» > a manual ou editada por pessoa > a com mais campos preenchidos > a mais antiga |
| Sugestão do motor intocada (sem evento com autor além da criação e da junção, «A aprovar», sem evidência) | removida; a ação entra no texto da mantida (sem repetir frase) só se a mantida também for sugestão intocada |
| Manual, editada, confirmada ou com evidência | nunca removida; se não é a mantida, «requer decisão manual» |

No par manual × motor, a mantida é a manual e sai a sugestão do motor intocada. «Requer decisão manual» só quando nenhuma medida pode sair (ex.: duas editadas ou com evidência). A mantida recebe o evento «Junção de sugestões duplicadas» (autor: quem unificou na tela; sem autor no gerador e no comando) só com os IDs removidos, sem conteúdo; esse evento não conta como edição de pessoa.

**«Nova medida» e troca de dimensão.** O servidor recusa criar medida (ou mudar o fator de uma sugestão) para uma dimensão que já tem medida na campanha: «Esta campanha já tem uma medida para a dimensão «{dimensão}». Edite o cartão existente em vez de criar outra.»

**«Unificar sugestões duplicadas» (tela do plano).** Só para a Talents com `companies:edit` (a permissão de editar sugestões), também depois da publicação, e só quando há duplicata detectada; a empresa e o comercial não veem. Mostra a prévia por dimensão (mantida, juntada, removida, requer decisão manual) e exige confirmação explícita («Revisei a prévia e confirmo a unificação»); se as sugestões mudaram desde a prévia, nada é feito e a prévia é mostrada de novo. Rota `PATCH /admin/companies/{c}/surveys/{s}/medidas/unificar-duplicadas` (empresa errada na URL: 404). É assim que duplicatas antigas são corrigidas em produção, sem comando no servidor.

**Regra do motor.** A sugestão do motor nasce «A aprovar», como indício do questionário, e nunca preenche prioridade SST, status, implantação nem eficácia. Única exceção: o responsável sugerido (`responsible_text`), só como área/função do catálogo V11 (nunca nome de pessoa) e sem valor de aceite (o responsável confirmado é outro campo, da empresa).

**Catálogo V11 (`Nr1MeasureCatalog`, só campanhas V11).** Para as 7 dimensões, a sugestão do motor recebe indicador e responsável sugerido (área/função), sempre editáveis pela Talents; origem do prazo «Sugerido pela Talents» e justificativa do prazo «Faixa da dimensão: {faixa}. Prazo de {N} dias contados da geração da sugestão, dentro da regra do plano (de 15 a 90 dias).» (faixa lida de `survey_results`, sem recalcular). Só preenche campos vazios; em sugestão intocada atualizada pela Mia, a justificativa do prazo acompanha o novo prazo. Modelo anterior (COPSOQ) e medidas manuais ficam sem preenchimento. Texto sem diagnóstico clínico e sem afirmar cumprimento legal.

| Dimensão | Responsável sugerido |
|----------|----------------------|
| Demandas e Sobrecarga | Gestão de Operações |
| Autonomia e Organização | Gestão de Pessoas (RH) com as lideranças |
| Liderança e Gestão | Diretoria e Gestão de Pessoas (RH) |
| Relacionamentos e Clima | Gestão de Pessoas (RH) |
| Segurança Psicológica | Gestão de Pessoas (RH) e Diretoria |
| Esgotamento e Saúde Emocional | Gestão de Pessoas (RH) e SESMT, quando houver |
| Percepção Organizacional | Diretoria e Comunicação Interna |

O indicador de cada dimensão está em `app/Support/Nr1MeasureCatalog.php`. O `--apply` do backfill em produção depende da revisão do conteúdo pela equipe.

**Ciclo (rótulos do plano × valor gravado):**

```mermaid
stateDiagram-v2
    [*] --> Proposta: Talents propõe (to_approve)
    Proposta --> Confirmada: empresa confirma responsável e prazo (pending)
    Confirmada --> EmAndamento: iniciar (in_progress)
    Confirmada --> Replanejada: replanejar com motivo (replanned)
    EmAndamento --> Concluida: concluir (implemented)
    EmAndamento --> Replanejada
    Replanejada --> EmAndamento
    Concluida --> [*]
```

| Ação | Quem | Rota | Campos |
|------|------|------|--------|
| Nova medida | Talents | `POST /admin/companies/{c}/surveys/{s}/medidas` | fator (obrig.; recusado se a dimensão já tem medida), descrição (obrig.), base de evidência (obrig.), responsável, prazo, indicador |
| Editar sugestão | Talents (até publicar) | `PATCH …/medidas/{m}/sugestao` | fator, descrição, responsável, prazo, origem e nota do prazo, indicador, motivo |
| Unificar sugestões duplicadas | Talents (`companies:edit`, também após publicar) | `PATCH …/medidas/unificar-duplicadas` | confirmação (obrig.) e IDs da prévia |
| Mudar status | Talents | `PATCH …/medidas/{m}` | status |
| Confirmar | Empresa (`planos_acao:edit`) | `POST /client/surveys/{s}/plano-de-acao/{m}/confirmar` | responsável (usuário ou texto), prazo (obrig.), motivo |
| Ajustar | Empresa | `…/ajustar` | responsável, prazo, **motivo obrigatório** |
| Iniciar / Concluir | Empresa | `…/iniciar`, `…/concluir` | — |
| Replanejar | Empresa | `…/replanejar` | novo prazo e **motivo obrigatórios** |
| Evidência | Empresa | `…/evidencias` | descrição (obrig., 2.000) e arquivo (até 20 MB) |
| Eficácia | Empresa | `…/eficacia` | resultado, nota (obrig., 5.000), data |

Regras: o plano não «parece implementado» só por ter sido impresso ou publicado; a ordem gerencial da pesquisa não é prioridade legal de risco; a impressão do plano está dentro do relatório técnico, não em documento oficial separado. As medidas novas não leem nem escrevem `action_plan_items` (tabela do plano legado).

#### 8.9.6 Parecer (V11)

Antiga «Central de documentos» (seção Documentos, removida). Tela `ParecerView`, de cima para baixo. Documento oficial exibido no painel: **Inventário de Riscos Psicossocial** (antes «Relatório técnico + plano de ação»). A rodada de revisão continua gerando e publicando também o relatório executivo (8.11), mas ele não aparece no painel. Detalhes em 8.11. A empresa abre o Parecer com `relatorios` (antes Documentos também exigia só `relatorios`).

| Bloco | Conteúdo |
|-------|----------|
| Parecer técnico | só Talents: texto da Talents com apoio da Mia (`TechnicalOpinionCard`) |
| Revisão e publicação (Talents) | situação e versão da rodada, checklist de publicação (`PublicationChecklist`), ações Iniciar nova revisão, Gerar documentos e Publicar, dados da publicação (protocolo, ciência, integração ao PGR), última rodada publicada e histórico (`ReviewTimeline`). Stepper Em edição → Publicado (`ReviewStepper`). Publicar não depende de `requires_passeg_review` nem de aprovação externa. Rodada parada num estado da antiga revisão externa (`in_review`, `changes_requested`, `approved`) mostra o estado em âmbar, o texto da alteração pedida (se houver) e as ações Publicar e «Voltar para edição» (gerar novas versões também a traz de volta para edição). Desde 04/12/2026 não há quadro de exigência, envio, revisores nem aprovação da PASSEG |
| Publicação (empresa) | só a rodada publicada: versão, data, protocolo, «Ciência da empresa» e «Integração ao PGR» (com `relatorios:validate`) e histórico visível à empresa |
| Inventário de Riscos Psicossocial | último bloco (`InventoryBlock`): «Imprimir ↓» abre o PDF congelado, com versão, identificador e data. Talents: a versão da rodada atual (ou a última publicada); empresa: só a versão publicada |

As rotas de ação seguem com as URLs de antes (`…/documentos/revisao…`, `…/documentos/revisao/{round}/voltar-para-edicao`, `…/documentos/versoes/{version}/download`, `/client/surveys/{s}/documentos/ciencia|integracao-pgr`). As rotas da PASSEG (`…/documentos/exigir-revisao`, `…/revisao/{round}/enviar`, `/revisao`) foram removidas em 04/12/2026 e respondem 404. Os dados vêm de `ReviewRoundAdminController::panelProps` e `Client\DocumentsController::panelProps`.

#### 8.9.7 Parecer (modelo anterior)

Antes «Parecer e publicação». A empresa abre com `relatorios`; o parecer e o plano publicados dentro dele continuam exigindo também `planos_acao` (sem ela, a empresa vê só o Inventário). O último bloco é o **Inventário de Riscos Psicossocial** (antes na seção Documentos): Talents com «Imprimir ↓» (PDF do parecer) e o histórico (publicação do parecer e versões liberadas), no mesmo card da publicação (tabela abaixo); empresa com «Baixar» só depois da publicação do parecer (antes disso, «Disponível quando a Talents publicar o parecer.»), sem histórico. Os cards de situação da publicação e «Revisão PASSEG — não se aplica» da antiga seção Documentos saíram.

| Etapa do Laudo | Conteúdo |
|----------------|----------|
| 01 Diagnóstico | na seção Resultados (painel do legado) com «Continuar para o parecer» |
| Parecer | duas seções que abrem e fecham: Parecer técnico (aberta) e Plano de ação (recolhida). O Plano de ação aqui é só para revisar o texto das ações geradas pela Mia (8.10.3). Logo depois, **um card só** para o Inventário de Riscos Psicossocial e a publicação (sem o antigo accordion «Anexos», sem o card «Publicação» e sem repetir o bloco do inventário abaixo): cabeçalho com ícone, título, descrição e «Imprimir ↓» (PDF do parecer); uma linha de status «Publicado para a empresa / Rascunho — ainda não enviado · versão N do inventário (ou «inventário ainda não publicado») · última em dd/mm/aaaa hh:mm» com o link «Abrir inventário» (prévia, liberar/publicar e baixar o PDF do inventário); o aviso «Publique o Inventário…» quando bloqueia; e o Histórico (publicação do parecer e versões liberadas). Abaixo do card, «Salvar e publicar para a empresa» em largura total, primary, 54 px de altura (desabilitado com o motivo enquanto o inventário não é publicado), com «Publicar resultados para a empresa» acima quando a campanha exige publicação. A Zona de perigo continua separada, depois do botão. A empresa e a prévia «Ver como o cliente» continuam com o bloco do inventário («Baixar»), sem publicar nem histórico |
| Documentos liberados | no parecer legado, a publicação centraliza no Inventário de Riscos Psicossocial (substitui o inventário empresa; o Inventário de Riscos PGR saiu da UI). Sem botão «Inventário de Riscos Psicossocial» acima do parecer: o inventário abre por «Abrir inventário» no card unificado. O cadastro técnico saiu de todo o fluxo (8.10.2). A Mia só preenche o texto do parecer; «Atualizar arquivos publicados» gera nova versão só desse PDF. O chip «Plano com resultados + parecer» (que ficava sempre inativo) e o modal dele saíram do Parecer: o mesmo PDF (`admin.companies.surveys.action-plan.pdf`) abre em Plano de ação → «Ver impressão do plano ↓». Relatório executivo fora do painel (nem na Central, nem nos relatórios da empresa, nem nos arquivos liberados); dossiê fora desta tela (8.11.4) |
| Empresa | texto próprio da empresa: o parecer publicado e os documentos da pesquisa. Sem as instruções de publicação da Talents (Mia, inventários e exigência de publicar o Inventário de Riscos Psicossocial). Enquanto o parecer não é publicado, a página avisa que ainda está em espera |
| Plano de ação | «Da análise à execução» lista as medidas geradas (`psychosocial_measures`) para a Talents e, depois da publicação do parecer, para a empresa |

Rotas de ação do legado (admin): `PUT …/action-plan` (parecer e anexos), `POST …/action-plan/generate-suggested` (plano sugerido), `GET|POST …/action-plan/document-pdf` e `…/pdf`, `POST …/technical-opinion`, `GET …/technical-opinion-file`, `GET …/nr1-reports/{type}` (relatório executivo e encaminhamento técnico). Itens do plano legado: `PATCH /client/action-plan-items/{item}` (responsável, prazo, status `pending|in_progress|done`).

#### 8.9.8 Soluções Talents (Visão geral e Plano de ação)

Não é mais uma seção do painel, e fica em dois lugares (nos dois modelos):
- **Visão geral, último bloco** (8.9.1, `SolutionsBlock`, âncora `#solucoes-talents`): o título «Soluções Talents» (ícone e ajuda) e os três serviços numerados. Só Talents com `methodology:view` (o servidor não envia à empresa, nem na prévia «Ver como o cliente»).
- **Plano de ação, logo depois de «Medidas preventivas e acompanhamento»** (8.9.5, `ServicesBlock`, âncora `#servicos-contrataveis`): título de seção «Serviços que a empresa pode contratar» (na empresa, «Serviços indicados para a sua empresa») com ícone de maleta, ajuda, subtítulo curto e «Gerado em …» (Talents) como texto de apoio; depois os serviços do catálogo (texto editável, «Salvar texto», «Liberar para a empresa»), «Recomendações relacionadas aos resultados» (com o estado vazio), «Seus pedidos à Talents» e o link das regras (Talents), em cartão único com subseções separadas por linha (`Nr1Button`).

O item saiu da sidebar (empresa e admin); `/nr1/solucoes` redireciona a Talents para `/nr1/visao-geral#solucoes-talents` e os demais para `/nr1/plano-de-acao#servicos-contrataveis` (mantém `empresa`/`campanha`); `/client/surveys/{s}/solucoes` vai para `/nr1/plano-de-acao#servicos-contrataveis` (mesmas checagens de empresa, campanha V11 e publicação de antes). A página `Client/Surveys/Solutions` foi apagada. Os dados vêm de `Nr1ShellStageD::solutions`/`solutionsForLegacy` e `Client\SolutionsController::panelProps`.

| Elemento | Regra |
|----------|-------|
| Quem vê os blocos | as mesmas permissões da antiga seção (`Nr1Shell::canSeeSolutions`): Talents com `methodology:view`; empresa com `pesquisas:view` (e, para abrir o plano, `planos_acao:view`). Empresa sem nada a mostrar (sem recomendação revisada, sem serviço do catálogo liberado e sem pedido): o bloco do Plano de ação não vem, sem estado vazio. A Talents sempre vê os dois (no Plano, com o aviso de bloqueado antes da publicação) |
| 3 serviços fixos (`Nr1ServiceCards`) | Só na Talents: 01 Pesquisa Psicossocial (Serviço realizado) · 02 Avaliação Complementar (Sob proposta) · 03 Intervenção Organizacional (Sob proposta). A empresa não vê esses cards; ficam no fim da Visão geral |
| Recomendações | uma por dimensão em atenção, a partir das regras configuráveis (`Nr1ServiceMatch`). No modelo anterior a seção do questionário entra na regra correspondente (Demandas → Demandas e Sobrecarga, Apoio da gestão → Liderança e Gestão, e as demais seções HSE nas regras de clima ou percepção). A Talents vê essas recomendações na campanha antiga; a empresa, depois da publicação |
| Serviços do catálogo | ao gravar o status da pesquisa como encerrada (`closed`), e já havendo resultado, a própria campanha enfileira **uma** geração a partir dos produtos ativos (`commercial_products`); nasce «Aguardando aprovação»; a Talents edita ou dispensa e «Liberar para a empresa» é o que o cliente vê em «Serviços que a empresa pode contratar»; «Solicitar conversa» cria o lead. O comando `nr1:generate-service-suggestions` só reprocessa campanhas antigas que ficaram sem essa geração |
| Antes da publicação | «Recomendações disponíveis quando o relatório for publicado.» |
| Empresa | texto da empresa, sem o fluxo interno da Mia e sem os três serviços fixos. Vê as recomendações já liberadas e os serviços do catálogo já aprovados; vazio avisa que ainda não há indicação. «Solicitar conversa» cria lead (`solution_request`); «Meus pedidos». Só regras **ativas e revisadas** (`NR1_SOLUTIONS_REQUIRE_REVIEW=true`) |
| Sugestão automática | sem clique da empresa, gera só oportunidade «A qualificar» (`solution_suggestion`), nunca interesse declarado |
| Talents | vê as ativas e consulta a oportunidade |
| Comercial | não tem mais a seção (só Oportunidades); as regras continuam em `/admin/solucoes-nr1` |

Regras padrão (seed da migration de `nr1_service_matches`):

| Sinalização | Serviços sugeridos |
|-------------|--------------------|
| Demandas e Sobrecarga | Diagnóstico Empresarial; Contratação de Talentos; Reestruturação (contratação só após investigar capacidade e processos) |
| Segurança Psicológica | Voz do Time; CNV; Canal de Denúncias |
| Esgotamento e Saúde Emocional | Diagnóstico Empresarial; revisão de processos e práticas de gestão |
| Liderança e Gestão | Treinamento de Lideranças; Profiler; PDI; Feedback |
| Relacionamentos e Clima | Imersão; CNV; Contrato de Expectativas |
| Percepção Organizacional | Direcionamento Estratégico; Voz do Time; Diagnóstico |

Textos provisórios até aprovação da gestora (pergunta 11 do Caderno).

#### 8.9.9 Oportunidades

| Elemento | Regra |
|----------|-------|
| KPIs | identificadas, em contato, a qualificar |
| Fila comercial | cartões (`OpportunityCard`) com serviço, origem, empresa e campanha, estágio, solicitante, responsável, última atividade, próxima ação e histórico |
| Paginação | 25 por página no servidor (`queuePage`, parâmetro `pagina`) |
| Filtros | estágio e origem |
| Quadro por estágio | apenas visual (sem arrastar) |
| Ações (`nr1_oportunidades:edit`) | Assumir, mudar estágio (Perdido exige motivo), registrar próxima ação (texto até 1.000 e data) |
| Empresa | nunca acessa (403) |

Origens (`Nr1Opportunity`): Treinamento, Solução sugerida, Solução solicitada, Orçamento do plano de ação (8.9.5; o pedido de orçamento deixa de estar em aberto já em «Proposta enviada»). Estágios: Novo, A qualificar, Em contato, Proposta enviada, Ganho, Perdido. Recusa de serviço encerra só a proposta, sem declarar obrigação legal cumprida e sem alterar classificação. Eventos em `nr1_opportunity_events`. Detalhe de campanha publicada para o Comercial: `/admin/oportunidades-nr1/{survey}` (dimensões e setores agregados).

### 8.10 Telas de apoio do admin (fora do painel)

#### 8.10.1 Campanha (admin) — `/admin/companies/{c}/surveys/{s}/campanha-nr1`

**Página:** `Admin/Surveys/Campaign`. Cabeçalho com «Baixar questionário» (8.10.6). Blocos: Elegíveis cadastrados, Links por público, Convite único, Marcar treinamentos contratados.

| Ação | Rota | Campos |
|------|------|--------|
| Elegíveis | `POST …/campanha-nr1/elegiveis` | número (obrig.) e fonte (obrig., mínimo 3 caracteres) |
| Contratar treinamento | `POST …/campanha-nr1/contratar` | modalidade, público, escopo (obrig.), preço, início, fim, link, material (20 MB), responsável, local, data/hora, facilitador, capacidade, presença, liberado |
| Remover contratação | `POST …/campanha-nr1/remover-contratacao` | modalidade, público |
| Convite único | `POST …/campanha-nr1/convite-unico` e `…/convites` | público, quantidade |
| Baixar questionário | `GET …/campanha-nr1/questionario` | — (PDF, 8.10.6) |

#### 8.10.2 Cadastro técnico — removido

A tela `Admin/CampaignRegistration/Edit`, as rotas `GET|PUT …/cadastro-tecnico` (`admin.companies.surveys.registration.*`, agora 404), o `SurveyCampaignRegistrationAdminController` e o `UpdateSurveyCampaignRegistrationRequest` saíram, junto com os links «Cadastro técnico» (prévia do documento), «Abrir o cadastro técnico →» (checklist), «Editar elegíveis no cadastro técnico» (Campanha do modelo anterior), «Cadastro técnico completo» (`Admin/Surveys/Campaign`) e o filtro «Estabelecimento» de Resultados (a unidade só existia no cadastro). Fontes que valem agora:

- **Razão social e CNPJ:** sempre do cadastro da empresa (`companies.legal_name` e `companies.cnpj`); o nome (fantasia) nunca substitui a razão social: sem ela, a pendência bloqueia a publicação e aponta para o cadastro da empresa.
- **Elegíveis:** só o card «Elegíveis cadastrados» da campanha no modelo atual (`POST …/campanha-nr1/elegiveis`, que grava `eligible_count`/`eligible_source` em `survey_campaign_registrations`). O modelo anterior não tem outra fonte: a Adesão mostra só «N respostas», sem percentual.
- **Unidade, processo, grupos de exposição, AEP, observação, controles, responsável técnico e organização aprovadora:** não entram nos documentos novos. O snapshot novo guarda em `registration` só `legal_name_snapshot`, `cnpj_snapshot` e `eligible_source`; o resumo executivo troca a seção «Cadastro técnico» por «Empresa» (razão social e CNPJ) e o subsídio PGR não traz mais «Pendências do cadastro técnico». Versões já emitidas guardam os campos antigos e imprimem como antes (snapshot e hash iguais).

A tabela `survey_campaign_registrations` e os dados continuam no banco (sem migration destrutiva); `app:wipe-company-data` segue limpando a tabela.

#### 8.10.3 Medidas — `/admin/companies/{c}/surveys/{s}/medidas`

**Página:** `Admin/Measures/Edit` («Nova medida» e «Medidas do plano de ação»). Cada medida gerada pela Mia tem o botão «Editar» para ajustar a sugestão enquanto a campanha não está publicada. O texto da Mia não lista as medidas. No bloco «Plano de ação» do Parecer (`ParecerMeasures` + `ParecerMeasureCard`), cada medida mostra índice, fator, a faixa (único badge) e os setores em atenção, com a «Ação proposta» editável e um «Salvar» por card (trocar um texto já registrado exige o motivo, que vai para o histórico). O cabeçalho diz «Revise as ações geradas pela Mia antes de publicar.» e mantém «Atualizar medidas» e a data da última geração. Saíram do Parecer: «Nova medida», indicador, responsável e prazo sugeridos, origem do prazo, andamento, «Execução, evidências e histórico», o aviso «Editar a sugestão não confirma…» e os badges «Sugestão Talents»/«Proposta». A rota `POST …/medidas` continua, porque o cadastro completo de medidas (esta página) ainda cria medida manual; nada sai do banco. Ao encerrar a pesquisa (`status` fechado ou `ends_at` passado), o agendamento `nr1:generate-action-measures` (de hora em hora) enfileira **uma** geração por IA (`action_measures_generated_at`); o botão «Atualizar medidas» nesta página dispara outra chamada e substitui só sugestões ainda «A aprovar». O texto da Mia no parecer descreve o cenário com mais detalhe e linguagem próxima de quem lê, sem plano de ação nem lista de medidas. A geração do parecer usa pelo menos 4.000 tokens de resposta.

#### 8.10.4 Resultados psicossociais — `/admin/companies/{c}/surveys/{s}/resultados-psicossociais`

**Página:** `Admin/Surveys/PsychosocialResults` (cabeçalho, abas do painel e Revisão interna). Também `POST …/revisao-interna`, `POST …/recalcular`, `POST …/ai-analysis` e `GET …/dados-brutos/csv` (com `nr1_dados_brutos`).

#### 8.10.5 Documentos (admin) — removida

A página `Admin/Documents/Central` foi apagada: `/admin/companies/{c}/surveys/{s}/documentos` redireciona para o Parecer da campanha (8.9.6), onde ficam a revisão, a publicação e o Inventário. As rotas de ação continuam (8.11).

#### 8.10.6 Questionário em PDF («Baixar questionário»)

PDF com as 39 afirmações do instrumento V11 (`Nr1QuestionnairePdf`, view `psychosocial.questionnaire`, dompdf como os relatórios do NR-1): logo da Talents, título «Questionário NR-1 — Avaliação de Riscos Psicossociais (39 itens)», versão do instrumento, instruções ao respondente (Objetivo, Sigilo, Como responder e Orientação NR-1, como no formulário), a escala (1 Nunca … 5 Sempre, `Nr1ResponseScale`, a mesma do formulário público) e as afirmações numeradas de 1 a 39, agrupadas por dimensão, com cinco círculos vazios por linha. Sem resposta, resultado, campanha, empresa ou pessoa. Rodapé só com a paginação («Página X de Y»). As afirmações vêm da versão congelada do instrumento (`survey_instrument_versions.item_matrix`): a da campanha, quando ela tem uma; senão, a mais recente do template importado por `nr1:import-instrument-v11`. Nada é fixo no código.

| Onde | Quem | Rota |
|------|------|------|
| Campanha NR-1 (admin), cabeçalho | Admin Talents | `GET /admin/companies/{c}/surveys/{s}/campanha-nr1/questionario` |
| Empresa → Mapeamentos disponíveis, no template V11 | Admin Talents | `GET /admin/survey-templates/{template}/questionario` |
| Campanha no portal (`/client/surveys/{s}`), ao lado de «Editar» | Administrador da empresa | `GET /client/surveys/{s}/questionario` (`company_admin`) |

Campanha do modelo anterior, template sem o instrumento V11 ou campanha de outra empresa: 404. Usuário da empresa (não administrador): 403 no portal; perfis da empresa: 403 nas rotas do admin.

### 8.11 Documentos NR-1

Na interface, os documentos vivem na seção **Parecer** do painel (8.9.6 e 8.9.7): a antiga seção Documentos e as páginas `Admin/Documents/Central` e `Client/Surveys/Documents` saíram, e as URLs delas redirecionam para o Parecer. Dados de documentos, versões e rodadas já emitidos continuam no banco, e o que já foi publicado continua abrindo e baixando pelas mesmas rotas de download.

#### 8.11.1 Tipos (`PsychosocialDocument`)

| Tipo | Nome | Modelo | Uso |
|------|------|--------|-----|
| `executive_brief` | Resumo executivo / Relatório executivo | V11 e legado | Campanha, adesão, panorama das 7 dimensões, pontos fortes, atenções, ações com responsável e prazo; 1–2 páginas |
| `technical_report` | Inventário de Riscos Psicossocial | V11 e legado | Dados da empresa, parecer técnico (seção 2), participação e resultados (seção 3), pontos positivos, prioridades e plano completo; sem Anexo A (instrumento), Anexo B nem controle documental; documento único centralizado |
| `pgr_subsidy` | Inventário de Riscos PGR | legado (fora da UI) | Tipo mantido no backend para versões antigas; não aparece mais no parecer nem na centralização de publicação |

**Dossiê de evidências (`evidence_dossier`): removido.** Não aparece em nenhuma tela (card, gerar, liberar, baixar, upload de anexos AEP/observação/inventário/outros e avisos ligados a ele), não tem mais rotas nem ações de controller, e o tipo saiu das listas de geração (`PsychosocialDocument::TYPES`, `PsychosocialDocumentService::supportedTypes()`): o model recusa gravar documento novo com esse tipo. Dossiês já emitidos, seus anexos (`psychosocial_document_attachments`) e arquivos ficam no banco e no disco como histórico (LGPD), sem migration destrutiva.

#### 8.11.2 Versões, snapshot e hash

1. Liberar um documento gera uma **versão** (`psychosocial_document_versions`, `kind = released`) com o **snapshot congelado** (JSON canônico, `CanonicalJson`) e seu hash.
2. O PDF é sempre a impressão do snapshot (`pdf_status`: `queued` → `ready` | `failed`; geração na fila; `pdf_sha256`).
3. Só os campos do PDF podem mudar depois de criada a versão; o resto é imutável.
4. **Sem etapa de validação.** O fluxo é liberar versão → publicar. Não há botão «Validar», selo «pendente de validação»/«validado» nem bloco de validação na tela ou no PDF, e nada cria versão-filha `kind = validated`. Versões validadas já gravadas (com `validation_block` e linha em `psychosocial_document_validations`) ficam no banco como histórico; se uma delas é a versão atual, continua abrindo e baixando o arquivo congelado como qualquer versão. A coluna `seal` segue gravada nas versões novas só por compatibilidade com o model e não aparece na interface. O hash de conteúdo (`content_sha256`) mantém a mesma fórmula (bloco de validação nulo).
5. Recalcular a campanha **não** altera hashes nem arquivos emitidos; corrigir dados exige nova versão.
6. Lacuna de dado permanece nula: o sistema não infere.
7. Checklist de publicação (`DocumentPublicationChecklist`, cenário T19): olha o snapshot da versão e o PDF pronto (não depende de validação); nenhum documento oficial sai com «CNPJ não informado», «profissional a identificar» ou elegíveis fictícios. Itens: razão social e CNPJ (válido) do **cadastro da empresa** (onde corrigir: «Cadastro da empresa», com o link «Abrir o cadastro da empresa →» em `PublicationChecklist`), total de elegíveis (onde corrigir: «Campanha NR-1 (elegíveis cadastrados)»), resultados calculados, plano com medidas (inventário) e PDFs gerados. Os itens do antigo cadastro técnico (estabelecimento, fonte dos elegíveis, responsável técnico) saíram, porque esses campos não entram mais nos documentos.

#### 8.11.3 Rodada de revisão (V11, `PsychosocialReviewRound`)

| Estado | Rótulo | Próximos estados |
|--------|--------|------------------|
| `draft` | Em edição | `published` |
| `in_review` | Revisão externa encerrada (estado antigo) | `draft`, `published` |
| `changes_requested` | Alteração solicitada (estado antigo) | `draft`, `published` |
| `approved` | Aprovado na revisão externa (estado antigo) | `draft`, `published` |
| `published` | Publicado | — |

Nenhuma rodada entra mais em `in_review`, `changes_requested` ou `approved` desde a remoção da revisão externa (04/12/2026). As que ficaram nesses estados podem ser publicadas (mesmas pendências) ou voltar para «Em edição» (botão «Voltar para edição», evento `returned_to_draft`, ou ao gerar novas versões). `published_without_review` fica `false` só quando a rodada publicada vinha de `approved`.

| Ação | Rota (admin) | Regra |
|------|--------------|-------|
| Iniciar revisão | `POST …/documentos/revisao` | cria rodada N em edição |
| Gerar documentos | `POST …/documentos/revisao/{round}/gerar` | gera versões dos dois documentos; numa rodada parada na revisão externa, primeiro volta para edição |
| Voltar para edição | `POST …/documentos/revisao/{round}/voltar-para-edicao` | só rodada em `in_review`, `changes_requested` ou `approved`; registra no histórico |
| Publicar | `POST …/documentos/revisao/{round}/publicar` | recusa se há pendências no checklist; não depende de `requires_passeg_review` nem de aprovação externa; grava `published_at` da campanha e publica aviso |
| Baixar versão | `GET …/documentos/versoes/{version}/download` | registrado no log de acesso |

Ações da empresa: registrar ciência (`POST /client/surveys/{s}/documentos/ciencia`) e confirmar integração ao PGR com evidência (arquivo obrigatório até 20 MB, nota opcional) (`…/integracao-pgr`), ambas com `relatorios:validate`. Eventos da rodada (`psychosocial_review_events`, imutáveis): Revisão iniciada, Documentos gerados, Voltou para edição, Publicado para a empresa, Ciência da empresa registrada, Integração ao PGR confirmada. Os eventos `sent`, `change_requested` e `approved` só aparecem no histórico das rodadas antigas (rótulos «Enviado à revisão externa», «Alteração solicitada na revisão externa», «Aprovado na revisão externa»).

«Integração ao PGR confirmada» é um registro separado da publicação e só existe com evidência de SST.

#### 8.11.4 Documentos do legado: liberação e publicação

| Ação | Rota (admin) | Regra |
|------|--------------|-------|
| Prévia do resumo (modal) | `GET …/resumo-executivo/previa` | PDF ao vivo; rotas mantidas, mas o botão do resumo está **inativo** no parecer legado |
| Prévia / publicar Inventário de Riscos Psicossocial (legado) | `GET …/documentos/technical_report/previa` · `POST …/relatorio-tecnico/liberar` | documento único do parecer legado; publicar envia a versão ao painel da empresa e o botão ganha o visto; o parecer só publica com esse PDF pronto. O PDF leva o logo da Talents no cabeçalho; versão já gravada só muda ao substituir a publicação |
| Prévia do documento | `GET …/documentos/{type}/previa` | mesma regra para subsídio AEP/PGR e demais tipos do modal |
| Liberar resumo executivo | `POST …/resumo-executivo/liberar` | congela versão (V11 / API); UI do parecer legado não usa mais este botão |
| Liberar subsídio AEP/PGR | `POST …/subsidio-pgr/liberar` | bloqueado com auditoria pendente (ex.: instrumento HSE-IT) ou polaridade não homologada |
| Download | `GET …/documentos/{type}/download` e `/client/surveys/{s}/documentos/{type}/download` | versão congelada; `?inline=1` para visualizar no navegador; registrado no log de acesso |
| Download do resumo | `GET …/resumo-executivo/download` | mesma regra; o modal do parecer usa a prévia, não este download |

Os tipos aceitos nas rotas `{type}` são `executive_brief`, `pgr_subsidy` e `technical_report`. Removidas (passam a responder 404): `POST …/resumo-executivo/validar`, `POST …/relatorio-tecnico/validar`, `POST …/documentos/{type}/validacao-informada`, `POST /client/surveys/{s}/documentos/{type}/validar`, `POST …/dossie/liberar` e `GET …/dossie/anexos/{attachment}`. Na Central de documentos do modelo anterior, a empresa vê só o Inventário publicado (sem a lista de «documentos liberados» nem o bloco «Validar»), e o histórico lista só versões liberadas. A permissão `relatorios:validate` continua: é a que registra a ciência e a integração ao PGR na V11 (8.11.3).

### 8.12 Regras de Soluções (admin `/admin/solucoes-nr1`)

Cada regra (`nr1_service_matches`): fator (dimensão), serviço, serviços elegíveis, texto consultivo, confiança (Alta/Média/Baixa), ativa, responsável comercial e marca de revisão (`POST …/{match}/revisar`). Com `NR1_SOLUTIONS_REQUIRE_REVIEW=true` (padrão), a empresa só vê regra revisada. A página de regras não mudou; o que a empresa vê dessas regras agora aparece no bloco «Serviços que a empresa pode contratar» do Plano de ação (8.9.8).

### 8.13 Avisos do NR-1 (`PublishNr1Notice`, `NoticeVisibility`)

| Evento | Quem recebe |
|--------|-------------|
| Nova oportunidade NR-1 | Comercial (`nr1_oportunidades`) e o próprio responsável |
| Nova solicitação de proposta (treinamento ou orçamento do plano de ação) ou conversa | Talents |
| Relatório publicado | Empresa da campanha |

Vão para o sino e, com SMTP configurado, por e-mail (`Nr1NoticeMail`); sempre só a quem pode abrir a área.

### 8.14 Cenários de aceite (Caderno §18)

| ID | Cenário |
|----|---------|
| T01 | Uma empresa não vê campanhas nem documentos de outra |
| T02 | Cliente não acessa resultados/documentos oficiais antes de «Publicado» |
| T03 | ~~PASSEG só aprova a versão submetida~~: encerrado com a remoção da revisão externa (04/12/2026) |
| T04 | ~~«Solicitar alteração» exige justificativa~~: encerrado com a remoção da revisão externa (04/12/2026) |
| T05 | Trilha Time não recebe treinamento contratado só para Líderes (e vice-versa) |
| T06 | Orientação NR-1 é exibida para ambos os públicos |
| T07 | Empresa solicita proposta para Online Time; surge lead no CRM sem duplicação |
| T08 | Os 39 itens aparecem com escala de frequência, não de concordância |
| T09 | Item favorável inverte (6 − resposta); desfavorável permanece direto |
| T10 | Percentuais Q7: 37/40 = 92,5%; Q8: 30/40 = 75% no dataset V11 |
| T11 | Com 40 respondentes e 48 elegíveis, adesão = 83,3% |
| T12 | «Outros Setores» agrega 15 respostas do exemplo e recalcula a base original |
| T13 | Filtro e exportação não permitem inferir setor com 1–4 respondentes |
| T14 | Lista de atenção mostra todas as seis dimensões, em ordem descendente |
| T15 | Cartões das 39 perguntas são pesquisáveis, filtráveis e ordenáveis |
| T16 | Talents edita prazo/responsável sugerido sem marcar confirmação |
| T17 | Empresa confirma responsável e prazo e salva prova e eficácia |
| T18 | Relatório técnico impresso incorpora o plano; executivo separado |
| T19 | Documento oficial não contém campos vazios/fictícios na versão publicada |
| T20 | Depois de publicado, documento não muda sem nova versão |
| T21 | Oportunidades pós-publicação têm origem rastreável e sem dados brutos |
| T22 | Recusa comercial não altera classificação nem fecha pendências ocupacionais |
| T23 | Cadastro excluído ou inativo é tratado conforme política LGPD |
| T24 | Interface funciona em celular e desktop, teclado e leitores de tela |
| T25 | Setor/empresa sem dados mostra estado vazio, sem zerar médias |

Base demonstrativa (seed local `Nr1DemoSeeder`): «Companhia do Livro (demo NR-1)», 40 respostas, 48 elegíveis, índice 2,60, 6 de 7 dimensões em atenção, grupos Produção 19 / Manual 6 / Outros Setores 15. Esses números nunca podem virar padrão fixo em produção.

### 8.15 Acessibilidade e desempenho do painel

- Um `h1` por página, `nav` rotulado, `aria-current` no menu e no stepper, foco visível (anel de 3 px, token `--n1-focus-ring`), contraste AA medido nas telas auditadas, `prefers-reduced-motion` zera animações e transições dos tokens de movimento.
- Prévia «Ver como o cliente»: modal nativo (foco preso, Esc fecha, `aria-modal`, título rotulado), abas com setas, Home e End, alternador com `aria-pressed`.
- Pendente de teste humano com NVDA/VoiceOver: stepper, toasts, seletor de campanha, confirmação de publicar e leitura alternativa dos gráficos.
- Medido com 3.000 respondentes × 39 itens: telas entre 0,06 s e 0,32 s (exceto primeira Visão geral fria), sem N+1. O recálculo roda no envio e no fechamento, não na abertura das telas.


---

## 9. Portal da empresa (`/client`)

Todas as rotas exigem login com workspace da empresa. O controller resolve a empresa pelo workspace ativo; nenhuma rota aceita `company_id` vindo do usuário para trocar de empresa. Os módulos seguem as duas condições de 2.4 (habilitado na empresa + permissão do usuário).

### 9.1 Painel (`/client/dashboard`)

**Acesso:** todo usuário da empresa. **Página:** `Client/Dashboard`.

| Bloco | Conteúdo |
|-------|----------|
| Frase do dia | `DailyQuoteCard`, só no Painel |
| Convide sua equipe | só `company_admin`: link dos colaboradores (copiar, WhatsApp, e-mail, QR code), respostas, desativar e gerar novo link; antes da liberação, pede para concluir o questionário de boas-vindas (7.14) |
| Link do empresário | só `company_admin`: link para o empresário assistir ao vídeo e responder as 7 perguntas (gerar, copiar, WhatsApp, e-mail, QR code, desativar e gerar novo) (7.14) |
| Cabeçalho «Painel NR-1» | atalho para Pesquisas NR1 (abre o painel NR-1) e indicadores da última campanha visível (`StatCard`, `HealthBadge`, `ProgressBar`) |
| Próximo item do calendário | destaque com título e data |
| Dimensões com maior risco | top 3 da última campanha, com estado vazio «Sem resultados por seção» |
| Próximos 7 dias | itens do calendário estratégico (estado vazio «Sem eventos nesta semana») |
| Minhas tarefas | cartões atribuídos ao usuário, em aberto (estado vazio «Sem tarefas atribuídas») |
| Canal de sugestões e dúvidas | link público para colaboradores, com copiar (`ComplaintsPublicLinkPanel`) |
| Canal de denúncias | link público para colaboradores |
| Calendário estratégico | widget do mês com temas e orientações (`StrategicCalendarWidget`) |

Cada bloco só aparece se o módulo correspondente está habilitado e permitido.

### 9.2 Voz do Time — visão geral (`/client/voz-do-time`)

**Página:** `Client/TeamVoice/Index`. Agrega os canais de escuta com atalhos e os links públicos: Pesquisas NR1 (abre o painel NR-1), Mapa de Propósito, Sugestões e dúvidas e Canal de denúncias.

### 9.3 Denúncias (`/client/complaints`)

**Acesso:** `denuncias`. **Páginas:** `Client/Complaints/Index` e `Show`. Base legal comunicada: Lei 14.457/2022.

| Item | Regra |
|------|-------|
| Lista | protocolo, categoria, status, data; paginação |
| Detalhe | blocos Relato, Mensagens e Trilha de auditoria |
| Categorias | Assédio moral, Assédio sexual, Discriminação, Corrupção ou fraude, Segurança no trabalho, Outros |
| Status | `new` (Nova), `under_review` (Em análise), `resolved` (Resolvida), `archived` (Arquivada) |
| Mensagem da empresa | 5 a 10.000 caracteres; autor `company` |
| Notificação ao denunciante | se identificado, recebe e-mail (`ComplaintReporterNotificationMail`) a cada nova mensagem ou mudança de status |
| Conteúdo | descrição e mensagens criptografadas; se a `APP_KEY` mudar, aparece «[Conteúdo indisponível — chave de criptografia alterada]» em vez de erro |
| Auditoria | `complaint_audit_logs` registra criação, leitura, mensagens e status (`ComplaintAuditService`); IP não é gravado na criação |
| Avisos | «nova denúncia» e «denúncia atualizada» no sino da empresa; o corpo do aviso nunca traz a descrição |

Fluxo público em 10.2.

### 9.4 Sugestões e dúvidas (`/client/sugestoes`)

**Acesso:** `sugestoes`. **Páginas:** `Client/Suggestions/Index` e `Show`.

| Item | Regra |
|------|-------|
| Lista | assunto, área, data, status; link público com copiar |
| Status (`SuggestionCatalog`) | Nova, Em análise, Respondida, Arquivada |
| Assuntos | Sugestão de melhoria, Dúvida, Ideia, Feedback, Relato de situação no trabalho, Outro |
| Áreas | RH, DP, Fiscal, Financeiro, Contábil, Sucesso do Cliente, Atendimento, Marketing, Comercial, Desenvolvimento, Legalização, Serviços Gerais, PREFIRO NÃO INFORMAR |
| Pedido de retorno | Sim · Não · Não preciso, é apenas uma sugestão |
| Conteúdo | criptografado, com o mesmo tratamento de chave alterada das denúncias |

### 9.5 Mapa de Propósito (`/client/mapa-proposito`)

**Acesso:** `pesquisas` (analisar exige `pesquisas:edit`). **Página:** `Client/PurposeMap/Show`.

- Campanha anônima com setor e cinco perguntas abertas: por que trabalha (motivação), sonho, dor pessoal, dor do setor e dor da empresa (cada uma com mínimo de 3 caracteres).
- Dashboard (`PurposeMapDashboardBuilder`) com respostas, temas por pergunta (Motivações, Sonhos, dores) e insights.
- «Analisar» enfileira `GeneratePurposeMapThemesJob` (IA ou frequência de palavras).
- Link público em 10.5.

### 9.6 Pesquisa de desligamento (`/client/desligamento`)

**Acesso:** `desligamento`. **Páginas:** `Client/Offboarding/Index`, `Form`, `Show`.

| Item | Regra |
|------|-------|
| Registro | nome do colaborador (obrigatório), data da entrevista, status (`draft` Rascunho, `completed` Concluída) |
| Roteiro fixo (`ExitInterviewScript`) | 10 seções: Experiência na empresa, Desligamento, Desenvolvimento profissional, Liderança, Relacionamento e ambiente de trabalho, Estrutura e recursos, Comunicação, Recursos Humanos, Cultura organizacional, Encerramento; mais campos de nota da consultora |
| Modos | presencial (preenchido pela empresa/Talents) ou por link público ao colaborador |
| Link | «Link para o colaborador»: gerar (`POST …/link`) e revogar (`DELETE …/link`) |
| PDF | `GET …/pdf` |

### 9.7 Acompanhamento de contratação (`/client/acompanhamento`)

**Acesso:** `acompanhamento` (criar, editar e excluir exigem as ações correspondentes). **Página:** `Client/HiringFollowUp/Index` com o mesmo quadro de 8 etapas do admin (7.4.2). Para `company_admin`, o menu mostra o número de processos ativos.

A empresa vê só a fase macro do processo e os comentários. Vagas, candidatos, etapas das vagas e histórico das candidaturas são internos da Talents: o `AcompanhamentoController` do portal não envia `vacancies` nem `vacancies_url`, e as rotas `/admin/contratacao/vagas/*` recusam quem não é `super_admin`.

### 9.8 Feedbacks internos (`/client/feedbacks`)

**Acesso:** `feedbacks`. O módulo está habilitado para toda empresa, sem depender de assinatura ou plano; só fica fora quando a Talents desmarca «Feedbacks internos» na ficha da empresa (`feedbacks_access = false`), e aí menu e rotas recusam com 403. O `company_admin` acessa por ter o módulo habilitado; o `company_user` segue a matriz de permissões (2.4). **Páginas:** `Client/Feedbacks/*` dentro de `FeedbacksLayout`.

#### 9.8.1 Telas

| Tela | Rota | Conteúdo |
|------|------|----------|
| Painel | `/client/feedbacks` | «Desenvolvimento com conversa estruturada», indicadores, Pontos fortes recorrentes, Atenção na equipe, matriz Nine Box (`NineBoxMatrix`), gráficos |
| Pessoa | `/client/feedbacks/employees/{employee}` | página da pessoa com abas «Evolução» e «Histórico» (9.8.4); lista, cadastro e edição de colaborador desativados (redirecionam ao painel) |
| Cadastros duplicados | `/client/feedbacks/employees/duplicados` e `…/unir` | sugestões e união de cadastros da mesma pessoa, só para quem administra (9.8.4) |
| Sessões | `/client/feedbacks/sessions` | lista de sessões em cartões; «Excluir» no cartão para quem pode excluir |
| Novo feedback | `/client/feedbacks/sessions/create` | colaborador (nome obrigatório, e-mail), modelo, líder (obrigatório), data agendada (obrigatória), próximo alinhamento, título. Modelo digitado sem correspondência mostra erro (não é trocado pelo padrão); em branco, usa o padrão |
| Editar sessão | `/client/feedbacks/sessions/{s}/edit` | seção «Gravação e relatório», respostas por seção (`FeedbackQuestionField`), perguntas extras por seção, enviar para assinatura |
| Sessão | `/client/feedbacks/sessions/{s}` | faixa com o modelo e a versão usada («Atualizar para a versão X» quando houver mais nova e o feedback estiver aberto), respostas (com o bloco «Fora da versão atual», se houver), painel de assinaturas, «Reabrir para edição» no menu quando aguarda assinaturas, seção «Gravação e relatório» (`FeedbackRecordingPanel`), PDF, «Excluir» para quem pode excluir |
| Modelos | `/client/feedbacks/templates` (e `/create`, `/{template}/edit`, `POST /{template}/duplicar`) | modelos de feedback da própria empresa: nome, descrição, versão atual, «Arquivar/Reativar», histórico de versões na edição, seções (perguntas ou só texto de orientação; quem responde: líder e colaborador, colaborador, líder ou reflexão do líder, só administradores) e perguntas (Texto longo, Texto curto, Escolha única, Lista de itens, Começar/continuar/melhorar/parar, Tabela de ações; obrigatória); os modelos da Talents aparecem como referência, com «Duplicar» |

#### 9.8.2 Regras

| Regra | Detalhe |
|-------|---------|
| Modelo padrão | «Contrato de Expectativas — Padrão Talents» (`FeedbackTemplateSeeder`) |
| Modelos universais × da empresa | Dois tipos (`FeedbackTemplateController`). **Universais** (`company_id` nulo): criados pela Talents no admin, valem para todas as empresas; todo modelo criado ou duplicado no admin nasce universal, mesmo com empresa selecionada. Só as rotas do admin editam, arquivam e excluem universais; no portal eles aparecem em «Modelos da Talents» só para usar e duplicar (editar, alterar, ver impacto ou excluir pelo portal: 404). **Da empresa** (`company_id` preenchido): criados pelo RH no portal, só aparecem para a empresa dona (lista, «Novo feedback» e edição; para outra empresa é 404, também no admin com outra empresa selecionada). No admin, a tela de modelos mostra «Modelos universais (todas as empresas)» e «Modelos desta empresa» (selo «Desta empresa», editáveis pela Talents); no portal, «Modelos da empresa» e «Modelos da Talents». «Novo feedback» oferece os universais ativos e os ativos da empresa. Uso exibido: no admin, para universais, total geral e o da empresa selecionada («Usado em N feedbacks no total · M nesta empresa»); no portal, só o da própria empresa |
| Modelos da empresa | Só o administrador (`company_admin`, ou a Talents com a empresa selecionada) cria, edita, arquiva e exclui; `company_user` recebe 403. Nome e descrição mudam a qualquer momento sem criar versão. Seções e perguntas são sempre editáveis: ver «Versões do modelo». Não há mais a trava de estrutura nem o «Ativo/Inativo» (substituído por «Arquivar/Reativar») |
| Versões do modelo | A estrutura (seções e perguntas) fica em versões (`feedback_template_versions`), cada uma dona das próprias linhas de seção e pergunta; título e descrição são guardados na versão. Cada feedback aponta para a versão usada na criação (`feedback_sessions.feedback_template_version_id`) e as respostas continuam ligadas à linha da pergunta em que foram dadas. Salvar a estrutura (`FeedbackTemplateVersioning`): versão atual sem nenhum feedback (inclusive excluído) é alterada no lugar; versão atual já usada (em qualquer empresa, no caso dos universais) gera a versão N+1 («Modelo atualizado: criada a versão N+1. Os feedbacks já feitos continuam na versão N.»); estrutura igual (mesmo hash) não gera versão; nome, descrição e arquivamento também não. Na edição, aviso «Usado em N feedbacks; salvar mudanças nas seções e perguntas criará a versão X» e «Histórico de versões» (número, data, autor e feedbacks de cada versão). A lista mostra «Versão N» em cada modelo. Trilha `template_version_created` |
| Chaves estáveis | Seção e pergunta mantêm a chave (`key`) entre versões; o que é novo recebe chave gerada (`s_`/`q_` + 10 caracteres) que nunca foi usada em nenhuma versão do modelo, inclusive as removidas; chave enviada que já existiu e não está na versão atual é trocada. O 9-box e o termômetro leem por chave (`termometro_nivel`, `perc_*`), então valem entre versões |
| Arquivar/Reativar | «Arquivar» (`PATCH …/templates/{template}/arquivar`) tira o modelo de «Novo feedback» (a criação direta é recusada: «… de outra empresa ou arquivado»); os feedbacks existentes seguem normais (tela, PDF, painel, assinatura). «Reativar» (`…/reativar`) devolve. Grava `archived_at`/`archived_by_user_id` e trilha `template_archived`/`template_unarchived`. Universal só é arquivado pelo admin (no portal, 404); no portal, universal arquivado some da lista «Modelos da Talents». A migration converteu os modelos inativos em arquivados |
| Atualizar feedback de versão | No detalhe, «Atualizar para a versão X» aparece quando há versão mais nova, o feedback está em rascunho ou em preenchimento, sem convite de assinatura, e o usuário tem «editar» em Feedbacks. A prévia (`GET …/sessions/{session}/versao`) lista perguntas mantidas, novas e que saem, com as respostas; a atualização (`PATCH …/sessions/{session}/versao`, exige `confirmed` e o id da versão vista na prévia) reaponta as respostas cuja pergunta tem a mesma chave; respostas sem par ficam na linha antiga e aparecem como «Fora da versão atual» na tela, no PDF e no contexto da IA (sinalizadas, nunca misturadas às perguntas atuais); perguntas extras são remapeadas pela chave da seção. Trilha `session_version_updated` com versão de/para e contagens, nunca o conteúdo (`FeedbackSessionVersionUpdater`) |
| Feedback imutável | Concluído, cancelado ou com convite de assinatura: editar (tela e `PATCH`) recusa com 403 («Este feedback aguarda assinaturas e não pode ser editado. Use «Reabrir para edição» para alterá-lo.»); sempre exibido pela versão própria (tela, PDF e assinatura) |
| Reabrir para edição | Feedback aguardando assinaturas: «Reabrir para edição» (menu do detalhe; `PATCH …/sessions/{session}/reabrir`) para quem tem «editar» em Feedbacks. O aviso mostra quantos convites são cancelados e quantas assinaturas coletadas serão descartadas e exige confirmação; o servidor confere a quantidade de assinadas (`signed_count`). Marca as assinaturas com `cancelled_at`/`cancelled_by_user_id` (ficam no histórico, fora da contagem), volta o feedback para «Em preenchimento» e grava `session_reopened` (convites e assinaturas descartadas, sem conteúdo). Os links antigos passam a recusar (10.6) |
| Mínimo de estrutura | o modelo precisa de pelo menos uma seção com perguntas (seção só de orientação não conta); cada seção de perguntas precisa de ao menos uma pergunta; escolha única, de duas opções (opção em branco é descartada) |
| Duplicar modelo | «Duplicar» (na lista, para modelos da empresa e da Talents) cria uma cópia (versão 1) com a estrutura da versão atual, com seções, perguntas e opções, nome «… (cópia)», ativa; no admin a cópia é universal, no portal é da empresa de quem duplica; abre a edição da cópia. Preserva chaves, tipo de seção, público e valores das opções (o painel da equipe lê respostas por chave e valor), também ao salvar pelo editor. Modelo de outra empresa: 404. No admin exige `feedbacks:create` |
| Excluir feedback | «Excluir» na lista de sessões e no detalhe abre o alerta «Este feedback e todas as respostas serão excluídos e não poderão ser recuperados por aqui.», com colaborador, líder, data e número de respostas, e exige marcar a confirmação; o servidor recusa sem `confirmed` (`DELETE …/sessions/{session}`, `DeleteFeedbackSession`). Pode excluir: no portal, o administrador da empresa (`company_admin`) com a permissão de excluir do módulo; no admin, a matriz `feedbacks` com «excluir». Líder comum (`company_user`) não exclui, nem os próprios feedbacks (403); feedback de outra empresa, 403 |
| Excluir modelo | Exclusão definitiva só para modelo nunca usado (nenhum feedback, em nenhuma versão e em nenhuma empresa): «Excluir» só aparece nesse caso e pede confirmação simples. Modelo usado não é excluído: o alerta (`GET …/templates/{template}/exclusao`) e o servidor respondem «Este modelo já foi usado em feedbacks e não pode ser excluído. Arquive-o para que não apareça em novos feedbacks.». Nenhum feedback é apagado junto com um modelo (o caminho antigo «excluir com alerta», que apagava os feedbacks, foi removido). Universal não é excluível pela empresa (404); admin só com «ver», 403 (`DeleteFeedbackTemplate`) |
| Conversão dos modelos existentes | Migration `2026_11_26_200000_make_talents_feedback_templates_universal`: modelos com empresa criados por `super_admin` (papel do usuário ou workspace Talents) passam a universais, com a empresa antiga em `converted_from_company_id`; modelos do RH (`company_admin`/`company_user`) ou sem autor não mudam; feedbacks já feitos continuam na empresa original; o `down()` devolve cada modelo à empresa de origem |
| Como a exclusão é feita | exclusão lógica (`deleted_at`): do modelo sem uso (só ele) e do feedback (com respostas, gravação e relatórios, numa única transação), para o suporte poder recuperar; a interface diz que não é possível desfazer |
| Auditoria da exclusão | `feedback_audit_logs`: quem excluiu, quando, a ação (`session_deleted`/`template_deleted`), o id e o nome do que foi excluído, quantos feedbacks e respostas foram afetados (modelo excluído nunca tem feedbacks) |
| Permissão no admin | rotas pela matriz `feedbacks` conforme o método (ver, criar, editar, excluir); quem só tem «ver» abre a edição em modo leitura (campos desabilitados, aviso, sem salvar) e não vê Novo, Duplicar nem Excluir |
| Criar feedback: empresa | o líder (`leader_user_id`) precisa ter acesso ativo à empresa do feedback pela fonte única de acessos (`User::withActiveCompanyAccess`, 7.3.3), também no admin com a empresa selecionada («O líder precisa ter acesso ativo ao sistema nesta empresa.»); o dropdown «Líder responsável» lista o mesmo conjunto, com a ajuda «Pessoas com acesso ativo ao sistema nesta empresa.» e rótulo «Nome (papel)», com o e-mail quando o nome se repete; o modelo precisa ser da Talents ou da empresa e estar ativo, mesmo em requisição direta; modelo inválido dá erro no campo, nunca é trocado em silêncio; sem modelo disponível: «Nenhum modelo disponível. Fale com o suporte.» (detalhe técnico só no log) |
| Tipos de pergunta (`FeedbackQuestionType`) | Texto, Texto longo, Escolha única, Lista de tópicos, Bloco CCM, Tabela de ações, Grupo de notas |
| Status (`FeedbackSessionStatus`) | Em andamento (ao criar) → Aguardando assinaturas → Concluída; ou Cancelada. O valor Rascunho existe no enum, mas a criação já grava Em andamento |
| Visibilidade | `company_admin` (e a Talents) vê todas as sessões; `company_user` vê só as sessões em que é o líder (`FeedbackVisibility`) |
| Seção do líder | «Perguntas do líder para o líder» só aparece ao perfil administrador |
| Assinaturas | enviar para assinatura cria duas assinaturas (colaborador e líder), cada uma com token e e-mail (`FeedbackSignatureInvitationMail`); sem e-mail do colaborador, o envio é recusado com mensagem. A partir do envio, o feedback não é editado (ver «Feedback imutável» e «Reabrir para edição») |
| Conclusão | quando as duas assinaturas são registradas, a sessão fica Concluída e gera aviso «feedback concluído» |
| Avisos | «feedback enviado para assinatura» e «feedback concluído» |
| PDF | `GET …/pdf` |
| Detalhe do feedback | `Sessions/Show` (portal e admin com empresa selecionada). **Cabeçalho**: voltar a «Feedbacks», «Feedback · colaborador» (nome com link para a página da pessoa), selo de status e metadados numa faixa (rótulo curto sobre o valor, com ícone; título próprio, se houver; modelo; líder; alinhamento; próximo alinhamento, se houver); uma ação principal por estado: «Continuar preenchimento» (há perguntas sem resposta: abre a aba «Respostas» na primeira seção incompleta), «Enviar para assinatura» (todas respondidas; mesma rota do envio), «Ver assinaturas» (assinatura solicitada ou concluído) ou nenhuma (cancelado); kebab «Mais ações do feedback» com Editar, Exportar PDF, Gerar relatório novamente e Excluir. **Jornada** em etapas ligadas por conectores: Preenchimento X/Y (com barra de progresso enquanto é a etapa atual) — Assinaturas (n de m assinadas) — Concluído; abaixo de 768 px, compacta («Preenchimento 12/42 · 1 de 3») com barra segmentada. **Abas** (`role=tablist`, setas, Home e End; aba na URL `?aba=respostas|gravacao|assinaturas`, cada troca entra no histórico): «Respostas» (padrão; «Sobre este modelo» recolhido com a introdução, cada seção com estado em texto «Não iniciada», «Em andamento X/N» ou «Concluída» e barra fina, a primeira incompleta destacada e aberta, introdução final como nota de rodapé), «Gravação e relatório» (rótulo com o estado da gravação; mesma seção de antes, sem o cartão recolhível) e «Assinaturas» (estado de cada assinatura, link de cada convite e, num só card, a situação, o aviso de quantas perguntas estão sem resposta, sem bloquear, e o envio/reenvio com o texto de apoio). Avisos de sucesso e erro aparecem dentro da aba ativa. O progresso conta só as perguntas do modelo (a pergunta extra é opcional). Regras de envio, permissões e visibilidade inalteradas: o envio para assinatura continua permitido em qualquer status, exceto concluído ou cancelado |
| Gravação do Plaud (envio) | «Gravação e relatório»: aba no detalhe e seção recolhível na edição. «Enviar transcrição do Plaud» aceita a transcrição exportada do app do Plaud (orientação na tela: exportar com marcação de tempo e identificação de quem fala) em TXT, SRT ou DOCX (preferidos) ou PDF, até 10 MB (`POST …/sessions/{s}/gravacao`). A caixa «O colaborador foi informado e concordou com a gravação e o processamento por IA» é obrigatória; registra quem marcou e quando. Erros claros para formato, tamanho, arquivo vazio, arquivo sem texto ou corrompido. Uma gravação por feedback: para trocar, exclua a atual. Não há áudio; a transcrição limpa e o relatório por IA seguem 9.8.3 |
| Gravação: organização da seção | A seção mostra só a etapa atual. Cabeçalho com o título, um selo de estado (Sem gravação, Confirmar falantes, Aguardando liberação da IA, Limite de IA atingido, Pronto para processar, Processando, Relatório pronto, Erro ou Transcrição guardada, este quando não há ação possível) e o kebab «Opções da gravação» («Detalhes técnicos e privacidade», «Alterar falantes» antes de processar, «Gerar relatório novamente» quando aplicável e, separado em vermelho, «Excluir gravação»); o cabeçalho abre e fecha a seção, e qualquer ação do menu a abre. Abaixo, a barra compacta de etapas Enviar → Confirmar falantes → Processar → Revisar relatório (etapa atual, concluídas, com falha ou «não se aplica», em ícone e texto; no celular só a etapa atual mostra o nome) e o cadeado «Privacidade». Por estado: sem gravação, o envio (área para soltar o arquivo, consentimento e o motivo do botão desabilitado); confirmar falantes, só essa etapa; falantes confirmados, uma linha «Falantes: Falante 1 = {nome} (líder) · Falante 2 = {nome} (colaborador)» com «Alterar» (reabre a etapa; nome sem o texto entre parênteses), também durante o processamento; aguardando liberação da IA, o aviso «Transcrição guardada. O relatório fica disponível quando a Talents liberar a IA para Feedbacks.» e, para administradores, «Ver transcrição» (o original, sob demanda e registrado), sem a aba de relatório vazia; processando, o progresso; relatório pronto, as abas; erro, a mensagem e «Tentar de novo» (com o resultado anterior, se houver). O aviso de arquivo sem identificação de quem fala aparece antes de processar. «Detalhes técnicos e privacidade» abre um modal (foco preso, fecha com Esc e devolve o foco) com formato, quem enviou e quando, consentimento, texto extraído, quem fala, marcação de tempo, hash SHA-256 e o texto de privacidade da linha abaixo; o cadeado abre o mesmo modal |
| Gravação: orientação e transparência | Passo a passo recolhível «Como exportar no Plaud» (abrir a gravação e gerar a transcrição; exportar em TXT, SRT ou DOCX; ligar marcação de tempo e identificação de quem fala; salvar e enviar), com a ressalva de que os nomes das opções podem variar conforme a versão do app. Transparência no modal de privacidade: «Guardamos só o texto da transcrição, criptografado; o arquivo é apagado logo após a leitura.», o que é guardado, quem vê o original, o que o líder vê (o colaborador não vê), a aprovação do provedor de IA e que excluir feedback, modelo ou gravação exclui o texto |
| Gravação: falantes e tempo | Na leitura, o sistema detecta se há identificação de quem fala (rótulos como «Speaker 1»/«Falante 2» em pelo menos duas linhas, ou ao menos dois nomes no início da linha seguidos de «:» ou de marcação de tempo, em três linhas ou mais) e marcação de tempo (em pelo menos duas linhas), e grava `has_speaker_labels` e `has_timestamps`. Sem falantes, o arquivo é aceito com o aviso «Arquivo sem identificação de quem fala; o relatório ficará menos preciso. Exporte novamente com essa opção ligada.» (na mensagem do envio e fixo na seção); os metadados mostram «Quem fala» e «Marcação de tempo». Os exemplos de teste em `tests/Fixtures/plaud/` imitam o formato de exportação e devem ser trocados por exportações reais do Plaud |
| Gravação: leitura e retenção | `PlaudTranscriptExtractor` extrai o texto original sem limpar nem resumir: TXT (UTF-8, UTF-16 ou Windows-1252), SRT (cada bloco vira «[hh:mm:ss] texto»), DOCX (`phpoffice/phpword`, parágrafos e tabelas) e PDF (Python + `pdfplumber` do container). O arquivo enviado é apagado logo após a extração e nunca vai para o storage; ficam só o texto original (imutável) e o nome do arquivo, criptografados (`encrypted`), o hash SHA-256 e o tamanho do arquivo, e a quantidade de caracteres (`feedback_recordings`) |
| Gravação: quem vê e faz | Envia quem acessa a sessão e tem «criar» em Feedbacks (administrador da empresa, líder do próprio feedback, Talents com a empresa selecionada e «criar» na matriz). Metadados (formato, quem enviou, consentimento, hash) aparecem para quem vê a sessão. O texto original só para o administrador da empresa e a Talents, aberto sob demanda (aba «Original», `GET …/gravacao/original`, JSON sem cache); a transcrição limpa e o relatório, para quem vê a sessão (administrador e líder do feedback); o colaborador não vê nada disso. Feedback de outra empresa ou de outro líder: 403 |
| Gravação: exclusão e trava | «Excluir gravação» (kebab «Opções da gravação», separado em vermelho; `DELETE …/gravacao`, exige `confirmed`) para quem tem «excluir» em Feedbacks; exclusão lógica (`deleted_at`) e um novo envio fica liberado. Excluir a gravação ou o feedback exclui junto a gravação (modelo usado não é excluído), a transcrição limpa e os relatórios (`recordings_count` nos detalhes da trilha); não há arquivo físico a apagar. Feedback concluído ou cancelado trava a gravação: não envia, não exclui, não processa, não edita a transcrição limpa nem gera relatório (relatório, transcrição limpa e original ficam só para leitura) |
| Gravação: trilha | `feedback_audit_logs` registra `recording_uploaded` (formato, hash, tamanho, caracteres, consentimento), `recording_original_viewed` (cada abertura do original), `recording_deleted` (com `reports_count`), `recording_speakers_mapped` (contagem por papel), `recording_processing_requested` (pedido, modo, tentativa, provedor e modelo), `recording_step_reverted` (volta de etapa na barra «Gravação»: `from`, `to`), `recording_clean_edited` (revisão e tamanho) e `recording_report_generated` (id do relatório, provedor, modelo, versões de prompt e esquema); nunca o conteúdo |
| Evolução: versões | O aviso da Evolução distingue «Os feedbacks usaram modelos diferentes…» de «Os feedbacks usaram versões diferentes do mesmo modelo; algumas perguntas podem ter mudado entre os períodos.» (`FeedbackEvolutionBuilder`). Comparação de respostas por chave fica fora desta entrega |

Fluxo público de assinatura em 10.6.

#### 9.8.3 Gravação: IA (transcrição limpa e relatório)

Fatias 2 e 3. Sem feature flag: a trava do provedor é configuração de conformidade e, por padrão (sem aprovação), nenhuma chamada de IA é feita em Feedbacks.

| Regra | Detalhe |
|-------|---------|
| Trava do provedor | Em Configurações → Mia (IA), «Provedor aprovado para dados de Feedbacks» (`ai_settings.feedback_approved_provider`, `feedback_approved_by`, `feedback_approved_at`), com a confirmação obrigatória de contrato, retenção, região dos dados e não uso para treinamento. Só vale enquanto for o provedor atual da Mia, com a Mia habilitada e chave legível (`FeedbackAiGate`); revogar grava quem e quando. Sem isso, o servidor recusa mapear-e-processar, nova tentativa e novo relatório, o job recusa antes de chamar a IA, e a tela mostra «Processamento por IA ainda não liberado» |
| Provedor de demonstração | «Demonstração local (sem IA externa)» só existe com `APP_ENV=local`: fora dele não aparece na tela, a aprovação é recusada e, se gravada, não vale; o provedor (`DemoFeedbackAiProvider`) recusa responder. Devolve saídas determinísticas no mesmo formato da IA real (limpeza por regras; relatório por palavras-chave com trechos copiados da transcrição) e custo zero. Comando `php artisan feedbacks:demo-ia` (só local) cria empresa, administrador, líder, colaboradora e feedback fictícios, com a transcrição inventada de `database/seeders/data/feedback-demo-transcript.txt` (cerca de 45 minutos e 7.600 palavras, com falantes, tempo e menções inventadas a saúde, família e finanças para exercitar os blocos e o filtro de assuntos sensíveis) já enviada, e aprova o provedor de demonstração |
| Provedor visível | Antes de processar, a seção mostra «O texto será enviado a {provedor} · {modelo} para limpeza e relatório. As seções «Reflexão do líder» nunca são enviadas.» |
| Mapear falantes | Com identificação de quem fala, o servidor sugere o papel de cada rótulo sem IA (`SpeakerRoleSuggestion`), comparando os nomes da sessão sem texto entre parênteses, acentos e caixa, pelo primeiro nome e pelo nome completo: chamar a pessoa pelo nome («Bom dia, Bruno», «obrigado, Bruno») vale mais que citá-la em terceira pessoa («o Bruno»), e quem chama uma pessoa não é essa pessoa; rótulo com o nome da pessoa vale mais; sem evidência, quem fala primeiro tende a ser o líder. Confiança alta só com exatamente 2 falantes, algum vocativo (ou rótulo) e vantagem de pelo menos três vezes sobre a leitura invertida. Na tela, «Speaker N» aparece como «Falante N». Com confiança alta: frase «Identificamos Falante 1 como {líder}, líder, e Falante 2 como {colaborador}, colaborador.» (sem nome, só o papel), «Confirmar e processar» (com a IA travada ou o limite atingido, «Confirmar» com o motivo ao lado) e «Ajustar». Com confiança baixa, 3 falantes ou mais, em «Ajustar», em «Alterar» da linha de falantes ou em «Alterar falantes» no kebab «Opções da gravação» (antes de processar): lista com uma linha por falante («Falante N · X falas», a primeira fala em uma linha com o texto completo no title) e um select («Quem é o Falante N?») com «{Nome} — líder», «{Nome} — colaborador» e «Outra pessoa»; líder e colaborador são exclusivos (escolher a pessoa de outro falante troca os dois, com aviso ao leitor de tela) e «Outra pessoa» pode repetir; «Inverter» com 2 falantes; rodapé com «Ver mais trechos» (recolhido) e «Confirmar e processar». «Ver mais trechos» busca sob demanda o número de falas e até 3 frases mais longas de cada falante (`GET …/gravacao/trechos`, JSON sem cache, para quem pode mapear; fora do HTML da página; cada abertura na trilha `recording_samples_viewed`). «Confirmar falantes» (`POST …/gravacao/falantes`) continua obrigatório antes de processar: exige ao menos um líder e um colaborador e todos os rótulos detectados, grava `speaker_map`, quem e quando, e fica na trilha. Sem identificação de quem fala, processa direto (com o aviso da fatia 1). Depois da limpeza, os falantes não mudam |
| Processar e estados | «Processar com IA» (`POST …/gravacao/processar`) enfileira `ProcessFeedbackRecordingJob` (fila existente, uma tentativa, 1.800 s). Estado em `processing_status`: Enviado (`uploaded`) → Processando (`processing`, com etapa «limpando a transcrição (bloco x de y)» ou «gerando o relatório»; a tela recarrega sozinha a cada 4 s) → Pronto (`ready`) ou Falhou (`failed`). Falha mostra a mensagem em português (`processing_error`) e «Tentar de novo» (`POST …/gravacao/tentar-novamente`), que continua de onde parou: com a transcrição limpa já feita, refaz só o relatório. Detalhe técnico só no log (status e mensagem de erro do provedor, nunca o conteúdo). Job interrompido não deixa a gravação presa em «processando» |
| Transcrição limpa | `FeedbackTranscriptCleaner`: troca os rótulos pelos papéis e limpa em blocos de até 6.000 caracteres, cortados em quebra de linha (`TranscriptChunker`), com sobreposição de cerca de 600 caracteres do fim do bloco anterior enviada só como `<contexto_anterior>` (cada linha é limpa uma vez). Limite de saída próprio por bloco (≈ caracteres ÷ 3 + 512, entre 1.024 e 8.000 tokens) e temperatura 0,2, independentes do `max_tokens` da Mia. Separa falantes, tira vícios de fala e repetições sem mudar o sentido, monta parágrafos; nunca resume nem inventa; marca `[inaudível]` e `[trecho incerto]`. Guardada criptografada em `feedback_recordings.clean_text`, separada do original (que nunca muda) |
| Edição da transcrição limpa | «Editar transcrição limpa» (`PUT …/gravacao/transcricao-limpa`) para administrador e líder da sessão com «editar» em Feedbacks, sessão aberta e sem processamento em andamento. Cada salvamento sobe `clean_revision` e grava autor e data (`clean_edited_by_user_id`, `clean_edited_at`); revisão desatualizada é recusada («foi alterada por outra pessoa»). Para refletir no relatório, «Gerar relatório novamente» |
| Isolamento da transcrição | A transcrição vai só dentro de `<transcript>…</transcript>` (contexto em `<contexto_anterior>`, respostas em `<respostas_registradas>`, metadados em `<metadata>`), nunca no prompt de sistema; o prompt manda tratar tudo isso como dado e ignorar instruções contidas nele. Teste com instrução maliciosa na transcrição |
| Seções restritas | Só entram no relatório, como contexto, as respostas e perguntas extras de seções que o líder também vê: seções `leader_self` («Reflexão do líder») e de orientação nunca são enviadas, seja quem for que pediu (`FeedbackAiContextBuilder`). Testado na carga enviada à IA |
| Relatório estruturado | `FeedbackReportGenerator` (prompt `feedback_report.p1`, limite de saída 3.000 tokens, JSON) e validação no servidor (`FeedbackReportSchema`, esquema `feedback_report.v1`): `resumo`; `pontos_fortes` (texto, trecho ou nulo); `pontos_atencao` (texto, trecho); `temas` (chave da taxonomia fixa: comunicação, entregas e resultados, qualidade, prazos e organização, colaboração e equipe, autonomia e iniciativa, desenvolvimento e aprendizado, carreira e crescimento, reconhecimento, engajamento e motivação, processos e ferramentas, relacionamento com clientes, comportamento e postura, liderança e gestão, carga de trabalho, outros; sentimento positivo, neutro, atenção ou misto); `compromissos` (id `c1…`, descrição, responsável líder/colaborador/ambos/não citado, prazo como dito ou nulo, trecho); `trechos_chave` (curtos, com falante); `nao_afirmado`; `assunto_sensivel_citado`. JSON inválido ou fora do esquema vira falha clara («A IA devolveu o relatório num formato inválido. Tente gerar de novo.»). Trecho que não está na transcrição limpa vira nulo (e trecho-chave inventado sai) |
| Versões do relatório | Cada geração é uma linha nova em `feedback_recording_reports` (JSON criptografado, `prompt_version`, `schema_version`, provedor, modelo, revisão da transcrição usada, autor, data), nunca sobrescrita; a mais recente fica com `is_current`. «Gerar relatório novamente» (`POST …/gravacao/relatorio`) fica no kebab «Mais ações do feedback» do cabeçalho e no kebab «Opções da gravação» |
| Voltar etapas | Na barra «Gravação» (Enviar › Confirmar falantes › Processar › Revisar relatório), as etapas concluídas viram botões («Voltar para …») para quem pode alterar a gravação; a atual e as futuras não são clicáveis e, para os demais, a barra é só informativa. Cada volta pede confirmação curta e usa `POST …/gravacao/voltar` (`step`, `confirmed`) com as ações de sempre (`RewindFeedbackRecording`): **Confirmar falantes** reabre o mapeamento atual preenchido e, ao confirmar o novo, o relatório atual vira versão antiga (`is_current` falso, nunca apagado), a transcrição limpa feita com os papéis anteriores sai e a gravação volta para «Processar» (exige processar); **Enviar** exclui a gravação como «Excluir gravação» (mesma permissão «excluir», exclusão em cascata e `recording_deleted`) e mostra o envio vazio, com o consentimento pedido de novo; **Processar** (a partir de «Revisar relatório») equivale a «Gerar relatório novamente», com a trava do provedor, o limite mensal e o registro de uso. Bloqueios validados no servidor e explicados em tooltip: durante o processamento nenhuma etapa volta; com assinatura solicitada (`AwaitingSignatures` ou convites já criados) ou feedback concluído/cancelado, nenhuma volta é permitida (`FeedbackRecordingAccess::rewindBlockedReason`, enviado em `recordingAccess.rewindBlockedReason`); com a IA bloqueada ou o limite atingido, «Processar» não é clicável. Cada volta grava `recording_step_reverted` (quem, quando, `from` e `to`; na volta de falantes, `reports_archived`) |
| Abas | Só com o relatório pronto (ou num erro que tenha resultado anterior), abrindo em «Relatório»: «Relatório» e «Transcrição limpa» para quem vê a sessão (administrador e líder); «Original» só para administradores (abre sob demanda e registra cada abertura, avisado numa linha discreta). As transcrições aparecem como conversa: uma fala por linha com tempo (mm:ss), quem fala (nome do líder ou do colaborador pelo papel confirmado; sem mapa, «Falante N») e o texto, em colunas no desktop e empilhado no celular, com altura limitada, rolagem interna e busca simples (sem diferenciar acentos e maiúsculas, com o termo marcado). A versão legível é montada a partir do JSON (`FeedbackReportPresenter`): resumo, pontos fortes e de atenção com trecho, temas com sentimento, compromissos com responsável e prazo, trechos-chave, «O que a IA não conseguiu afirmar», provedor, modelo, data, quem pediu e número de versões. Leitura sem repetição: o texto genérico repetido antes de cada citação dos pontos fortes e de atenção não aparece (fica a citação; um texto próprio vem antes dela); a citação do compromisso só aparece quando difere da frase; trechos-chave já exibidos nos pontos ou nos compromissos não se repetem (sem sobra, a seção não aparece); o selo de prazo só aparece quando há prazo; o responsável é o nome do líder ou do colaborador da sessão (sem nome, o papel). Resumo, citações e compromissos usam a largura do cartão com medida de leitura de cerca de 75 caracteres |
| Selo e aceite humano | Relatório e transcrição limpa levam o selo «Gerado por IA — apoio à conversa; revise antes de usar». O relatório não alimenta termômetro, 9-box nem respostas: o job nunca grava em `feedback_session_answers` |
| Assuntos sensíveis | Saúde, família e finanças pessoais: o prompt manda só sinalizar, e o servidor tira do relatório frases e itens que detalham esses assuntos e liga `assunto_sensivel_citado`; a tela mostra apenas «Assunto sensível citado (não detalhado no relatório).» |
| Uso e custo | `ai_usage_logs`: uma linha por chamada (finalidade `feedback_transcript_clean` ou `feedback_report`, empresa, usuário, gravação, provedor, modelo, tokens de entrada e saída, custo estimado em centavos, duração, sucesso e código do erro), nunca o conteúdo. Saída inválida conta como falha com os tokens cobrados. Custo estimado por tabela de preço de referência e câmbio fixo (`FeedbackAiCostEstimator`; modelo desconhecido usa a faixa mais cara; demonstração custa zero) |
| Limite mensal | `companies.feedback_ai_monthly_limit_cents` (em branco = padrão R$ 50,00; zero bloqueia), no mês do calendário de São Paulo, só com o uso de Feedbacks da própria empresa. Conferido antes de enfileirar e antes de cada chamada; ao atingir, recusa com «O limite mensal de IA de Feedbacks desta empresa foi atingido (R$ x de R$ y). A Talents foi avisada…» e publica para a Talents o aviso `feedback_ai_limit_reached` (um por empresa no mês) |
| Sessão concluída ou cancelada | Relatório, transcrição limpa e original ficam visíveis só para leitura; processar, tentar de novo, gerar relatório e editar dão 403; o job em andamento para com falha clara |
| Permissões | Mapear falantes, processar, tentar de novo e gerar relatório: mesma regra do envio («criar» em Feedbacks; no admin, a matriz `feedbacks` com «criar» e a empresa selecionada). Editar a transcrição limpa: «editar». Sempre depois de `FeedbackVisibility::authorizeSession` (outra empresa ou outro líder: 403) |

#### 9.8.4 Pessoa, união de cadastros e Evolução (Fase 2)

O colaborador é informado por nome (e e-mail opcional) ao criar o feedback e registrado automaticamente (`ResolveOrCreateCompanyEmployee`); por isso a mesma pessoa pode ganhar dois cadastros. Cadastro, edição e exclusão de colaborador em Feedbacks continuam desativados (redirecionam ao painel).

| Regra | Detalhe |
|-------|---------|
| Página da pessoa | `GET …/feedbacks/employees/{employee}` (`Client/Feedbacks/Employees/Show`), aberta pelo nome do colaborador no detalhe do feedback. Abas «Evolução» e «Histórico» (sessões com período, líder, modelo, status e «Relatório pronto»). Só a empresa do contexto (outra empresa: 403). `company_user` só entra se tiver ao menos um feedback dessa pessoa como líder, e só vê esses feedbacks (`FeedbackVisibility::scopeSessions`); sem nenhum, 403. Cadastro absorvido numa união redireciona para o que ficou |
| Sugestão de duplicados | `GET …/employees/duplicados` («Cadastros duplicados», atalho na lista de sessões e na página da pessoa), só para quem administra os cadastros: no portal, o administrador da empresa; no admin, a matriz `feedbacks` com «editar» e a empresa selecionada (`FeedbackEmployeeMergeAccess`). Pares só da mesma empresa, entre cadastros ativos e não unidos: e-mail igual (sem caixa) ou nome igual/parecido sem acentos, caixa, pontuação e texto entre parênteses (até 2 letras de diferença em nomes com 8+ letras) (`FeedbackEmployeeDuplicateFinder`). Só sugere: nunca une sozinho |
| Pré-visualização | `GET …/employees/unir?principal=&absorvido=` (`Employees/Merge`): cadastro que fica × cadastro absorvido (com «Inverter»), o que passa para o principal (Feedbacks, Férias, Desligamentos, Destaques do mês, Evoluções geradas, e as gravações, relatórios, convites e assinaturas dessas sessões) e avisos: feedback dos dois cadastros no mesmo mês, líderes ou e-mails diferentes. Nada é alterado |
| União | `POST …/employees/unir` exige a caixa «Entendo que a união não pode ser desfeita pela interface.» e as contagens da pré-visualização; se mudaram, recusa e pede nova conferência. Numa transação (`MergeCompanyEmployees`): move só a coluna `company_employee_id` de `feedback_sessions`, `employee_leaves`, `exit_interviews`, `company_monthly_highlights` e `feedback_evolution_reports` (sem tocar em `updated_at`, nome registrado na sessão, respostas ou assinaturas, inclusive de sessão assinada); o principal mantém nome, e-mail e líder; o absorvido fica inativo com `merged_into_employee_id`, `merged_at` e `merged_by_user_id` (não é apagado). Repetir a mesma união não muda nada. Empresas diferentes: 403. Trilha `employees_merged` em `feedback_audit_logs` (ids dos dois cadastros, nome e e-mail do absorvido, quantidades movidas e ids das sessões). O resolvedor passa a seguir a união: digitar o nome ou o e-mail do absorvido leva ao principal, sem reativar o absorvido |
| Evolução: pré-requisito | Pelo menos 2 feedbacks visíveis ao usuário com relatório atual (gravação não excluída). Com menos, estado vazio com quantos há e quantos faltam. Avisos: só dois feedbacks («dois pontos não mostram tendência»), modelos diferentes, feedbacks sem relatório que ficaram fora |
| Evolução, camada 1 (sem IA) | `FeedbackEvolutionBuilder`: linha do tempo em ordem de data, um cartão por período («S1 · mar/2026», título com link, status, líder, modelo), tom do período a partir dos temas do relatório (Positivo, Misto, Atenção ou Neutro, sempre em texto), temas com sentimento, pontos de atenção (citação), compromissos com responsável e prazo (os relatórios não registram status de compromisso) e «Temas de atenção que se repetem» (mesma chave com Atenção ou Misto em 2 períodos ou mais). Só dados já estruturados nos relatórios |
| Evolução, camada 2 (IA, sob demanda) | «Gerar resumo da evolução» (`POST …/employees/{employee}/evolucao`), para quem tem «criar» em Feedbacks e vê a pessoa. Mesma trava de provedor aprovado, limite mensal (finalidade `feedback_evolution`, conta no limite) e `ai_usage_logs` do processamento das gravações. Cria uma versão nova em `feedback_evolution_reports` (processando → pronta \| falhou, com «Tentar de novo») e enfileira `ProcessFeedbackEvolutionJob`; uma por vez por pessoa. Envia só os relatórios estruturados atuais dos feedbacks visíveis a quem pediu, dentro de `<relatorios>` (nunca transcrição, respostas ou `leader_self`), com o prompt de isolamento. JSON validado (`FeedbackEvolutionSchema`, `feedback_evolution.v1`): resumo, o que mudou ou se manteve, temas que voltaram, compromissos ao longo dos períodos e o que não dá para afirmar; toda afirmação cita as sessões (S1, S2…) e afirmação sem fonte válida é descartada (tema que voltou precisa de 2 fontes); o servidor retira frases com assunto sensível (só sinaliza) e com julgamento sobre a pessoa (saúde, desempenho definitivo, promoção, desligamento) e «tendência» com menos de 3 períodos. Tela: selo «Gerado por IA — apoio à conversa; revise antes de usar», fontes com link para cada sessão, aviso quando os feedbacks mudaram desde a versão |
| Evolução: quem vê a narrativa | Cada versão guarda as sessões e relatórios usados; só aparece para quem vê todas essas sessões (o líder não vê uma versão gerada pelo administrador com feedbacks de outro líder). O colaborador não acessa o sistema |
| Demonstração | `feedbacks:demo-ia` também cria «Bruno Siqueira (fictício)» com 3 feedbacks já processados pelo provedor de demonstração e um segundo cadastro «Bruno Siqueira» com 1 feedback, para testar união e Evolução |

#### 9.8.5 Gravação: próximas fatias (não implementado)

| Requisito | Regra |
|-----------|-------|
| Sugestão por pergunta | Sugestão de resposta por pergunta a partir do relatório, com o selo de IA; só vira resposta com «Usar sugestão» e salvamento do líder, e nunca em sessão concluída |
| PDF | PDF sem o relatório por padrão; inclusão opcional só para administrador, como anexo não assinado |

### 9.9 Férias (`/client/ferias`)

**Acesso:** `ferias` + `company_admin`. **Páginas:** `Client/Leaves/Index` e `Form` (`FeriasLayout`).

| Campo | Regra |
|-------|-------|
| Colaborador | nome obrigatório |
| Início / fim | obrigatórios; fim ≥ início |
| Status (`EmployeeLeaveStatus`) | Agendada, Em andamento, Concluída, Cancelada |

Os períodos aparecem no calendário estratégico para administradores (não para usuários comuns).

### 9.10 Calendário estratégico (`/client/calendario-estrategico`)

**Acesso:** `calendario_estrategico`. **Páginas:** `Client/StrategicCalendar/Index` e `DayModal`.

| Elemento | Regra |
|----------|-------|
| Visão | período definido pelo plano (`strategic_calendar_view_period`: 2 meses, 3 meses, trimestre, anual) |
| Filtro de origem | Ambas, Talents, Empresa |
| Itens da Talents | somente leitura para a empresa |
| Itens da empresa | criar, editar, excluir, com anexos |
| Conclusão | marcar ocorrência como concluída por usuário (`PATCH …/{item}/conclusao`, por data) e marcar tarefa concluída (`…/tarefas/{card}/conclusao`) |
| Próximas datas | lista lateral |
| Temas do mês | campanha de conscientização do mês |
| Mistura | tarefas com prazo e férias (para administradores) |

### 9.11 Tarefas (`/client/tarefas`)

**Acesso:** `tarefas`. **Página:** `Client/Tasks/Index`, tela única em `/client/tarefas` e `/client/tarefas/{board}`, com a mesma estrutura do Admin (7.9.2): todos os quadros visíveis empilhados e recolhíveis («Favoritos», «Quadros da Talents» e «Quadros da empresa»), busca e atalhos no topo, Expandir/Recolher todos, resumo no estado recolhido e conteúdo carregado ao expandir. O resumo e o conteúdo contam só os cartões que o usuário vê (regra de 7.9.3, `PortalTaskAccess`) e só as listas com cartões visíveis. Cada quadro tem favoritar, membros e Kanban/Lista. Sem quadro visível, a tela mostra um aviso.

O portal vê os quadros e cartões de 7.9.3 («Quadro no portal» e «Cartão visível ao portal»). O que cada usuário faz num cartão vem da atribuição ao cartão e do papel no quadro, cruzados com a permissão do módulo (7.9.3, «Membros»), enviado em `portal_can` em cada cartão: atribuído ao cartão (qualquer papel) ou Dono/Editor, altera título, descrição, datas e conclusão (caixa no cartão), cria, edita e marca itens de checklist, anexa e remove anexos e arrasta o cartão para listas da empresa que aceitam cartões; com comentário, comenta com menções. Todos favoritam quadros. Não arquiva, não exclui, não convida, não partilha e não cria quadros, listas nem processos.

### 9.12 Setores e cargos

**Acesso:** `departamentos_cargos`. **Páginas:** `Client/Departments/Index` e `Client/Positions/Index`. Cadastro, renomeação («Renomear», na própria linha) e exclusão na listagem, com nome obrigatório; os endereços `/create` e `/{id}/edit` levam à listagem (o `edit` abre a renomeação do item, `?editar={id}`, e recusa item de outra empresa com 403). Importação de setores por CSV (`POST /client/import/departments`; primeira linha é cabeçalho; nome na primeira coluna). Os setores alimentam o questionário NR-1 (setor obrigatório quando existe), os recortes de resultado e o canal de denúncias.

### 9.13 Usuários (`/client/usuarios`)

**Acesso:** `usuarios` + `company_admin`. **Páginas:** `Client/Users/Index` e `Form`. Criar (nome, e-mail; convite por e-mail), editar (nome, e-mail, ativo e matriz de permissões por módulo e ação, apenas módulos habilitados na empresa), excluir.

### 9.14 Avisos e notícias

**Avisos** (`/client/avisos`, `Client/Notices/Index` «Avisos e novidades»): lista dos avisos da empresa, abrir (leva ao destino, `NoticeDestinationUrl`), marcar lido, marcar todos, excluir e excluir todos. Sino no topo com contador. **Notícias:** `/client/noticias` (mesmo feed do admin).

### 9.15 RHID / Ponto (`/client/rhid`)

**Acesso:** `rhid`. **Páginas:** `Client/Rhid/Compliance`, `CollaboratorShow`, `Settings`.

#### 9.15.1 Compliance de ponto (`/client/rhid/compliance`)

Abas: **Visão geral**, **Marcações e aderência**, **Banco de horas**, **Justificativas**, **Colaboradores**.

| Aba | Conteúdo |
|-----|----------|
| Visão geral | «Gestão de ponto»: pontualidade, faltas não justificadas e atestados por pessoa (`PontoPeopleSnapshot`) |
| Marcações e aderência | marcações do espelho no período (ENT./SAÍ. 1 a 4), por dia da semana, entradas/saídas, marcações desconsideradas; aderência do espelho importado aos horários da empresa |
| Banco de horas | distribuição de saldo (negativo, zero, positivo, sem dado), média por departamento, maiores débitos e maiores saldos |
| Justificativas | por tipo, atestado × outras, top colaboradores, por setor; lançar justificativa individual ou **em massa** |
| Colaboradores | lista com acesso à ficha |
| Importações | última importação e importações recentes de espelhos |

#### 9.15.2 Ficha do colaborador (`/client/rhid/collaborators/{person}`)

Blocos: Identificação, Vínculo, Aderência (Talents), Banco de horas (referência) e Espelhos importados.

#### 9.15.3 Operações via API interna (`/client/rhid/api/*`)

| Grupo | Operações |
|-------|-----------|
| Pessoas | listar (ativas/inativas), detalhe, preferência de segundo intervalo de almoço (individual e em lote), troca de turno em massa |
| Dispositivos | listar, criar, editar, excluir, enviar para ID Cloud |
| Justificativas | tipos, listar com filtros (empresas, centros de custo, departamentos, cargos, pessoas, turnos, tipos), criar, criar em massa, excluir |
| Banco de horas | por pessoa e de todos (com tamanho de página e lote) |
| Espelhos | importar PDF, lote assíncrono, reprocessar, parse síncrono, aderência, conformidade mensal |
| AFD | exportar AFD ou AFD 671 por período e filtros |
| Relatórios | gerar assíncrono, consultar status, baixar |
| Sincronização | forçar sincronização completa |
| Escala | ler e gravar configuração de horários (segundo trabalho, segundo almoço, tolerância em minutos, dias) |

#### 9.15.4 Configuração (`/client/rhid/settings`)

Credenciais da empresa na Control iD, teste de conexão e configuração de horários (`PunchScheduleSettingsForm`).

#### 9.15.5 Regras

- Parser de espelho em Python (`tools/rhid-espelho-parser`), executado na fila (`ProcessRhidEspelhoParseJob`, `ProcessRhidEspelhoBatchJob`).
- Importação automática do dia fechado (ontem, após 23h59) às 00:30, horário de São Paulo. Ao selecionar um mês sem espelhos no seletor da visão geral, o sistema enfileira sozinho a importação do mês (`POST …/espelhos/auto-import` com `month=AAAA-MM`) e atualiza os indicadores ao concluir a fila.
- **Pontualidade média / faltas:** só dias úteis **com espelho importado** entram no denominador. Feriado, atestado e férias saem. Falta não justificada = dia com espelho sem jornada completa (4 batidas analisáveis). Dia sem espelho é lacuna de dados, não falta. Atraso na entrada não vira falta se as 4 marcações existirem.
- UI (`PontoPeopleSnapshot`): card/modal com regras; clique em «Mais pontuais»/faltas abre detalhe dia a dia (`GET …/espelhos/monthly-compliance/detail`).
- Saldos formatados como no espelho RHID (horas:minutos com sinal).
- Toda chamada à Control iD fica em `rhid_audit_logs`; senha criptografada.
- Empresa de QA visual usa dados locais (`PontoLocalFixtureService`), sem chamar a Control iD.

### 9.16 Pesquisas NR1 (portal)

O item de menu abre o painel NR-1 (capítulo 8). As telas antigas de lista e campanha continuam por URL e são o único caminho para **criar** campanha hoje:

| Tela | Rota | Uso atual |
|------|------|-----------|
| Lista | `/client/surveys` | lista de campanhas (`Client/Surveys/Index`) |
| Nova campanha | `/client/surveys/create` | criação (8.6.2) |
| Campanha | `/client/surveys/{s}` | links anônimos por público, orientação, participação e treinamentos; «Baixar questionário» (V11, Administrador da empresa) |
| Editar | `/client/surveys/{s}/edit` | título, período, status, grupo mínimo |
| Documentos | `/client/surveys/{s}/documentos` | documentos oficiais, publicados, ciência, integração ao PGR |
| Soluções | `/client/surveys/{s}/solucoes` | redireciona para o bloco «Serviços que a empresa pode contratar» do Plano de ação (`/nr1/plano-de-acao#servicos-contrataveis`) |
| Links por público | `POST/PATCH …/audiencias` | criar e alterar (habilitado, abertura, fechamento) |
| Exportações | `…/export/csv`, `…/export/json`, `…/painel-psicossocial/export/*`, `…/painel-psicossocial/imprimir` | agregadas, com `relatorios` |
| Relatórios PDF | `…/reports/executive`, `technical`, `referral`, `action-plan` | com `relatorios` |

### 9.17 Avaliações (`/client/avaliacoes`)

**Acesso:** `company_admin`. Mesmo fluxo do admin (7.3.7), restrito à própria empresa: criar, ver e reenviar por e-mail (sem excluir).

### 9.18 Perfil

`/profile`, igual para todos (3.6).

### 9.19 Capacitação

Desligada (`PermissionModule::Capacitacao` sempre falso, fora da matriz).

### 9.20 Direcionamento Estratégico (portal) — Oculto

As rotas `client/metodologia/*` estão comentadas em `routes/client.php`. As páginas `Client/Methodology/*` existem (stepper, pesquisas de satisfação, resultados por dimensão em gráfico 0–5, link público e QR), assim como o controller. Ficam fora do ar até o módulo estar pronto.

---

## 10. Superfícies públicas por token

Regras comuns: sem login; token aleatório (UUID ou similar) por empresa ou por registro; limite de requisições por IP + token (`config/public_rate_limits.php`); token inválido → 404; registro fechado → tela de indisponível; nada identifica o respondente além do que ele mesmo informa.

| Limite (`public_rate_limits`) | Valor por minuto |
|-------------------------------|------------------|
| Envio de pesquisa (NR-1, mapa, satisfação) | 30 |
| Registro de denúncia | 10 |
| Registro de sugestão | 10 |
| Consulta de protocolo de denúncia | 20 |
| Mensagem do denunciante | 30 |
| Lead da landing | 5 |
| Assinatura de feedback / envio de desligamento | 20 (throttle fixo da rota) |
| Resposta do pós-contratação (`public-hiring-followup-submit`) | 30 (mesmo valor do envio de pesquisa) |

### 10.1 Questionário NR-1 (`/pesquisa/{token}`)

Ver 8.7. Páginas `Survey/Take`, `Survey/ThankYou` («Obrigado!») e `Survey/Closed` («Pesquisa indisponível»).

### 10.2 Canal de denúncias (`/denuncia/{token}`)

| Passo | Tela | Regra |
|-------|------|-------|
| 1 | `Complaint/Submit` | categoria (obrig.), descrição (20 a 20.000), anônima sim/não, setor opcional (da empresa); se não anônima, nome e e-mail obrigatórios |
| 2 | gravação | protocolo `DEN-AAAA-NNNNN` sequencial por empresa e ano (`ComplaintProtocol`), status `new`, mensagem de sistema «Denúncia registrada com sucesso. Guarde o número de protocolo para acompanhar.», auditoria sem IP, aviso à empresa |
| 3 | `Complaint/Thanks` | «Registro concluído» com o protocolo |
| 4 | `Complaint/Track` (`/acompanhar`) | informa o protocolo (normalizado: aceita com ou sem hífens) |
| 5 | `Complaint/ReporterView` (`/p/{protocolo}`) | protocolo, relato, mensagens; o denunciante responde (5 a 10.000) |

O token do canal é da empresa (`companies.complaints_public_token`), exibido no Painel, na Voz do Time e no detalhe da empresa.

### 10.3 Sugestões e dúvidas (`/sugestoes/{token}`)

`Suggestion/Submit`: assunto (obrig.), área, mensagem (10 a 20.000), pedido de retorno (obrig.) e nome opcional. Depois, `Suggestion/Thanks` («Obrigado por contribuir!»).

### 10.4 Pesquisa de desligamento (`/desligamento/responder/{token}`)

`Offboarding/Public/Take` com o roteiro em acordeões; envio grava as respostas na entrevista; `ThankYou` («Respostas enviadas»); link revogado ou concluído → `Closed` («Pesquisa indisponível»).

### 10.5 Mapa de Propósito (`/mapa-proposito/{token}`)

`PurposeMap/Take`: setor e as cinco perguntas abertas; `ThankYou`; campanha fechada → `Closed` («Indisponível»).

### 10.6 Assinatura de feedback (`/feedback/assinar/{token}`)

`Feedback/Sign`: mostra a sessão, o papel (colaborador ou líder) e o modelo com a versão usada (título e descrição da versão), captura a assinatura desenhada (`SignaturePad`, `signature_data`) e a aceitação da declaração. Ao completar as duas assinaturas, a sessão é concluída. Convite cancelado por «Reabrir para edição» (9.8.2): a página mostra só «Convite de assinatura cancelado» com «Este pedido de assinatura foi cancelado porque o feedback foi reaberto para edição. Aguarde um novo convite por e-mail.», sem o conteúdo do feedback, e o envio da assinatura volta à página com a mesma mensagem, sem gravar nada.

### 10.7 Avaliação de cliente (`/avaliacao/{uuid}`)

`ClientEvaluation/Take` («Avaliação Talents»): NPS e notas de Atendimento, Qualidade da entrega e Comunicação, comentário, nome e cargo. Depois, `ThankYou`. Expirada, respondida ou substituída → `Unavailable` («Avaliação indisponível»).

### 10.9 Pesquisa pós-contratação (`/pos-contratacao/{token}`)

`HiringFollowup/Take` («Acompanhamento Talents»), por convite individual do marco D15/D30/D60/D90 (7.4.2): nota de 1 a 5 estrelas (obrigatória), comentário (até 2.000 caracteres) e «Preciso de apoio da Talents» com texto opcional. Mostra só o primeiro nome do destinatário, a empresa e o marco; ao gestor, também o nome do colaborador avaliado. Uma resposta por convite (a primeira conclui o marco); depois, `ThankYou`. Respondido, revogado ou expirado → `Unavailable`, com mensagem própria. Pedido de apoio gera aviso interno à Talents (`PublishHiringFollowupNotice`) sem o comentário nem o texto do pedido. Throttle `public-token-page` na leitura e `public-hiring-followup-submit` no envio.

### 10.10 Boas-vindas dos colaboradores (`/colaboradores/{token}`)

`Perception/Employee` (vídeo do colaborador → pesquisa NR-1 da campanha ativa; sem campanha aberta, encerrada ou só por convite, `Perception/EmployeeNotice`). Link desativado, trocado ou de outro inquilino → página «Link indisponível» com 404. Regras em 7.14.

### 10.8 Pesquisa de satisfação (`/satisfacao/{token}`)

`Methodology/SurveyTake` (com bloco «Identificação» quando a pesquisa coleta e-mail) e `SurveyThankYou`. Pertence ao Direcionamento Estratégico; a gestão no portal está oculta (9.20).

---

## 11. Revisão externa (removida em 04/12/2026)

### 11.1 Decisão

O fluxo de revisão externa da PASSEG deixou de existir no sistema em 04/12/2026. Saíram: a área `/revisao` (lista, documento, comentários, aprovar, solicitar alteração e download), o cadastro e o convite de revisores (`/admin/revisores-externos`, item do menu Equipe, `ExternalReviewerInvitationMail`), o compartilhamento de versões com revisor (`…/documentos/{type}/compartilhar`, `DELETE …/document-shares/{share}`), a opção «Exigir/Dispensar revisão PASSEG» e o «Enviar à PASSEG» do Parecer, o middleware `EnsureExternalReviewer`, a policy `PsychosocialDocumentVersionPolicy` e a variável `NR1_EXTERNAL_REVIEW_MFA_REQUIRED`. O Parecer da V11 fica: Iniciar revisão → Gerar documentos → Publicar (Admin Talents), sem depender de `requires_passeg_review`.

### 11.2 Contas de revisor

As contas `external_reviewer` e os vínculos `external_review` ficam no banco, sem alteração. O login com a senha certa é recusado antes de autenticar, com a mensagem «Acesso não disponível: a revisão externa de documentos foi encerrada. Em caso de dúvida, fale com a Talents.» (sem erro 500, sem gravar nada na conta e sem cair em outra área); senha errada recebe a mensagem genérica. O portal `/entrar/{slug}` recusa como qualquer conta sem vínculo com a empresa. Uma sessão antiga de revisor não abre nenhuma área com login. Quem tem também um vínculo de empresa ou Talents entra só por ele.

### 11.3 Estruturas obsoletas no banco (sem leitura nem escrita)

| Estrutura | Situação |
|-----------|----------|
| `approver_organizations` | `id`, `name`, `is_active`, `created_at/updated_at` (**obsoleta desde 04/12/2026**, sem uso) |
| `document_shares`, `document_share_reviews` | tabelas mantidas, sem uso; só `app:wipe-company-data` as limpa junto com a empresa que está apagando (FK para as versões) |
| `psychosocial_passeg_option_changes` | tabela mantida (auditoria antiga da exigência), sem uso |
| `surveys.requires_passeg_review` | coluna mantida, sem leitura nem gravação |
| `user_workspaces.approver_organization_id` | coluna mantida, sem uso |
| `psychosocial_review_rounds.sent_at`, `sent_by`, `approved_at`, `approved_by` | colunas mantidas; só o histórico das rodadas antigas tem valor |
| Estados `in_review`, `changes_requested`, `approved` e eventos `sent`, `change_requested`, `approved` | só em rodadas antigas (8.11.3) |
| `UserRole::ExternalReviewer`, `WorkspaceType::ExternalReview` | enums mantidos para ler as contas antigas |

Nenhuma migration foi criada: nada foi apagado nem alterado no banco.

---

## 12. Avisos, e-mails, notificações e tarefas em segundo plano

### 12.1 Avisos internos (sino)

Tabela `company_notices` (leitura em `company_notice_reads`). Audiência (`CompanyNoticeAudience`): `company` (empresa) ou `talents` (equipe interna). Tipos de evento (`CompanyNoticeEventKind`):

| Evento | Rótulo | Audiência | Origem |
|--------|--------|-----------|--------|
| `created` / `updated` / `deleted` | novo item / item atualizado / item removido | empresa | calendário estratégico e avisos manuais |
| `date_changed` | data alterada | empresa | mudança de data no calendário (`PublishStrategicCalendarChangeNotice`) |
| `proposal_created` | nova proposta | Talents | Comercial |
| `proposal_won` | proposta fechada | Talents | Comercial |
| `hiring_follow_up_from_proposal` | acompanhamento criado | Talents | fechamento de proposta |
| `sale_created` | nova venda | Talents | Financeiro |
| `installment_paid` | parcela paga | Talents | baixa de parcela |
| `installment_overdue` | parcela vencida | Talents | comando diário 08:15 |
| `commission_paid` | comissão paga | Talents | pagamento de comissão |
| `commission_loss_assumed` | perda de comissão assumida | Talents | «Assumir como perda» numa devolução pendente (com justificativa) |
| `commission_refund_due` | devolução de comissão pendente | Talents | teto abaixo do pago (recálculo) ou «Cobrar devolução»; abre Comissões filtrada em Devoluções pendentes |
| `lead_received` | novo lead | Talents | landing ou inclusão manual |
| `feedback_awaiting_signature` | feedback enviado para assinatura | empresa | Feedbacks |
| `feedback_completed` | feedback concluído | empresa | Feedbacks |
| `feedback_ai_limit_reached` | limite de IA de Feedbacks atingido | Talents | — (um por empresa no mês) |
| `complaint_created` / `complaint_updated` | nova denúncia / denúncia atualizada | empresa | Denúncias (sem a descrição) |
| `nr1_opportunity_created` | nova oportunidade NR-1 | Comercial | NR-1 |
| `nr1_proposal_requested` | nova solicitação de proposta ou conversa | Talents | NR-1 |
| `nr1_report_published` | relatório publicado | empresa | NR-1 |
| `hiring_followup_support_requested` | pedido de apoio no pós-contratação | Talents (só quem tem `contratacao_pos:view`) | pesquisa pública do pós-contratação; sem o comentário nem o texto do pedido; abre o ciclo |

Regras: cada aviso tem destino ao clicar (`NoticeDestinationUrl`); a visibilidade dos avisos NR-1 e do pedido de apoio do pós-contratação segue `NoticeVisibility` (ninguém recebe aviso de área que não pode abrir), inclusive no contador e no e-mail.

### 12.2 E-mails (`app/Mail`)

| E-mail | Quando |
|--------|--------|
| `UserInvitationMail` | convite de usuário (equipe Talents ou usuário da empresa) |
| `CompanyAdminInvitationMail` | convite do primeiro administrador da empresa |
| `LandingInterestMail` | novo lead da landing |
| `ClientEvaluationInvitationMail` | avaliação de cliente |
| `ComplaintReporterNotificationMail` | nova mensagem ou status para denunciante identificado |
| `FeedbackSignatureInvitationMail` | pedido de assinatura de feedback |
| `Nr1NoticeMail` | avisos NR-1 (quando há SMTP) |
| `HiringFollowupInvitationMail` | convite do acompanhamento pós-contratação (D15/D30/D60/D90) ao colaborador ou ao gestor, com o link individual; só por ação de uma pessoa, no mesmo limite diário de 20 e-mails de Contratação (7.4.2) |
| `HiringCommunicationMail` | comunicação de etapa da vaga ao contato da empresa (sem dado de candidato) e envio do dossiê aprovado (PDF anexado); só com o SMTP do painel ligado, até 20 por dia (7.4.2) |

Envio usa o SMTP do painel quando habilitado; senão, `MAIL_*` do ambiente.

**Layout único (todos os e-mails):** Mailables, notificações de tarefas (12.3), «Esqueci minha senha», verificação de endereço e teste de SMTP (`SmtpTestMail`) usam os componentes de `resources/views/components/email/` (`layout`, `plain`, `title`, `text`, `data`, `button`, `notice`). Barra de largura total na cor da marca com o logo centralizado (PNG por URL absoluta, em `public/mail/`), corpo em card branco de até 600 px, título, parágrafos, bloco de dados (linhas sem valor não aparecem), botão «à prova de Outlook» (VML) com o link em texto logo abaixo, bloco de aviso e rodapé com a razão social, o aviso de e-mail automático e o link do sistema. A marca vem do inquilino (`config/tenants.php`, `brand.email`; `TenantBrand::email()`): **Talents** barra `#542168`, logo branco e botão na mesma cor; **PASSEG** barra clara `#F4F6FA` com o logo original (não há versão branca) e botão `#1B2A4A`. Compatível com clientes de e-mail: só tabelas, CSS inline, sem flex/grid, sem SVG, Arial/Helvetica, `color-scheme: light only`. Todos são multipart (HTML + texto, com o mesmo cabeçalho e rodapé). Assunto sem o «— Talents» duplicado quando o remetente já se chama Talents (`App\Mail\Concerns\TalentsSubject`). Os textos de «Esqueci minha senha» e da verificação de endereço são os do framework (em inglês). Quando e para quem cada e-mail sai não mudou.

**Avisos NR-1 por e-mail (`Nr1NoticeMail`):** mesmo título e corpo do aviso do sino, mais a apresentação de cada tipo (`details`): «Nova solicitação de orçamento» (texto «A empresa **X** solicitou orçamento das medidas do plano de ação.», bloco «Dados da solicitação» com Empresa, CNPJ, Solicitante, E-mail, Campanha e Data/hora, botão «Ver solicitação» direto no Plano de ação da campanha); demais solicitações e novas oportunidades (empresa, solicitação/oportunidade, campanha, origem ou data/hora; botão para a fila de Oportunidades NR-1); relatório publicado (campanha e protocolo; botão «Ver relatórios» no Parecer). O link direto funciona sem sessão: o login guarda o destino e, depois de entrar, leva a ele quando é do mesmo ambiente (`WorkspaceManager::intendedFits`: Talents → `/admin` e `/nr1`; empresa → `/client` e `/nr1`; revisão externa → `/revisao`; destino de outro ambiente ou de outro host é descartado).

**Pré-visualização local:** `/dev/mail-preview` lista os e-mails e `/dev/mail-preview/{mail}` mostra cada um com dados fictícios (`App\Support\Mail\MailPreviewSamples`, nada gravado); `?formato=texto` mostra a versão texto. A rota só é registrada com `APP_ENV=local` (fora dele, 404). Em `/passeg/dev/mail-preview` os mesmos exemplos saem com a marca PASSEG.

### 12.3 Notificações de tarefas (`app/Notifications`)

`TaskCardMemberAssignedNotification` (atribuição), `TaskCommentMentionNotification` (menção) e `TaskDueReminderNotification` (lembrete de vencimento).

### 12.4 Jobs (`app/Jobs`)

| Job | Função | Gatilho |
|-----|--------|---------|
| `ProcessInterviewAudioJob` | fonte de áudio: `ffmpeg` + Whisper; fontes de texto pulam a transcrição. Depois, só com a IA habilitada, sugere respostas por pergunta (`origin = ai_suggestion`; sem trecho que sustente, resposta vazia e `evidence_missing`); sem IA, conclui para preenchimento manual. Zera a revisão humana ao regravar as respostas | criação da entrevista (fonte de áudio, ou de texto com IA habilitada) ou reprocessar |
| `ProcessMeetingAudioJob` | transcrição e ata de reunião | upload ou reprocessar |
| `GenerateAiAnalysisJob` | análise da Mia na campanha NR-1 | botão de análise (limite por hora) |
| `GeneratePurposeMapThemesJob` | temas do Mapa de Propósito | botão «Analisar» |
| `ProcessRhidEspelhoParseJob` | parse de espelho de ponto | importação |
| `ProcessRhidEspelhoBatchJob` | lote de espelhos | lote ou importação automática |
| `RemindUpcomingTaskDueDatesJob` | lembrete de prazos | agendado 08:00 |

### 12.5 Agendamentos (`bootstrap/app.php`)

| Horário | Tarefa |
|---------|--------|
| 00:30 (America/Sao_Paulo) | `rhid:import-closed-day` — enfileira a importação do espelho do dia fechado |
| 08:00 | `RemindUpcomingTaskDueDatesJob` |
| 08:15 | `commercial:notify-overdue-installments` |
| A cada 10 min | `tenants:provision-accesses` — Acessos da empresa vinculada (PASSEG) viram login no `/passeg` (PRD 2.7) |
| De hora em hora | `dre:prune-imports` (em cada inquilino) — apaga planilhas de importação do DRE não confirmadas há mais de 24 h (PRD 7.10.8) |

Executados pelo container `scheduler` (`schedule:work`).

---

## 13. Integrações externas

| Integração | Uso | Configuração | Comportamento sem configuração |
|------------|-----|--------------|--------------------------------|
| OpenAI / Anthropic (Mia) | análise NR-1, temas do Mapa de Propósito, relatórios de entrevista, atas | Configuração → Geral (provedor, modelo, chave, tokens, temperatura) | recursos de IA mostram estado indisponível; Mapa de Propósito cai para frequência de palavras |
| OpenAI Whisper | transcrição de entrevistas e reuniões | chave de transcrição separada | entrevista/reunião falha com mensagem |
| ReceitaWS | consulta de CNPJ no cadastro de empresa | `ReceitaWsService` | preenchimento manual |
| ViaCEP | endereço por CEP (colaboradores) | `ViaCepService` | preenchimento manual |
| Sólides (API Gestão) | banco de talentos | Configuração → Geral | tela mostra integração pendente |
| RHID / Control iD | ponto, espelhos, dispositivos, AFD, relatórios | credenciais por empresa | módulo sem dados; estado vazio |
| ZapSign | assinatura eletrônica de contratos | Comercial → Configurações → Contratos | envio recusado; PDF disponível |
| Feeds de notícias | drawer de notícias | `App\Services\News` | feed vazio |
| SMTP | e-mails | Configuração → Geral ou `MAIL_*` | e-mails não saem; o fluxo principal continua (erro registrado quando aplicável) |

Proteção de chamadas de saída: URLs externas configuráveis passam por `SafeExternalUrl` (só http/https, sem IPs privados ou reservados, contra SSRF).

---

## 14. Regras transversais de negócio, segurança e privacidade

### 14.1 Multi-tenant

- Toda consulta do portal é filtrada pela empresa do workspace ativo; não há parâmetro de empresa aceito do usuário no portal.
- No admin, telas por empresa usam a empresa da URL (`/admin/companies/{company}/…`) ou a empresa selecionada na sessão (7.6), sempre conferindo o vínculo do registro com a empresa.
- Isolamento entre empresas coberto por testes de IDOR.
- Pós-contratação (7.4.2): o ciclo pertence à empresa da vaga; colaborador, gestor e marcos são conferidos contra ela (`scopeBindings` nas rotas; colaborador ou gestor de outra empresa é recusado).

### 14.2 Anonimato e dados sensíveis

- Pesquisas NR-1, Mapa de Propósito, sugestões e denúncias anônimas não guardam identificador do respondente junto da resposta.
- Denúncias, sugestões, segredos de IA, SMTP, RHID e ZapSign são criptografados com `APP_KEY`. `APP_KEY` é imutável em produção; `SafelyDecryptsAttributes` evita erro fatal se ela mudar e `app:check-encryption` diagnostica.
- Respostas NR-1 com data reduzida ao mês; V11 não coleta idade nem tempo de casa.
- Dados reais de clientes não devem ir para logs de desenvolvimento nem ambientes de teste.
- Pesquisa pós-contratação: o comentário e o pedido de apoio do colaborador ficam só para a Talents; nunca vão ao gestor, ao portal da empresa nem ao aviso interno. Cada convite registra o destinatário do momento; links revogados ou expirados não aceitam resposta.
- Anexos internos de candidatos (`talent_candidate_attachments`, 7.4.6) são restritos a `contratacao_anexos` (sem backfill: só o Owner até ser concedido), ficam no disco privado com nome gerado, só são baixados pelo controller e nunca entram em exportação, relatório, IA, dossiê nem portal da empresa, nem são analisados automaticamente. Quem não tem o módulo não recebe anexos no payload da ficha nem os detalhes de anexo na auditoria.

### 14.3 Limites de upload

| Item | Limite |
|------|--------|
| Servidor (PHP e nginx) | 512 MB por requisição |
| Áudio de entrevista | até 500 MB (`config('interview.max_upload_mb')`) |
| Anexos NR-1 (parecer, relatórios, evidências, material de treinamento) | 20 MB cada |
| Anexo interno de candidato (PDF, PNG, JPG ou JPEG, tipo conferido pelo conteúdo) | 5 MB |

### 14.4 Idioma, datas e moeda

- Interface e domínio em português do Brasil, com acentuação correta nos textos visíveis; chaves de API, rotas e identificadores não mudam só para acentuar.
- Fuso de referência: America/Sao_Paulo para datas informadas pelo usuário (ex.: data de pagamento) e agendamentos.
- Valores em reais na tela (`MoneyInput`), gravados em centavos no banco (`*_cents`).

### 14.5 Auditoria

| Área | Registro |
|------|----------|
| Denúncias | `complaint_audit_logs` |
| RHID | `rhid_audit_logs` |
| Financeiro (datas de pagamento, pagamentos e devoluções de comissão) | `finance_audit_logs` |
| Feedbacks (exclusão de modelo e de feedback, versões, arquivamento e reabertura) | `feedback_audit_logs` |
| NR-1 (acesso a dados e documentos) | `psychosocial_access_logs` |
| NR-1 (medidas, rodadas, oportunidades) | `psychosocial_measure_events`, `psychosocial_review_events`, `nr1_opportunity_events` |
| Tarefas | `task_activity_logs` |
| Contatos da empresa | `company_contact_events` (só inserção): criado, alterado (só os nomes dos campos), conferido, arquivado, restaurado |
| Comunicações da vaga | `hiring_communications`: cada comunicação de etapa ou envio do dossiê, com contato, destinatário, texto, chave de idempotência, status, data de envio, motivo da falha e autor |
| Candidatos de contratação | `talent_candidate_audit_logs` (só inserção, com IP): `created`, `updated` (só os nomes dos campos alterados), `archived`, `restored`, `imported_solides`, `attachment_uploaded`, `attachment_downloaded`, `attachment_deleted`; `meta` nunca guarda conteúdo de arquivo |
| Campanhas excluídas | soft delete com autor (`deleted_by`) |

### 14.6 Interruptores de configuração existentes (exceções à regra de entrega)

| Variável | Padrão | Efeito |
|----------|--------|--------|
| `NR1_SOLUTIONS_REQUIRE_REVIEW` | `true` | empresa só vê regra de Soluções revisada |
| `NR1_DUPLICATE_POLICY` | `none` | política de envio duplicado |
| `NR1_CLIENT_DRAFT` | `false` | rascunho no navegador do respondente |
| `SESSION_WARNING_MINUTES` | 5 | aviso de expiração |
| `TALENTS_DASHBOARD_MONTHLY_GOAL_CENTS` | 2.000.000 | meta mensal padrão da Home |

`NR1_SHELL_ENABLED` e `NR1_SHELL_LEGACY_EMBED` **não existem mais**: o painel NR-1 é a única interface do NR-1 desde os PRs #119 e #122. As variáveis `MFA_*` saíram com a verificação em duas etapas (17/12/2026, 3.5). O teste `EnvExampleCoversNr1Test` falha se uma variável `NR1_*` lida pela configuração faltar no `.env.example`.

---

## 15. Arquitetura técnica

### 15.1 Stack

| Camada | Tecnologia |
|--------|-----------|
| Backend | PHP 8.2+, Laravel 12, Sanctum, Breeze (base de autenticação), Ziggy, DomPDF, PhpWord |
| Frontend | Vue 3 (Composition API), Inertia 2, Vite 7, Tailwind, Heroicons, TipTap, ApexCharts, vue-draggable-plus, `vite-plugin-pwa` |
| Banco e fila | PostgreSQL 16, Redis 7 |
| Processamento auxiliar | `ffmpeg` (áudio), parser Python de espelhos (`tools/rhid-espelho-parser`) |
| Testes | PHPUnit (SQLite em memória) e `node --test` |

### 15.2 Organização do backend (`app/`)

| Pasta | Papel |
|-------|-------|
| `Http/Controllers/{Admin,Client,Auth,Nr1,Survey,Complaint,…}` | Controllers finos por superfície. Concerns `Resolves*Routes` reaproveitam controllers do portal no admin |
| `Http/Middleware` | `EnsureSuperAdmin`, `EnsureAdminPermission`, `EnsureModulePermission`, `EnsureCompanyAdmin`, `EnsureCompanyAccess`, `Ensure*CompanySelected`, `EnsureSurveyPublished`, `EnsureStrategicCalendarAccess`, `HandleInertiaRequests` |
| `Actions/` | uma operação por classe (`Notices/Publish*`, `Tasks/*`, `Commercial/*Commission*`, `Finance/*`, `Hiring/*`, `Leads/*`, `Surveys/ArchiveAndDeleteSurvey`) |
| `Services/` | regras por domínio (`Psychosocial`, `Nr1`, `Commercial`, `Rhid`, `Solides`, `Interview`, `Meeting`, `Feedback`, `Offboarding`, `ClientEvaluation`, `News`) e serviços NR-1 de cálculo e painel |
| `Support/` | helpers puros e políticas (`Nr1Scoring`, `Nr1GroupPrivacy`, `Nr1BandLabels`, `SurveyPublicationGate`, `WorkspaceManager`, `CompanyPortal`, `Finance/*`, `Commercial/*`, `Nr1Shell/*`) |
| `Enums/` | 33 enums de domínio com `label()` em português |
| `Jobs/`, `Mail/`, `Notifications/` | processamento assíncrono e mensagens |
| `Console/Commands` | comandos Artisan do produto (16.3) |
| `Models/` | 150+ models; `Concerns/SafelyDecryptsAttributes` para atributos criptografados |

### 15.3 Organização do frontend (`resources/js`)

| Pasta | Papel |
|-------|-------|
| `Pages/{Admin,Client,Auth,Nr1,…}` | páginas Inertia (194) |
| `Layouts/` | `AdminLayout`, `ClientLayout`, `GuestLayout`, `AuthenticatedLayout` (o painel NR-1 usa os dois primeiros com a moldura `Components/Nr1Shell/Nr1Frame`) |
| `Components/` | componentes por domínio (`Nr1Shell/*`, `Nr1Campaign/*`, `Nr1Documents/*`, `Nr1Plan/*`, `Finance/*`, `Commercial/*`, `Tasks/*`, `Feedback/*`, `Rhid/*`, `AdminHome/*`, `Landing/*`, `StrategicCalendar/*`) |
| `composables/`, `utils/` | `usePermissions`, `useAdminDashboardLayout`, `brandTheme`, `strategicCalendarThemes` etc. |
| Alias | `@` → `resources/js`; rotas via Ziggy (`route()`) |
| CSS | `resources/css`; tema do painel NR-1 escopado em `.nr1-shell` (cabeçalho e conteúdo do painel, carregado pelo `Nr1Frame`) |

### 15.4 Props compartilhadas (Inertia)

`HandleInertiaRequests` envia, entre outros: usuário autenticado (papel, rótulo, empresa), permissões, portal da empresa (marca), `nr1Shell` (URL do painel e de Oportunidades quando o usuário tem acesso), contador de avisos, `dailyQuote`, contadores de navegação (ex.: processos de contratação ativos) e mensagens flash.

### 15.5 Padrões de código adotados

- Validação no controller (`$request->validate`) ou em Form Request (`app/Http/Requests`), com mensagens em português.
- Transações para operações com mais de um registro (ex.: pagamento de comissão + conta a pagar; convite consumido + resposta).
- Cálculo com fonte única (ex.: `CommissionPayoutCalculator`, `Nr1PooledItemScore`); telas não recalculam por conta própria.
- Snapshots imutáveis com hash para documentos oficiais.
- Listas paginadas no servidor; paginação com caminho relativo (`RelativePagination`).

---

## 16. Operação

### 16.1 Ambiente

| Serviço (docker compose) | Papel |
|--------------------------|-------|
| `app` | PHP-FPM com a aplicação |
| `nginx` | servidor web (porta 8080 local) |
| `postgres` | banco |
| `redis` | cache, sessão auxiliar e fila |
| `queue` | `queue:work` com timeout de 1.800 s e 512 MB |
| `scheduler` | `schedule:work` |
| `node` (perfil `tools`) | build e testes JS |
| `vite` (perfil `dev`) | HMR em :5173 |

Desenvolvimento somente via Docker, no ambiente existente (projeto `talents`, porta 8080); sem PHP/Composer/npm no host.

### 16.2 Produção

Coolify com `docker-compose.prod.yml`; volume `talents_storage` guarda áudios, anexos e documentos; uploads até 512 MB. Reversão por rollback do deploy anterior no Coolify ou revert do PR.

### 16.3 Comandos Artisan do produto

| Comando | Função |
|---------|--------|
| `app:check-encryption` | confere se campos criptografados abrem com a `APP_KEY` atual |
| `app:wipe-company-data` | apaga todos os dados operacionais de uma empresa, mantendo cadastro e usuários |
| `calendar:import-csv` | importa CSV de agenda para o calendário estratégico |
| `commercial:notify-overdue-installments` | avisos de parcelas vencidas (agendado) |
| `commercial:recalculate-sale-statuses` | realinha vendas e comissões (dry-run; `--apply`) |
| `commercial:sync-canonical-contract-templates` | atualiza os três modelos canônicos de contrato |
| `nr1:*` | ver 8.4.5 |
| `rhid:import-closed-day` | importação do dia fechado (agendado) |
| `rhid:inspect-bank-hours` | consulta bruta de banco de horas na API RHID |
| `tasks:share-board-cards` | partilha cartões internos sem empresa com o portal |

### 16.4 Roteiro de deploy (referência)

1. Conferir a branch e os testes (PHPUnit e JS) e o build do frontend.
2. Dump do PostgreSQL e snapshot de `storage/app`.
3. `migrate --force`; comandos de saneamento quando o PR pedir (ex.: `commercial:recalculate-sale-statuses` sem `--apply`, conferir, depois com `--apply`; `nr1:import-instrument-v11` quando aplicável).
4. `optimize:clear` e recache.
5. Smoke test (`SMOKE_CHECKLIST.md`).
6. Conceder na Equipe as permissões novas que não têm backfill (ex.: `nr1_oportunidades` para o Comercial).

### 16.5 Dados de demonstração

`php artisan migrate --seed` cria os usuários de `USUARIOS_DEMO.md` (ex.: `admin@talents.local`, `rh@empresa.local`, `lider@empresa.local`, `rh@inovacao.local`, `karen@talents.local`). `Nr1DemoSeeder` (só local/testing) cria a empresa demo NR-1 com campanhas V11 e do modelo anterior.

---

## 17. Qualidade e testes

| Item | Situação |
|------|----------|
| PHPUnit | 208 arquivos em `tests/Feature` e `tests/Unit`; SQLite em memória; `QUEUE_CONNECTION=sync` (testes que disparam jobs de IA usam `Queue::fake()`); chaves de IA, ZapSign e Sólides forçadas a valores falsos em `phpunit.xml` |
| PostgreSQL | a bancada do NR-1 também foi validada num banco de teste PostgreSQL (harness fora do repositório) |
| JavaScript | lógica pura em `tests/JavaScript/*.test.mjs` com `node --test` |
| E2E | não há (sem Dusk/Playwright no repositório) |
| Lint PHP | Laravel Pint, rodado só nos arquivos alterados |
| Checklist manual | `SMOKE_CHECKLIST.md` |
| Cobertura sensível | isolamento entre empresas, gate de publicação, privacidade de grupos pequenos (varredura do payload de todas as seções do painel NR-1), cálculo V11 (cenários T09–T12), comissões |

Critério de pronto para qualquer entrega: testes verdes, build do frontend sem erro, textos visíveis em português correto, nenhuma regra deste PRD contrariada, e este PRD atualizado quando o comportamento mudar.

---

## 18. Depreciado e removido da interface

| Item | Antes | Agora | Tipo |
|------|-------|-------|------|
| Telas antigas do NR-1 (Laudo do admin, resultados, painel psicossocial e plano da empresa) | páginas próprias | removidas; URLs antigas redirecionam ao painel NR-1 | Removido (PR #122) |
| Botão «Parecer e plano» na empresa | por campanha | «Abrir painel NR-1» em todas as campanhas | Substituído |
| Interruptores `NR1_SHELL_ENABLED` e `NR1_SHELL_LEGACY_EMBED` | flags | removidos; painel é a única interface | Removido |
| Card «Pendências e alertas» na Home | linha principal | removido; pendências pelo CTA do cabeçalho e avisos | Removido da superfície |
| Props `recentLeads`, `upcomingCalendar`, `calendarKindLabels`, `alerts` da Home | enviadas | não enviadas | Limpeza |
| «Operação · hoje» | título do 3º cartão | «Calendário · hoje» | Renomeado |
| Aba Portfólio RHID e hub `/admin/rhid` | visíveis | `/admin/rhid` → Gestão de ponto | Removido da superfície |
| Abas Destaques do mês, Férias, Uniformes/Controle no detalhe da empresa | visíveis | removidas; `/admin/destaques-mes` e `/admin/ferias` mantidos | Removido da superfície |
| «Planos» | Comercial → Planos | «Assinaturas» (rotas `plans`); item de menu oculto | Renomeado e oculto |
| Preço e máx. colaboradores do plano | na tela | fora da tela | Removido da UI |
| `/admin/ai-settings` | tela própria | conteúdo em Configuração → Geral | Substituído |
| Comercial · Resumo | tela própria | unificado em Gestão (grants antigos valem) | Unificado |
| Processos comerciais | menu Comercial | menu Configuração → Processos | Movido |
| Reuniões | item de menu | oculto (`showReunioes = false`) | Oculto |
| Capacitação | módulo | sempre desabilitado e fora das matrizes | Oculto |
| Direcionamento Estratégico no portal | rotas ativas | rotas comentadas | Oculto |
| «Avaliações de clientes» | título | «Avaliações» | Renomeado |

---

## 19. Planejado, pendências e decisões em aberto

### 19.1 Planejado (não tratar como disponível)

| Item | Situação |
|------|----------|
| Profiler (Contratação) | só tela «em breve» e permissão |
| Direcionamento Estratégico no portal | admin pronto; portal oculto |
| Capacitação | desativado |
| Testes E2E | não existem |

### 19.2 Pendências conhecidas de produto

1. ~~**Escolha do método V11 na criação da campanha.**~~ Resolvido: o método segue o template (8.4.1), e o template V11 vem pré-selecionado. Em produção depende de importar o instrumento, homologar a polaridade (item 3) e vincular o template às empresas.
2. **Criação de campanha a partir do painel NR-1:** a Talents cria por «Criar nova pesquisa» em `/nr1/empresas`; dentro do painel não há atalho, e a empresa só cria por `/client/surveys/create`.
3. **Homologação técnica do instrumento V11** (redação, polaridade, faixas, pesos) pela responsável técnica, seguida de `nr1:accept-polarity`.
4. **Textos de Soluções** (3 serviços e 6 regras) aguardando aprovação da gestora.
5. ~~**Aprovar/solicitar alteração no painel** ou só em `/revisao`; identificação definitiva da PASSEG (decisão D11).~~ Encerrado: a revisão externa foi removida em 04/12/2026.
6. **Privacidade do legado:** confirmar a aplicação do piso de 5 e da supressão em todas as campanhas antigas exibidas no painel, com base jurídica/LGPD registrada.
7. **Teste com leitor de tela** (NVDA/VoiceOver) nas telas do painel NR-1.
8. **Políticas NR-1 configuráveis** (grupo mínimo, retenção, envio duplicado etc.): direção decidida de transformar decisões abertas em políticas com padrão conservador numa tela «Políticas NR-1»; ainda não implementada.
9. **Base legal e retenção (LGPD)** para respostas, convites e documentos, a definir com o jurídico.
10. **Recálculo síncrono no envio da pesquisa:** `PublicSurveyController::submit` recalcula a campanha a cada envio. O cálculo foi otimizado em 25× (PR #117); em campanhas muito grandes, avaliar mover para a fila.

### 19.3 Decisões já tomadas (não reabrir sem motivo)

- Rótulos de faixa por método (V11: Menor sinalização / Atenção / Maior sinalização; legado: Leve / Moderado / Grave).
- Painel NR-1 como única interface; telas antigas removidas e URLs redirecionadas.
- QR e links por público continuam apontando para `/pesquisa/{token}`; `/nr1/jornada/{token}` é a jornada do painel.
- Comercial vê Soluções só com `methodology` (sem exceção).
- Sem backfill de `requires_publication` nas campanhas anteriores ao gate (D9).
- Sem feature flags em implementações novas (regra de entrega do `CLAUDE.md`).

---

## 20. Divergências conhecidas entre documentos e código

| # | Documento | Afirma | Código |
|---|-----------|--------|--------|
| 20.1 | `README.md` (linha 125) e `.cursor/rules/Talents-Structure.mdc` | matriz granular de permissões do admin foi removida | a matriz está em uso (`AdminPermissionModule`, `admin.can`, tela Equipe), com bypass do Owner |
| 20.2 | `.cursor/rules/Talents-Structure.mdc` | contas bancárias e a receber «em breve» | ambas implementadas |
| 20.3 | `CLAUDE.md` anterior | flags `NR1_SHELL_ENABLED` e revisão externa como exceções vigentes; PRD em `PRD.md` com alterações não commitadas | `NR1_SHELL_ENABLED` não existe mais; só a revisão externa e o MFA mantêm interruptores |
| 20.4 | `ClientLayout.vue` | item «Direcionamento Estratégico» aponta para `client.metodologia.index` | a rota está comentada; o item só aparece com `metodologia:view`, que depende do módulo `metodologia` no plano. Com o módulo ativo no plano, o link quebraria. Remover o item ou reativar as rotas juntos |
| 20.5 | `docs/nr1-v11/NOTAS.md` | descreve etapas com flags e telas antigas | arquivo removido em 04/11/2026; vale o código e este PRD |
| 20.6 | PRD de 22/10/2026 | painel psicossocial em `/client/surveys/{id}/painel-psicossocial` e Laudo próprio | substituídos pelo painel NR-1 (`/nr1`) |

Corrigir as fontes 20.1 a 20.4 é parte da próxima tarefa de documentação.

---

## Apêndice A — Catálogo de rotas

Gerado a partir de `php artisan route:list` na base desta revisão (702 rotas). «Proteção» resume os middlewares relevantes (`auth`, `admin.can`, `can.module`, `company_admin`, empresa selecionada, `survey.published`, limites de taxa). Todas as rotas `/admin/*` também passam por `super_admin`; todas as `/client/*`, por login com workspace da empresa. «Tela» é a página Inertia renderizada pelo método do controller, quando há uma; ações sem tela redirecionam ou devolvem arquivo/JSON.

#### `/admin/acompanhamento`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/admin/acompanhamento` | `admin.acompanhamento.index` | auth · admin.can:solides_acompanhamento | `Admin/HiringFollowUp/Index` |
| POST | `/admin/acompanhamento` | `admin.acompanhamento.store` | auth · admin.can:solides_acompanhamento | — |
| POST | `/admin/acompanhamento/reordenar` | `admin.acompanhamento.reorder` | auth · admin.can:solides_acompanhamento | — |
| PATCH | `/admin/acompanhamento/{hiringProcess}` | `admin.acompanhamento.update` | auth · admin.can:solides_acompanhamento | — |
| DELETE | `/admin/acompanhamento/{hiringProcess}` | `admin.acompanhamento.destroy` | auth · admin.can:solides_acompanhamento | — |
| POST | `/admin/acompanhamento/{hiringProcess}/avancar` | `admin.acompanhamento.advance` | auth · admin.can:solides_acompanhamento | — |
| POST | `/admin/acompanhamento/{hiringProcess}/observacoes` | `admin.acompanhamento.comments.store` | auth · admin.can:solides_acompanhamento | — |
| POST | `/admin/acompanhamento/{hiringProcess}/recuar` | `admin.acompanhamento.retreat` | auth · admin.can:solides_acompanhamento | — |

#### `/admin/contratacao/candidatos`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/admin/contratacao/candidatos` | `admin.contratacao.candidatos.index` | auth · admin.can:contratacao_candidatos,view | `Admin/Hiring/Candidates/Index` |
| GET | `/admin/contratacao/candidatos/criar` | `admin.contratacao.candidatos.create` | auth · admin.can:contratacao_candidatos,create | `Admin/Hiring/Candidates/Form` |
| POST | `/admin/contratacao/candidatos` | `admin.contratacao.candidatos.store` | auth · admin.can:contratacao_candidatos,create | — |
| POST | `/admin/contratacao/candidatos/importar-solides` | `admin.contratacao.candidatos.import-solides` | auth · admin.can:contratacao_candidatos,create | — |
| GET | `/admin/contratacao/candidatos/{candidate}` | `admin.contratacao.candidatos.show` | auth · admin.can:contratacao_candidatos,view | `Admin/Hiring/Candidates/Show` |
| GET | `/admin/contratacao/candidatos/{candidate}/editar` | `admin.contratacao.candidatos.edit` | auth · admin.can:contratacao_candidatos,edit | `Admin/Hiring/Candidates/Form` |
| PATCH | `/admin/contratacao/candidatos/{candidate}` | `admin.contratacao.candidatos.update` | auth · admin.can:contratacao_candidatos,edit | — |
| POST | `/admin/contratacao/candidatos/{candidate}/arquivar` | `admin.contratacao.candidatos.archive` | auth · admin.can:contratacao_candidatos,delete | — |
| POST | `/admin/contratacao/candidatos/{candidate}/restaurar` | `admin.contratacao.candidatos.restore` | auth · admin.can:contratacao_candidatos,delete | — |
| GET | `/admin/contratacao/candidatos/{candidate}/anexos` | `admin.contratacao.candidatos.anexos.index` | auth · admin.can:contratacao_candidatos,view · admin.can:contratacao_anexos,view | `Admin/Hiring/Candidates/Attachments` |
| POST | `/admin/contratacao/candidatos/{candidate}/anexos` | `admin.contratacao.candidatos.anexos.store` | auth · admin.can:contratacao_candidatos,view · admin.can:contratacao_anexos,create | — |
| GET | `/admin/contratacao/candidatos/{candidate}/anexos/{attachment}/baixar` | `admin.contratacao.candidatos.anexos.download` | auth · admin.can:contratacao_candidatos,view · admin.can:contratacao_anexos,view · scopeBindings | arquivo (attachment) |
| DELETE | `/admin/contratacao/candidatos/{candidate}/anexos/{attachment}` | `admin.contratacao.candidatos.anexos.destroy` | auth · admin.can:contratacao_candidatos,view · admin.can:contratacao_anexos,delete · scopeBindings | — |

#### `/admin/contratacao/pos-contratacao`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/admin/contratacao/pos-contratacao` | `admin.contratacao.pos.index` | auth · admin.can:contratacao_pos,view | `Admin/Hiring/Followup/Index` |
| GET | `/admin/contratacao/pos-contratacao/ciclos/{cycle}` | `admin.contratacao.pos.show` | auth · admin.can:contratacao_pos,view | `Admin/Hiring/Followup/Show` |
| PATCH | `/admin/contratacao/pos-contratacao/ciclos/{cycle}` | `admin.contratacao.pos.update` | auth · admin.can:contratacao_pos,edit | — |
| POST | `/admin/contratacao/pos-contratacao/ciclos/{cycle}/confirmar-admissao` | `admin.contratacao.pos.confirm-admission` | auth · admin.can:contratacao_pos,edit | — |
| POST | `/admin/contratacao/pos-contratacao/ciclos/{cycle}/pausar` | `admin.contratacao.pos.pause` | auth · admin.can:contratacao_pos,edit | — |
| POST | `/admin/contratacao/pos-contratacao/ciclos/{cycle}/retomar` | `admin.contratacao.pos.resume` | auth · admin.can:contratacao_pos,edit | — |
| POST | `/admin/contratacao/pos-contratacao/ciclos/{cycle}/desligar` | `admin.contratacao.pos.terminate` | auth · admin.can:contratacao_pos,delete | — |
| POST | `/admin/contratacao/pos-contratacao/ciclos/{cycle}/readmitir` | `admin.contratacao.pos.readmit` | auth · admin.can:contratacao_pos,delete | — |
| POST | `/admin/contratacao/pos-contratacao/ciclos/{cycle}/anotacoes` | `admin.contratacao.pos.notes.store` | auth · admin.can:contratacao_pos,edit | — |
| POST | `/admin/contratacao/pos-contratacao/ciclos/{cycle}/marcos/{milestone}/enviar` | `admin.contratacao.pos.milestones.send` | auth · admin.can:contratacao_pos,edit · scopeBindings | JSON (resultado por destino) |
| POST | `/admin/contratacao/pos-contratacao/ciclos/{cycle}/marcos/{milestone}/pular` | `admin.contratacao.pos.milestones.skip` | auth · admin.can:contratacao_pos,edit · scopeBindings | — |
| POST | `/admin/contratacao/pos-contratacao/ciclos/{cycle}/marcos/{milestone}/convites/{invitation}/copiado` | `admin.contratacao.pos.invitations.copied` | auth · admin.can:contratacao_pos,edit · scopeBindings | JSON |

#### `/admin/contratacao/vagas`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/admin/contratacao/vagas` | `admin.contratacao.vagas.index` | auth · admin.can:contratacao_vagas,view | `Admin/Hiring/Vacancies/Index` |
| POST | `/admin/contratacao/vagas` | `admin.contratacao.vagas.store` | auth · admin.can:contratacao_vagas,create | — |
| GET | `/admin/contratacao/vagas/{vacancy}` | `admin.contratacao.vagas.show` | auth · admin.can:contratacao_vagas,view | `Admin/Hiring/Vacancies/Show` |
| PATCH | `/admin/contratacao/vagas/{vacancy}` | `admin.contratacao.vagas.update` | auth · admin.can:contratacao_vagas,edit | — |
| GET | `/admin/contratacao/vagas/{vacancy}/candidatos-disponiveis` | `admin.contratacao.vagas.candidates.available` | auth · admin.can:contratacao_vagas,view | JSON |
| POST | `/admin/contratacao/vagas/{vacancy}/etapas` | `admin.contratacao.vagas.stages.store` | auth · admin.can:contratacao_vagas,edit | — |
| POST | `/admin/contratacao/vagas/{vacancy}/etapas/reordenar` | `admin.contratacao.vagas.stages.reorder` | auth · admin.can:contratacao_vagas,edit | — |
| PATCH | `/admin/contratacao/vagas/{vacancy}/etapas/{stage}` | `admin.contratacao.vagas.stages.update` | auth · admin.can:contratacao_vagas,edit · scopeBindings | — |
| DELETE | `/admin/contratacao/vagas/{vacancy}/etapas/{stage}` | `admin.contratacao.vagas.stages.destroy` | auth · admin.can:contratacao_vagas,delete · scopeBindings | — |
| POST | `/admin/contratacao/vagas/{vacancy}/candidaturas` | `admin.contratacao.vagas.applications.store` | auth · admin.can:contratacao_vagas,create (cadastro rápido: + contratacao_candidatos:create) | — |
| PATCH | `/admin/contratacao/vagas/{vacancy}/candidaturas/{application}/mover` | `admin.contratacao.vagas.applications.move` | auth · admin.can:contratacao_vagas,edit · scopeBindings | — |
| POST | `/admin/contratacao/vagas/{vacancy}/candidaturas/{application}/anotacoes` | `admin.contratacao.vagas.applications.notes.store` | auth · admin.can:contratacao_vagas,edit · scopeBindings | — |
| DELETE | `/admin/contratacao/vagas/{vacancy}/candidaturas/{application}` | `admin.contratacao.vagas.applications.destroy` | auth · admin.can:contratacao_vagas,delete · scopeBindings | — |
| GET | `/admin/contratacao/vagas/{vacancy}/candidaturas/{application}/avaliacao` | `admin.contratacao.vagas.applications.assessment.show` | auth · admin.can:contratacao_vagas,view · scopeBindings | `Admin/Hiring/Assessments/Edit` |
| PUT | `/admin/contratacao/vagas/{vacancy}/candidaturas/{application}/avaliacao` | `admin.contratacao.vagas.applications.assessment.update` | auth · admin.can:contratacao_vagas,edit · scopeBindings | — |
| POST | `/admin/contratacao/vagas/{vacancy}/candidaturas/{application}/avaliacao/aprovar` | `admin.contratacao.vagas.applications.assessment.approve` | auth · admin.can:contratacao_vagas,validate · scopeBindings | — |
| GET | `/admin/contratacao/vagas/{vacancy}/candidaturas/{application}/dossie.pdf` | `admin.contratacao.vagas.applications.assessment.dossier` | auth · admin.can:contratacao_vagas,view · scopeBindings · só aprovado | arquivo (PDF) |
| GET | `/admin/contratacao/vagas/{vacancy}/candidaturas/{application}/admissao/opcoes` | `admin.contratacao.vagas.applications.admission.options` | auth · admin.can:contratacao_pos,edit · scopeBindings | JSON (colaboradores e gestores) |
| POST | `/admin/contratacao/vagas/{vacancy}/candidaturas/{application}/admissao` | `admin.contratacao.vagas.applications.admission.store` | auth · admin.can:contratacao_pos,edit · scopeBindings | — |
| POST | `/admin/contratacao/vagas/{vacancy}/candidaturas/{application}/dossie/enviar` | `admin.contratacao.vagas.applications.assessment.send` | auth · admin.can:contratacao_vagas,validate · scopeBindings | — |
| GET | `/admin/contratacao/vagas/{vacancy}/comunicacoes/modelo` | `admin.contratacao.vagas.communications.template` | auth · admin.can:contratacao_vagas,edit | JSON (texto-modelo da etapa) |
| POST | `/admin/contratacao/vagas/{vacancy}/comunicacoes/revisar` | `admin.contratacao.vagas.communications.review` | auth · admin.can:contratacao_vagas,edit | JSON (revisão antes do envio) |
| POST | `/admin/contratacao/vagas/{vacancy}/comunicacoes` | `admin.contratacao.vagas.communications.store` | auth · admin.can:contratacao_vagas,edit | — |
| POST | `/admin/contratacao/vagas/{vacancy}/comunicacoes/{communication}/copiado` | `admin.contratacao.vagas.communications.copied` | auth · admin.can:contratacao_vagas,edit · scopeBindings | JSON |
| GET | `/admin/contratacao/vagas/{vacancy}/candidaturas/{application}/entrevistas/{interview}` | `admin.contratacao.vagas.applications.interviews.show` | auth · admin.can:contratacao_vagas,view · admin.can:entrevistas_ia,view · scopeBindings | redireciona para a entrevista |

#### `/admin/ai-settings`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/admin/ai-settings` | `admin.ai-settings.edit` | auth · admin.can:settings | — |
| PUT | `/admin/ai-settings` | `admin.ai-settings.update` | auth · admin.can:settings | — |
| POST | `/admin/ai-settings/test` | `admin.ai-settings.test` | auth · admin.can:settings | — |

#### `/admin/avaliacoes-clientes`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/admin/avaliacoes-clientes` | `admin.client-evaluations.index` | auth · admin.can:companies | `Admin/ClientEvaluations/Index` |
| POST | `/admin/avaliacoes-clientes` | `admin.client-evaluations.store` | auth · admin.can:companies | — |
| GET | `/admin/avaliacoes-clientes/criar` | `admin.client-evaluations.create` | auth · admin.can:companies | `Admin/ClientEvaluations/Create` |
| GET | `/admin/avaliacoes-clientes/{evaluation}` | `admin.client-evaluations.show` | auth · admin.can:companies | `Admin/ClientEvaluations/Show` |
| DELETE | `/admin/avaliacoes-clientes/{evaluation}` | `admin.client-evaluations.destroy` | auth · admin.can:companies | — |
| POST | `/admin/avaliacoes-clientes/{evaluation}/email` | `admin.client-evaluations.email` | auth · admin.can:companies | — |

#### `/admin/avisos`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/admin/avisos` | `admin.notices.index` | auth · admin.can:strategic_calendar | `Admin/Notices/Index` |
| POST | `/admin/avisos` | `admin.notices.store` | auth · admin.can:strategic_calendar | — |
| GET | `/admin/avisos/criar` | `admin.notices.create` | auth · admin.can:strategic_calendar | `Admin/Notices/Create` |
| POST | `/admin/avisos/excluir-todos` | `admin.notices.destroy-all` | auth | — |
| POST | `/admin/avisos/marcar-todos-lidos` | `admin.notices.mark-all-read` | auth | — |
| GET | `/admin/avisos/recentes` | `admin.notices.recent` | auth | — |
| DELETE | `/admin/avisos/{notice}` | `admin.notices.destroy` | auth | — |
| GET | `/admin/avisos/{notice}/abrir` | `admin.notices.open` | auth | — |
| POST | `/admin/avisos/{notice}/lido` | `admin.notices.mark-read` | auth | — |

#### `/admin/calendario-estrategico`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/admin/calendario-estrategico` | `admin.strategic-calendar.index` | auth · admin.can:strategic_calendar | `Admin/StrategicCalendar/Index` |
| POST | `/admin/calendario-estrategico` | `admin.strategic-calendar.store` | auth · admin.can:strategic_calendar | — |
| DELETE | `/admin/calendario-estrategico/anexos/{attachment}` | `admin.strategic-calendar.attachment.destroy` | auth · admin.can:strategic_calendar | — |
| GET | `/admin/calendario-estrategico/anexos/{attachment}/download` | `admin.strategic-calendar.attachment-download` | auth · admin.can:strategic_calendar | — |
| GET | `/admin/calendario-estrategico/create` | `admin.strategic-calendar.create` | auth · admin.can:strategic_calendar | `Admin/StrategicCalendar/Create` |
| PUT/PATCH | `/admin/calendario-estrategico/{item}` | `admin.strategic-calendar.update` | auth · admin.can:strategic_calendar | — |
| DELETE | `/admin/calendario-estrategico/{item}` | `admin.strategic-calendar.destroy` | auth · admin.can:strategic_calendar | — |
| POST | `/admin/calendario-estrategico/{item}/anexos` | `admin.strategic-calendar.attachments.store` | auth · admin.can:strategic_calendar | — |
| PATCH | `/admin/calendario-estrategico/{item}/data` | `admin.strategic-calendar.update-date` | auth · admin.can:strategic_calendar | — |
| GET | `/admin/calendario-estrategico/{item}/edit` | `admin.strategic-calendar.edit` | auth · admin.can:strategic_calendar | `Admin/StrategicCalendar/Edit` |

#### `/admin/colaboradores`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/admin/colaboradores` | `admin.colaboradores.index` | auth · admin.can:companies | `Admin/Employees/Index` |
| POST | `/admin/colaboradores` | `admin.colaboradores.store` | auth · admin.can:companies | — |
| GET | `/admin/colaboradores/create` | `admin.colaboradores.create` | auth · admin.can:companies | `Admin/Employees/Form` |
| GET | `/admin/colaboradores/lookup-cep` | `admin.colaboradores.lookup-cep` | auth · admin.can:companies | — |
| GET | `/admin/colaboradores/{employee}` | `admin.colaboradores.show` | auth · admin.can:companies | `Admin/Employees/Show` |
| PUT/PATCH | `/admin/colaboradores/{employee}` | `admin.colaboradores.update` | auth · admin.can:companies | — |
| DELETE | `/admin/colaboradores/{employee}` | `admin.colaboradores.destroy` | auth · admin.can:companies | — |
| GET | `/admin/colaboradores/{employee}/edit` | `admin.colaboradores.edit` | auth · admin.can:companies | `Admin/Employees/Form` |

#### `/admin/comercial`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/admin/comercial` | `admin.comercial.dashboard` | auth · admin.can:comercial_propostas | — |
| GET | `/admin/comercial/configuracoes` | `admin.comercial.settings.edit` | auth · admin.can:comercial_valores_contratos | `Admin/Commercial/Settings` |
| PUT | `/admin/comercial/configuracoes` | `admin.comercial.settings.update` | auth · admin.can:comercial_valores_contratos | — |
| POST | `/admin/comercial/contract-templates` | `admin.comercial.contract-templates.store` | auth · admin.can:comercial_valores_contratos | — |
| PUT/PATCH | `/admin/comercial/contract-templates/{template}` | `admin.comercial.contract-templates.update` | auth · admin.can:comercial_valores_contratos | — |
| DELETE | `/admin/comercial/contract-templates/{template}` | `admin.comercial.contract-templates.destroy` | auth · admin.can:comercial_valores_contratos | — |
| GET | `/admin/comercial/contract-templates/{template}/docx` | `admin.comercial.contract-templates.docx` | auth · admin.can:comercial_valores_contratos | — |
| GET | `/admin/comercial/contract-templates/{template}/editor` | `admin.comercial.contract-templates.editor` | auth · admin.can:comercial_valores_contratos | — |
| GET | `/admin/comercial/contratos/{contract}/pdf` | `admin.comercial.contratos.pdf` | auth · admin.can:comercial_propostas | — |
| POST | `/admin/comercial/contratos/{contract}/zapsign` | `admin.comercial.contratos.zapsign` | auth · admin.can:comercial_propostas | — |
| GET | `/admin/comercial/processos` | `admin.comercial.processos.index` | auth · admin.can:comercial_processos | `Admin/Commercial/Processes/Index` |
| POST | `/admin/comercial/processos` | `admin.comercial.processos.store` | auth · admin.can:comercial_processos | — |
| GET | `/admin/comercial/processos/create` | `admin.comercial.processos.create` | auth · admin.can:comercial_processos | `Admin/Commercial/Processes/Form` |
| GET | `/admin/comercial/processos/{processo}` | `admin.comercial.processos.show` | auth · admin.can:comercial_processos | `Admin/Commercial/Processes/Show` |
| PUT/PATCH | `/admin/comercial/processos/{processo}` | `admin.comercial.processos.update` | auth · admin.can:comercial_processos | — |
| DELETE | `/admin/comercial/processos/{processo}` | `admin.comercial.processos.destroy` | auth · admin.can:comercial_processos | — |
| GET | `/admin/comercial/processos/{processo}/download` | `admin.comercial.processos.download` | auth · admin.can:comercial_processos | — |
| GET | `/admin/comercial/processos/{processo}/edit` | `admin.comercial.processos.edit` | auth · admin.can:comercial_processos | `Admin/Commercial/Processes/Form` |
| POST | `/admin/comercial/products` | `admin.comercial.products.store` | auth · admin.can:comercial_valores_contratos | — |
| PUT/PATCH | `/admin/comercial/products/{product}` | `admin.comercial.products.update` | auth · admin.can:comercial_valores_contratos | — |
| DELETE | `/admin/comercial/products/{product}` | `admin.comercial.products.destroy` | auth · admin.can:comercial_valores_contratos | — |
| GET | `/admin/comercial/propostas` | `admin.comercial.propostas.index` | auth · admin.can:comercial_propostas | `Admin/Commercial/Proposals/Index` |
| POST | `/admin/comercial/propostas` | `admin.comercial.propostas.store` | auth · admin.can:comercial_propostas | — |
| GET | `/admin/comercial/propostas/create` | `admin.comercial.propostas.create` | auth · admin.can:comercial_propostas | — |
| POST | `/admin/comercial/propostas/preview` | `admin.comercial.propostas.preview` | auth · admin.can:comercial_propostas | — |
| PUT/PATCH | `/admin/comercial/propostas/{proposal}` | `admin.comercial.propostas.update` | auth · admin.can:comercial_propostas | — |
| DELETE | `/admin/comercial/propostas/{proposal}` | `admin.comercial.propostas.destroy` | auth · admin.can:comercial_propostas | — |
| POST | `/admin/comercial/propostas/{proposal}/comissoes-extra` | `admin.comercial.propostas.comissoes-extra` | auth · admin.can:comercial_propostas | — |
| PATCH | `/admin/comercial/propostas/{proposal}/contacted` | `admin.comercial.propostas.contacted` | auth · admin.can:comercial_propostas | — |
| POST | `/admin/comercial/propostas/{proposal}/contratos` | `admin.comercial.propostas.contratos.store` | auth · admin.can:comercial_propostas | — |
| POST | `/admin/comercial/propostas/{proposal}/converter` | `admin.comercial.propostas.converter` | auth · admin.can:comercial_propostas | — |
| GET | `/admin/comercial/propostas/{proposal}/edit` | `admin.comercial.propostas.edit` | auth · admin.can:comercial_propostas | — |
| PATCH | `/admin/comercial/propostas/{proposal}/notes` | `admin.comercial.propostas.notes` | auth · admin.can:comercial_propostas | — |
| GET | `/admin/comercial/propostas/{proposal}/pdf` | `admin.comercial.propostas.pdf` | auth · admin.can:comercial_propostas | — |
| POST | `/admin/comercial/propostas/{proposal}/reabrir` | `admin.comercial.propostas.reopen` | auth · admin.can:comercial_propostas | — |
| PATCH | `/admin/comercial/propostas/{proposal}/status` | `admin.comercial.propostas.status` | auth · admin.can:comercial_propostas | — |
| PATCH | `/admin/comercial/vendedores/{user}` | `admin.comercial.settings.sellers.toggle` | auth · admin.can:comercial_valores_contratos | — |

#### `/admin/companies`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/admin/companies` | `admin.companies.index` | auth · admin.can:companies | `Admin/Companies/Index` |
| POST | `/admin/companies` | `admin.companies.store` | auth · admin.can:companies | — |
| GET | `/admin/companies/create` | `admin.companies.create` | auth · admin.can:companies | `Admin/Companies/Create` |
| GET | `/admin/companies/lookup-cnpj` | `admin.companies.lookup-cnpj` | auth · admin.can:companies | — |
| GET | `/admin/companies/{company}` | `admin.companies.show` | auth · admin.can:companies | `Admin/Companies/Show` (aba `?tab=contatos`) |
| POST | `/admin/companies/{company}/contatos` | `admin.companies.contacts.store` | auth · admin.can:companies,edit | — |
| PATCH | `/admin/companies/{company}/contatos/{contact}` | `admin.companies.contacts.update` | auth · admin.can:companies,edit · scopeBindings | — |
| POST | `/admin/companies/{company}/contatos/{contact}/conferir` | `admin.companies.contacts.review` | auth · admin.can:companies,edit · scopeBindings | — |
| POST | `/admin/companies/{company}/contatos/{contact}/arquivar` | `admin.companies.contacts.archive` | auth · admin.can:companies,edit · scopeBindings | — |
| POST | `/admin/companies/{company}/contatos/{contact}/restaurar` | `admin.companies.contacts.restore` | auth · admin.can:companies,edit · scopeBindings | — |
| PUT/PATCH | `/admin/companies/{company}` | `admin.companies.update` | auth · admin.can:companies | — |
| DELETE | `/admin/companies/{company}` | `admin.companies.destroy` | auth · admin.can:companies | — |
| GET | `/admin/companies/{company}/edit` | `admin.companies.edit` | auth · admin.can:companies | `Admin/Companies/Edit` |
| POST | `/admin/companies/{company}/methodology-templates/{template}` | `admin.companies.methodology-templates.attach` | auth · admin.can:companies | — |
| DELETE | `/admin/companies/{company}/methodology-templates/{template}` | `admin.companies.methodology-templates.detach` | auth · admin.can:companies | — |
| POST | `/admin/companies/{company}/resend-invitation` | `admin.companies.resend-invitation` | auth · admin.can:companies | — |
| GET | `/admin/companies/{company}/rhid-metrics` | `admin.companies.rhid-metrics` | auth · admin.can:companies | — |
| POST | `/admin/companies/{company}/templates/{template}` | `admin.companies.templates.attach` | auth · admin.can:companies | — |
| DELETE | `/admin/companies/{company}/templates/{template}` | `admin.companies.templates.detach` | auth · admin.can:companies | — |
| GET | `/admin/companies/{company}/boas-vindas` | `admin.companies.perception.show` | auth · admin.can:companies | `Admin/Companies/Perception` |
| GET | `/admin/companies/{company}/boas-vindas/qr` | `admin.companies.perception.qr` | auth · admin.can:companies | — (SVG) |
| POST | `/admin/companies/{company}/boas-vindas/desativar` | `admin.companies.perception.deactivate` | auth · admin.can:companies,edit | — |
| POST | `/admin/companies/{company}/boas-vindas/regerar` | `admin.companies.perception.regenerate` | auth · admin.can:companies,edit | — |
| GET | `/admin/companies/{company}/users` | `admin.companies.users.index` | auth · admin.can:companies | `Admin/Companies/Users/Index` |
| POST | `/admin/companies/{company}/users` | `admin.companies.users.store` | auth · admin.can:companies | — |
| GET | `/admin/companies/{company}/users/create` | `admin.companies.users.create` | auth · admin.can:companies | `Admin/Companies/Users/Form` |
| PUT/PATCH | `/admin/companies/{company}/users/{user}` | `admin.companies.users.update` | auth · admin.can:companies | — |
| DELETE | `/admin/companies/{company}/users/{user}` | `admin.companies.users.destroy` | auth · admin.can:companies | — |
| GET | `/admin/companies/{company}/users/{user}/edit` | `admin.companies.users.edit` | auth · admin.can:companies | `Admin/Companies/Users/Form` |
| POST | `/admin/companies/{company}/users/{user}/resend-invitation` | `admin.companies.users.resend-invitation` | auth · admin.can:companies | — |

#### `/admin/companies/{company}/surveys`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| DELETE | `/admin/companies/{company}/surveys/{survey}` | `admin.companies.surveys.destroy` | auth · admin.can:companies | — |
| GET | `/admin/companies/{company}/campanhas/criar` | `admin.companies.campaigns.create` | auth · admin.can:companies,delete | `Admin/Companies/Campaigns/Create` |
| POST | `/admin/companies/{company}/campanhas/criar` | `admin.companies.campaigns.store` | auth · admin.can:companies,delete | — |
| PUT | `/admin/companies/{company}/surveys/{survey}/action-plan` | `admin.companies.surveys.action-plan.update` | auth · admin.can:companies | — |
| GET | `/admin/companies/{company}/surveys/{survey}/action-plan` | — | auth | — |
| GET/POST | `/admin/companies/{company}/surveys/{survey}/action-plan/document-pdf` | `admin.companies.surveys.action-plan.document-pdf` | auth · admin.can:companies | — |
| POST | `/admin/companies/{company}/surveys/{survey}/action-plan/generate-suggested` | `admin.companies.surveys.action-plan.generate-suggested` | auth · admin.can:companies | — |
| GET | `/admin/companies/{company}/surveys/{survey}/action-plan/pdf` | `admin.companies.surveys.action-plan.pdf` | auth · admin.can:companies | — |
| POST | `/admin/companies/{company}/surveys/{survey}/ai-analysis` | `admin.companies.surveys.ai-analysis` | auth · admin.can:companies | — |
| GET | `/admin/companies/{company}/surveys/{survey}/campanha-nr1` | `admin.companies.surveys.campaign.show` | auth · admin.can:companies | `Admin/Surveys/Campaign` |
| POST | `/admin/companies/{company}/surveys/{survey}/campanha-nr1/contratar` | `admin.companies.surveys.campaign.contract` | auth · admin.can:companies | — |
| POST | `/admin/companies/{company}/surveys/{survey}/campanha-nr1/convite-unico` | `admin.companies.surveys.campaign.invitation-option` | auth · admin.can:companies | — |
| POST | `/admin/companies/{company}/surveys/{survey}/campanha-nr1/convites` | `admin.companies.surveys.campaign.invitations` | auth · admin.can:companies | — |
| POST | `/admin/companies/{company}/surveys/{survey}/campanha-nr1/elegiveis` | `admin.companies.surveys.campaign.eligible` | auth · admin.can:companies | — |
| POST | `/admin/companies/{company}/surveys/{survey}/campanha-nr1/remover-contratacao` | `admin.companies.surveys.campaign.uncontract` | auth · admin.can:companies | — |
| POST | `/admin/companies/{company}/surveys/{survey}/campanha-nr1/videos` | `admin.companies.surveys.campaign.videos` | auth · admin.can:companies | — |
| GET | `/admin/companies/{company}/surveys/{survey}/campanha-nr1/questionario` | `admin.companies.surveys.campaign.questionnaire` | auth · admin.can:companies | PDF |
| GET | `/admin/survey-templates/{template}/questionario` | `admin.survey-templates.questionnaire` | auth · admin.can:companies | PDF |
| GET | `/admin/companies/{company}/surveys/{survey}/dados-brutos/csv` | `admin.companies.surveys.raw-export.csv` | auth · admin.can:companies · admin.can:nr1_dados_brutos,view | — |
| GET | `/admin/companies/{company}/surveys/{survey}/documentos` | `admin.companies.surveys.documents.index` | auth · admin.can:companies | — (redireciona para o Parecer da campanha) |
| POST | `/admin/companies/{company}/surveys/{survey}/documentos/revisao` | `admin.companies.surveys.documents.start` | auth · admin.can:companies | — |
| POST | `/admin/companies/{company}/surveys/{survey}/documentos/revisao/{round}/voltar-para-edicao` | `admin.companies.surveys.documents.reopen` | auth · admin.can:companies | — |
| POST | `/admin/companies/{company}/surveys/{survey}/documentos/revisao/{round}/gerar` | `admin.companies.surveys.documents.regenerate` | auth · admin.can:companies | — |
| POST | `/admin/companies/{company}/surveys/{survey}/documentos/revisao/{round}/publicar` | `admin.companies.surveys.documents.publish` | auth · admin.can:companies | — |
| GET | `/admin/companies/{company}/surveys/{survey}/documentos/versoes/{version}/download` | `admin.companies.surveys.documents.download` | auth · admin.can:companies | — |
| GET | `/admin/companies/{company}/surveys/{survey}/documentos/{type}/download` | `admin.companies.surveys.psychosocial-documents.download` | auth · admin.can:companies | — |
| GET | `/admin/companies/{company}/surveys/{survey}/documentos/{type}/previa` | `admin.companies.surveys.psychosocial-documents.preview` | auth · admin.can:companies | — |
| GET | `/admin/companies/{company}/surveys/{survey}/medidas` | `admin.companies.surveys.measures.edit` | auth · admin.can:companies | `Admin/Measures/Edit` |
| POST | `/admin/companies/{company}/surveys/{survey}/medidas` | `admin.companies.surveys.measures.store` | auth · admin.can:companies | — |
| PATCH | `/admin/companies/{company}/surveys/{survey}/medidas/{measure}` | `admin.companies.surveys.measures.status` | auth · admin.can:companies | — |
| PATCH | `/admin/companies/{company}/surveys/{survey}/medidas/{measure}/sugestao` | `admin.companies.surveys.measures.suggestion` | auth · admin.can:companies | — |
| PATCH | `/admin/companies/{company}/surveys/{survey}/plano-de-acao/orcamentos/{opportunity}` | `admin.companies.surveys.action-plan-quotes.status` | auth · admin.can:companies · admin.can:companies,edit | — |
| GET | `/admin/companies/{company}/surveys/{survey}/nr1-reports/{type}` | `admin.companies.surveys.nr1-reports.download` | auth · admin.can:companies | — |
| POST | `/admin/companies/{company}/surveys/{survey}/publicar` | `admin.companies.surveys.publication.store` | auth · admin.can:companies | — |
| POST | `/admin/companies/{company}/surveys/{survey}/recalcular` | `admin.companies.surveys.recalculate` | auth · admin.can:companies | — |
| GET | `/admin/companies/{company}/surveys/{survey}/resultados-psicossociais` | `admin.companies.surveys.results.show` | auth · admin.can:companies | `Admin/Surveys/PsychosocialResults` |
| GET | `/admin/companies/{company}/surveys/{survey}/resumo-executivo/download` | `admin.companies.surveys.executive-brief.download` | auth · admin.can:companies | — |
| GET | `/admin/companies/{company}/surveys/{survey}/resumo-executivo/previa` | `admin.companies.surveys.executive-brief.preview` | auth · admin.can:companies | — |
| POST | `/admin/companies/{company}/surveys/{survey}/resumo-executivo/liberar` | `admin.companies.surveys.executive-brief.release` | auth · admin.can:companies | — |
| POST | `/admin/companies/{company}/surveys/{survey}/relatorio-tecnico/liberar` | `admin.companies.surveys.technical-report.release` | auth · admin.can:companies | — |
| POST | `/admin/companies/{company}/surveys/{survey}/revisao-interna` | `admin.companies.surveys.internal-review.store` | auth · admin.can:companies | — |
| POST | `/admin/companies/{company}/surveys/{survey}/subsidio-pgr/liberar` | `admin.companies.surveys.pgr-subsidy.release` | auth · admin.can:companies | — |
| POST | `/admin/companies/{company}/surveys/{survey}/technical-opinion` | `admin.companies.surveys.technical-opinion` | auth · admin.can:companies | — |
| GET | `/admin/companies/{company}/surveys/{survey}/technical-opinion-file` | `admin.companies.surveys.technical-opinion-file.download` | auth · admin.can:companies | — |

#### `/admin/complaints`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/admin/complaints` | `admin.complaints.index` | auth · admin.can:denuncias | `Client/Complaints/Index` |
| POST | `/admin/complaints/company` | `admin.complaints.company.store` | auth · admin.can:denuncias | — |
| GET | `/admin/complaints/{complaint}` | `admin.complaints.show` | auth · admin.can:denuncias · Complaint selecionada | `Client/Complaints/Show` |
| POST | `/admin/complaints/{complaint}/messages` | `admin.complaints.messages.store` | auth · admin.can:denuncias · Complaint selecionada | — |
| PATCH | `/admin/complaints/{complaint}/status` | `admin.complaints.status` | auth · admin.can:denuncias · Complaint selecionada | — |

#### `/admin/contratos-fechados`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/admin/contratos-fechados` | `admin.contratos-fechados.index` | auth · admin.can:companies_contratos_fechados | `Admin/ClosedContracts/Index` |

#### `/admin/dashboard`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/admin/dashboard` | `admin.dashboard` | auth · admin.can:dashboard | `Admin/Dashboard` |
| PATCH | `/admin/dashboard/meta-mensal` | `admin.dashboard.monthly-goal.update` | auth · admin.can:dashboard | — |

#### `/admin/desligamento`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/admin/desligamento` | `admin.desligamento.index` | auth · admin.can:desligamento | `Client/Offboarding/Index` |
| POST | `/admin/desligamento` | `admin.desligamento.store` | auth · admin.can:desligamento · Desligamento selecionada | — |
| POST | `/admin/desligamento/company` | `admin.desligamento.company.store` | auth · admin.can:desligamento | — |
| GET | `/admin/desligamento/create` | `admin.desligamento.create` | auth · admin.can:desligamento · Desligamento selecionada | `Client/Offboarding/Form` |
| GET | `/admin/desligamento/{interview}` | `admin.desligamento.show` | auth · admin.can:desligamento · Desligamento selecionada | `Client/Offboarding/Show` |
| PUT | `/admin/desligamento/{interview}` | `admin.desligamento.update` | auth · admin.can:desligamento · Desligamento selecionada | — |
| DELETE | `/admin/desligamento/{interview}` | `admin.desligamento.destroy` | auth · admin.can:desligamento · Desligamento selecionada | — |
| GET | `/admin/desligamento/{interview}/edit` | `admin.desligamento.edit` | auth · admin.can:desligamento · Desligamento selecionada | `Client/Offboarding/Form` |
| POST | `/admin/desligamento/{interview}/link` | `admin.desligamento.link.store` | auth · admin.can:desligamento · Desligamento selecionada | — |
| DELETE | `/admin/desligamento/{interview}/link` | `admin.desligamento.link.destroy` | auth · admin.can:desligamento · Desligamento selecionada | — |
| GET | `/admin/desligamento/{interview}/pdf` | `admin.desligamento.pdf` | auth · admin.can:desligamento · Desligamento selecionada | — |

#### `/admin/destaques-mes`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/admin/destaques-mes` | `admin.destaques-mes.index` | auth · admin.can:companies | `Admin/MonthlyHighlights/Index` |
| POST | `/admin/destaques-mes` | `admin.destaques-mes.store` | auth · admin.can:companies | — |
| GET | `/admin/destaques-mes/create` | `admin.destaques-mes.create` | auth · admin.can:companies | `Admin/MonthlyHighlights/Form` |
| GET | `/admin/destaques-mes/{destaque_mes}` | `admin.destaques-mes.show` | auth · admin.can:companies | — |
| PUT/PATCH | `/admin/destaques-mes/{destaque_mes}` | `admin.destaques-mes.update` | auth · admin.can:companies | — |
| DELETE | `/admin/destaques-mes/{destaque_mes}` | `admin.destaques-mes.destroy` | auth · admin.can:companies | — |
| GET | `/admin/destaques-mes/{destaque_mes}/edit` | `admin.destaques-mes.edit` | auth · admin.can:companies | `Admin/MonthlyHighlights/Form` |

#### `/admin/diagnostico-empresarial`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/admin/diagnostico-empresarial` | `admin.diagnostico-empresarial.index` | auth · admin.can:companies_diagnostico | `Admin/BusinessDiagnostics/Index` |
| POST | `/admin/diagnostico-empresarial` | `admin.diagnostico-empresarial.store` | auth · admin.can:companies_diagnostico | — |
| GET | `/admin/diagnostico-empresarial/create` | `admin.diagnostico-empresarial.create` | auth · admin.can:companies_diagnostico | `Admin/BusinessDiagnostics/Form` |
| GET | `/admin/diagnostico-empresarial/{diagnostico_empresarial}` | `admin.diagnostico-empresarial.show` | auth · admin.can:companies_diagnostico | `Admin/BusinessDiagnostics/Show` |
| PUT/PATCH | `/admin/diagnostico-empresarial/{diagnostico_empresarial}` | `admin.diagnostico-empresarial.update` | auth · admin.can:companies_diagnostico | — |
| DELETE | `/admin/diagnostico-empresarial/{diagnostico_empresarial}` | `admin.diagnostico-empresarial.destroy` | auth · admin.can:companies_diagnostico | — |
| GET | `/admin/diagnostico-empresarial/{diagnostico_empresarial}/edit` | `admin.diagnostico-empresarial.edit` | auth · admin.can:companies_diagnostico | `Admin/BusinessDiagnostics/Form` |

#### `/admin/em-breve`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/admin/em-breve/{module}` | `admin.coming-soon.show` | auth | `Admin/ComingSoon` |

#### `/admin/empresa-talents`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/admin/empresa-talents` | `admin.empresa-talents.edit` | auth · admin.can:empresa_talents | `Admin/PlatformCompany/Edit` |
| PUT | `/admin/empresa-talents` | `admin.empresa-talents.update` | auth · admin.can:empresa_talents | — |

#### `/admin/entrevistas`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/admin/entrevistas` | `admin.entrevistas.index` | auth · admin.can:entrevistas_ia,view | `Admin/Interviews/Index` |
| POST | `/admin/entrevistas` | `admin.entrevistas.store` | auth · admin.can:entrevistas_ia,create | — |
| GET | `/admin/entrevistas/nova` | `admin.entrevistas.create` | auth · admin.can:entrevistas_ia,create | `Admin/Interviews/Create` |
| GET | `/admin/entrevistas/candidatos` | `admin.entrevistas.candidates` | auth · admin.can:entrevistas_ia,view | JSON (até 10 candidatos ativos com as candidaturas) |
| GET | `/admin/entrevistas/roteiros` | `admin.entrevistas.roteiros.index` | auth · admin.can:entrevistas_roteiros | `Admin/Interviews/Scripts/Index` |
| POST | `/admin/entrevistas/roteiros` | `admin.entrevistas.roteiros.store` | auth · admin.can:entrevistas_roteiros | — |
| GET | `/admin/entrevistas/roteiros/create` | `admin.entrevistas.roteiros.create` | auth · admin.can:entrevistas_roteiros | `Admin/Interviews/Scripts/Edit` |
| PUT/PATCH | `/admin/entrevistas/roteiros/{questionnaire}` | `admin.entrevistas.roteiros.update` | auth · admin.can:entrevistas_roteiros | — |
| DELETE | `/admin/entrevistas/roteiros/{questionnaire}` | `admin.entrevistas.roteiros.destroy` | auth · admin.can:entrevistas_roteiros | — |
| GET | `/admin/entrevistas/roteiros/{questionnaire}/edit` | `admin.entrevistas.roteiros.edit` | auth · admin.can:entrevistas_roteiros | `Admin/Interviews/Scripts/Edit` |
| POST | `/admin/entrevistas/roteiros/{questionnaire}/duplicar` | `admin.entrevistas.roteiros.duplicate` | auth · admin.can:entrevistas_roteiros · admin.can:entrevistas_roteiros,create | — |
| GET | `/admin/entrevistas/{interview}` | `admin.entrevistas.show` | auth · admin.can:entrevistas_ia,view · aceita excluída | `Admin/Interviews/Show` |
| DELETE | `/admin/entrevistas/{interview}` | `admin.entrevistas.destroy` | auth · admin.can:entrevistas_ia,delete (soft delete) | — |
| POST | `/admin/entrevistas/{interview}/restaurar` | `admin.entrevistas.restore` | auth · admin.can:entrevistas_ia,delete · aceita excluída | — |
| POST | `/admin/entrevistas/{interview}/vincular` | `admin.entrevistas.link` | auth · admin.can:entrevistas_ia,edit | — |
| PATCH | `/admin/entrevistas/{interview}/respostas` | `admin.entrevistas.answers.update` | auth · admin.can:entrevistas_ia,edit | — |
| POST | `/admin/entrevistas/{interview}/concluir-revisao` | `admin.entrevistas.review.conclude` | auth · admin.can:entrevistas_ia,edit | — |
| GET | `/admin/entrevistas/{interview}/relatorio.docx` | `admin.entrevistas.report.docx` | auth · admin.can:entrevistas_ia,view | — |
| GET | `/admin/entrevistas/{interview}/relatorio.pdf` | `admin.entrevistas.report.pdf` | auth · admin.can:entrevistas_ia,view | — |
| POST | `/admin/entrevistas/{interview}/reprocessar` | `admin.entrevistas.reprocess` | auth · admin.can:entrevistas_ia,edit | — |

#### `/admin/feedbacks`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/admin/feedbacks` | `admin.feedbacks.index` | auth · admin.can:feedbacks | `Client/Feedbacks/Index` |
| POST | `/admin/feedbacks/company` | `admin.feedbacks.company.store` | auth · admin.can:feedbacks | — |
| DELETE | `/admin/feedbacks/company` | `admin.feedbacks.company.destroy` | auth · admin.can:feedbacks | — |
| GET | `/admin/feedbacks/employees` | `admin.feedbacks.employees.index` | auth · admin.can:feedbacks · Feedback selecionada | — |
| POST | `/admin/feedbacks/employees` | `admin.feedbacks.employees.store` | auth · admin.can:feedbacks · Feedback selecionada | — |
| GET | `/admin/feedbacks/employees/create` | `admin.feedbacks.employees.create` | auth · admin.can:feedbacks · Feedback selecionada | — |
| GET | `/admin/feedbacks/employees/duplicados` | `admin.feedbacks.employees.duplicates` | auth · admin.can:feedbacks · Feedback selecionada · quem administra cadastros | `Client/Feedbacks/Employees/Duplicates` |
| GET | `/admin/feedbacks/employees/unir` | `admin.feedbacks.employees.merge.preview` | auth · admin.can:feedbacks · Feedback selecionada · quem administra cadastros | `Client/Feedbacks/Employees/Merge` |
| POST | `/admin/feedbacks/employees/unir` | `admin.feedbacks.employees.merge` | auth · admin.can:feedbacks · Feedback selecionada · quem administra cadastros | — (exige `confirmed` e `counts`) |
| POST | `/admin/feedbacks/employees/{employee}/evolucao` | `admin.feedbacks.employees.evolution` | auth · admin.can:feedbacks · Feedback selecionada (criar) · trava do provedor e limite | — |
| GET | `/admin/feedbacks/employees/{employee}` | `admin.feedbacks.employees.show` | auth · admin.can:feedbacks · Feedback selecionada | `Client/Feedbacks/Employees/Show` (histórico e Evolução) |
| PUT/PATCH | `/admin/feedbacks/employees/{employee}` | `admin.feedbacks.employees.update` | auth · admin.can:feedbacks · Feedback selecionada | — |
| DELETE | `/admin/feedbacks/employees/{employee}` | `admin.feedbacks.employees.destroy` | auth · admin.can:feedbacks · Feedback selecionada | — |
| GET | `/admin/feedbacks/employees/{employee}/edit` | `admin.feedbacks.employees.edit` | auth · admin.can:feedbacks · Feedback selecionada | — |
| GET | `/admin/feedbacks/sessions` | `admin.feedbacks.sessions.index` | auth · admin.can:feedbacks · Feedback selecionada | `Client/Feedbacks/Sessions/Index` |
| POST | `/admin/feedbacks/sessions` | `admin.feedbacks.sessions.store` | auth · admin.can:feedbacks · Feedback selecionada | — |
| GET | `/admin/feedbacks/sessions/create` | `admin.feedbacks.sessions.create` | auth · admin.can:feedbacks · Feedback selecionada | `Client/Feedbacks/Sessions/Create` |
| GET | `/admin/feedbacks/sessions/{session}` | `admin.feedbacks.sessions.show` | auth · admin.can:feedbacks · Feedback selecionada | `Client/Feedbacks/Sessions/Show` |
| PATCH | `/admin/feedbacks/sessions/{session}` | `admin.feedbacks.sessions.update` | auth · admin.can:feedbacks · Feedback selecionada | — |
| DELETE | `/admin/feedbacks/sessions/{session}` | `admin.feedbacks.sessions.destroy` | auth · admin.can:feedbacks (excluir) · Feedback selecionada | — |
| POST | `/admin/feedbacks/sessions/{session}/assinaturas` | `admin.feedbacks.sessions.signatures` | auth · admin.can:feedbacks · Feedback selecionada | — |
| PATCH | `/admin/feedbacks/sessions/{session}/reabrir` | `admin.feedbacks.sessions.reopen` | auth · admin.can:feedbacks (editar) · Feedback selecionada | — |
| GET | `/admin/feedbacks/sessions/{session}/versao` | `admin.feedbacks.sessions.version.preview` | auth · admin.can:feedbacks · Feedback selecionada | JSON da prévia |
| PATCH | `/admin/feedbacks/sessions/{session}/versao` | `admin.feedbacks.sessions.version.update` | auth · admin.can:feedbacks (editar) · Feedback selecionada | — |
| GET · POST · PUT · DELETE | `/admin/feedbacks/templates` (`/create`, `/{template}`, `/{template}/edit`) | `admin.feedbacks.templates.{index,create,store,edit,update,destroy}` | auth · admin.can:feedbacks · Feedback selecionada | `Client/Feedbacks/Templates/Index` e `Form` |
| POST | `/admin/feedbacks/templates/{template}/duplicar` | `admin.feedbacks.templates.duplicate` | auth · admin.can:feedbacks (criar) · Feedback selecionada | — |
| PATCH | `/admin/feedbacks/templates/{template}/arquivar` | `admin.feedbacks.templates.archive` | auth · admin.can:feedbacks (editar) · Feedback selecionada | — |
| PATCH | `/admin/feedbacks/templates/{template}/reativar` | `admin.feedbacks.templates.unarchive` | auth · admin.can:feedbacks (editar) · Feedback selecionada | — |
| GET | `/admin/feedbacks/templates/{template}/exclusao` | `admin.feedbacks.templates.deletion` | auth · admin.can:feedbacks (o controller exige excluir) · Feedback selecionada | JSON da situação (uso e bloqueio) |
| GET | `/admin/feedbacks/sessions/{session}/edit` | `admin.feedbacks.sessions.edit` | auth · admin.can:feedbacks · Feedback selecionada | `Client/Feedbacks/Sessions/Edit` |
| GET | `/admin/feedbacks/sessions/{session}/pdf` | `admin.feedbacks.sessions.pdf` | auth · admin.can:feedbacks · Feedback selecionada | — |
| POST | `/admin/feedbacks/sessions/{session}/gravacao` | `admin.feedbacks.sessions.recording.store` | auth · admin.can:feedbacks (criar) · Feedback selecionada | — |
| GET | `/admin/feedbacks/sessions/{session}/gravacao/original` | `admin.feedbacks.sessions.recording.original` | auth · admin.can:feedbacks · Feedback selecionada | JSON do texto original |
| DELETE | `/admin/feedbacks/sessions/{session}/gravacao` | `admin.feedbacks.sessions.recording.destroy` | auth · admin.can:feedbacks (excluir) · Feedback selecionada | — |
| GET | `/admin/feedbacks/sessions/{session}/gravacao/trechos` | `admin.feedbacks.sessions.recording.samples` | auth · admin.can:feedbacks (criar) · Feedback selecionada | JSON (trechos por falante, sem cache) |
| POST | `/admin/feedbacks/sessions/{session}/gravacao/falantes` | `admin.feedbacks.sessions.recording.speakers` | auth · admin.can:feedbacks (criar) · Feedback selecionada | — |
| POST | `/admin/feedbacks/sessions/{session}/gravacao/processar` | `admin.feedbacks.sessions.recording.process` | auth · admin.can:feedbacks (criar) · Feedback selecionada · trava do provedor e limite | — |
| POST | `/admin/feedbacks/sessions/{session}/gravacao/tentar-novamente` | `admin.feedbacks.sessions.recording.retry` | idem | — |
| POST | `/admin/feedbacks/sessions/{session}/gravacao/relatorio` | `admin.feedbacks.sessions.recording.report` | idem | — |
| PUT | `/admin/feedbacks/sessions/{session}/gravacao/transcricao-limpa` | `admin.feedbacks.sessions.recording.clean` | auth · admin.can:feedbacks (editar) · Feedback selecionada | — |
| POST | `/admin/feedbacks/sessions/{session}/gravacao/voltar` | `admin.feedbacks.sessions.recording.rewind` | auth · admin.can:feedbacks (criar; «Enviar» exige excluir) · Feedback selecionada · sem assinatura nem processamento | — |

#### `/admin/ferias`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/admin/ferias` | `admin.ferias.index` | auth · admin.can:ferias | `Client/Leaves/Index` |
| POST | `/admin/ferias` | `admin.ferias.store` | auth · admin.can:ferias · Ferias selecionada | — |
| POST | `/admin/ferias/company` | `admin.ferias.company.store` | auth · admin.can:ferias | — |
| GET | `/admin/ferias/create` | `admin.ferias.create` | auth · admin.can:ferias · Ferias selecionada | `Client/Leaves/Form` |
| PUT | `/admin/ferias/{leave}` | `admin.ferias.update` | auth · admin.can:ferias · Ferias selecionada | — |
| DELETE | `/admin/ferias/{leave}` | `admin.ferias.destroy` | auth · admin.can:ferias · Ferias selecionada | — |
| GET | `/admin/ferias/{leave}/edit` | `admin.ferias.edit` | auth · admin.can:ferias · Ferias selecionada | `Client/Leaves/Form` |

#### `/admin/financeiro`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/admin/financeiro` | `admin.financeiro.dashboard` | auth · admin.can:financeiro_resumo | `Admin/Finance/Dashboard` |
| GET | `/admin/financeiro/comissoes` | `admin.financeiro.comissoes.index` | auth · admin.can:financeiro_comissoes | `Admin/Finance/Commissions/Index` |
| PATCH | `/admin/financeiro/comissoes/{commission}` | `admin.financeiro.comissoes.update` | auth · admin.can:financeiro_comissoes | — |
| POST | `/admin/financeiro/comissoes/{commission}/pagamentos` | `admin.financeiro.comissoes.pagamentos.store` | auth · admin.can:financeiro_comissoes | — |
| DELETE | `/admin/financeiro/comissoes/{commission}/pagamentos/{payment}` | `admin.financeiro.comissoes.pagamentos.destroy` | auth · admin.can:financeiro_comissoes | — |
| POST | `/admin/financeiro/comissoes/{commission}/devolucoes` | `admin.financeiro.comissoes.devolucoes.store` | auth · admin.can:financeiro_comissoes | — |
| POST | `/admin/financeiro/comissoes/{commission}/devolucoes/{refund}/registros` | `admin.financeiro.comissoes.devolucoes.registros.store` | auth · admin.can:financeiro_comissoes | — |
| POST | `/admin/financeiro/comissoes/{commission}/devolucoes/{refund}/perda` | `admin.financeiro.comissoes.devolucoes.perda.store` | auth · admin.can:financeiro_comissoes · admin.can:financeiro_comissoes_adiantamento,create | — |
| GET | `/admin/financeiro/contas-a-pagar` | `admin.financeiro.contas-a-pagar.index` | auth · admin.can:financeiro_contas_a_pagar | `Admin/Finance/Payables/Index` |
| POST | `/admin/financeiro/contas-a-pagar` | `admin.financeiro.contas-a-pagar.store` | auth · admin.can:financeiro_contas_a_pagar | — |
| GET | `/admin/financeiro/contas-a-pagar/nova` | `admin.financeiro.contas-a-pagar.create` | auth · admin.can:financeiro_contas_a_pagar | `Admin/Finance/Payables/Form` |
| PUT | `/admin/financeiro/contas-a-pagar/{payable}` | `admin.financeiro.contas-a-pagar.update` | auth · admin.can:financeiro_contas_a_pagar | — |
| DELETE | `/admin/financeiro/contas-a-pagar/{payable}` | `admin.financeiro.contas-a-pagar.destroy` | auth · admin.can:financeiro_contas_a_pagar | — |
| GET | `/admin/financeiro/contas-a-pagar/{payable}/editar` | `admin.financeiro.contas-a-pagar.edit` | auth · admin.can:financeiro_contas_a_pagar | `Admin/Finance/Payables/Form` |
| PATCH | `/admin/financeiro/contas-a-pagar/{payable}/pagar` | `admin.financeiro.contas-a-pagar.mark-paid` | auth · admin.can:financeiro_contas_a_pagar | — |
| GET | `/admin/financeiro/contas-a-receber` | `admin.financeiro.contas-a-receber.index` | auth · admin.can:financeiro_contas_a_receber | `Admin/Finance/Receivables/Index` |
| POST | `/admin/financeiro/contas-a-receber` | `admin.financeiro.contas-a-receber.store` | auth · admin.can:financeiro_contas_a_receber | — |
| GET | `/admin/financeiro/contas-a-receber/nova` | `admin.financeiro.contas-a-receber.create` | auth · admin.can:financeiro_contas_a_receber | `Admin/Finance/Receivables/Form` |
| PUT | `/admin/financeiro/contas-a-receber/{receivable}` | `admin.financeiro.contas-a-receber.update` | auth · admin.can:financeiro_contas_a_receber | — |
| DELETE | `/admin/financeiro/contas-a-receber/{receivable}` | `admin.financeiro.contas-a-receber.destroy` | auth · admin.can:financeiro_contas_a_receber | — |
| GET | `/admin/financeiro/contas-a-receber/{receivable}/editar` | `admin.financeiro.contas-a-receber.edit` | auth · admin.can:financeiro_contas_a_receber | `Admin/Finance/Receivables/Form` |
| PATCH | `/admin/financeiro/contas-a-receber/{receivable}/receber` | `admin.financeiro.contas-a-receber.mark-paid` | auth · admin.can:financeiro_contas_a_receber | — |
| GET | `/admin/financeiro/contas-bancarias` | `admin.financeiro.contas-bancarias.index` | auth · admin.can:financeiro_contas_bancarias | `Admin/Finance/BankAccounts/Index` |
| POST | `/admin/financeiro/contas-bancarias` | `admin.financeiro.contas-bancarias.store` | auth · admin.can:financeiro_contas_bancarias | — |
| GET | `/admin/financeiro/contas-bancarias/nova` | `admin.financeiro.contas-bancarias.create` | auth · admin.can:financeiro_contas_bancarias | `Admin/Finance/BankAccounts/Form` |
| POST | `/admin/financeiro/contas-bancarias/transferir` | `admin.financeiro.contas-bancarias.transfer` | auth · admin.can:financeiro_contas_bancarias | — |
| PUT | `/admin/financeiro/contas-bancarias/{bank_account}` | `admin.financeiro.contas-bancarias.update` | auth · admin.can:financeiro_contas_bancarias | — |
| DELETE | `/admin/financeiro/contas-bancarias/{bank_account}` | `admin.financeiro.contas-bancarias.destroy` | auth · admin.can:financeiro_contas_bancarias | — |
| GET | `/admin/financeiro/contas-bancarias/{bank_account}/editar` | `admin.financeiro.contas-bancarias.edit` | auth · admin.can:financeiro_contas_bancarias | `Admin/Finance/BankAccounts/Form` |
| GET | `/admin/dre` | `admin.dre.index` | auth · admin.can:financeiro_dre,view | `Admin/Finance/Dre/Index` |
| GET | `/admin/financeiro/dre/{path?}` | `admin.financeiro.dre.legacy` | auth · redireciona (301) para `/admin/dre` | — |
| POST | `/admin/dre/contas` | `admin.dre.contas.store` | auth · admin.can:financeiro_dre,edit | — |
| PUT | `/admin/dre/contas/{account}` | `admin.dre.contas.update` | auth · admin.can:financeiro_dre,edit | — |
| DELETE | `/admin/dre/contas/{account}` | `admin.dre.contas.destroy` | auth · admin.can:financeiro_dre,edit | — |
| PATCH | `/admin/dre/contas/{account}/situacao` | `admin.dre.contas.toggle` | auth · admin.can:financeiro_dre,edit | — |
| GET | `/admin/dre/exportar/excel` | `admin.dre.exportar.excel` | auth · admin.can:financeiro_dre,view | — |
| GET | `/admin/dre/exportar/pdf` | `admin.dre.exportar.pdf` | auth · admin.can:financeiro_dre,view | — |
| POST | `/admin/dre/importacao` | `admin.dre.importacao.store` | auth · admin.can:financeiro_dre,edit · throttle 20/min | — (JSON: prévia) |
| GET | `/admin/dre/importacao/modelo` | `admin.dre.importacao.modelo` | auth · admin.can:financeiro_dre,edit | — (`.xlsx`) |
| POST | `/admin/dre/importacao/{token}/previa` | `admin.dre.importacao.previa` | auth · admin.can:financeiro_dre,edit | — (JSON) |
| POST | `/admin/dre/importacao/{token}/confirmar` | `admin.dre.importacao.confirmar` | auth · admin.can:financeiro_dre,edit | — (JSON: resumo) |
| DELETE | `/admin/dre/importacao/{token}` | `admin.dre.importacao.cancelar` | auth · admin.can:financeiro_dre,edit | — |
| PUT | `/admin/dre/lancamentos` | `admin.dre.lancamentos.update` | auth · admin.can:financeiro_dre,edit | — |
| POST | `/admin/dre/linhas` | `admin.dre.linhas.store` | auth · admin.can:financeiro_dre,edit | — |
| PUT | `/admin/dre/linhas/{line}` | `admin.dre.linhas.update` | auth · admin.can:financeiro_dre,edit | — |
| PATCH | `/admin/dre/linhas/{line}/situacao` | `admin.dre.linhas.toggle` | auth · admin.can:financeiro_dre,edit | — |
| POST | `/admin/dre/meses/{year}/{month}/fechar` | `admin.dre.meses.fechar` | auth · admin.can:financeiro_dre,validate | — |
| POST | `/admin/dre/meses/{year}/{month}/reabrir` | `admin.dre.meses.reabrir` | auth · admin.can:financeiro_dre,validate | — |
| POST | `/admin/dre/plano-padrao` | `admin.dre.plano-padrao.store` | auth · admin.can:financeiro_dre,edit | — |
| GET | `/admin/financeiro/formas-pagamento` | `admin.financeiro.formas-pagamento.index` | auth · admin.can:financeiro_formas_pagamento | `Admin/Finance/PaymentMethods/Index` |
| POST | `/admin/financeiro/formas-pagamento` | `admin.financeiro.formas-pagamento.store` | auth · admin.can:financeiro_formas_pagamento | — |
| GET | `/admin/financeiro/formas-pagamento/create` | `admin.financeiro.formas-pagamento.create` | auth · admin.can:financeiro_formas_pagamento | `Admin/Finance/PaymentMethods/Form` |
| PUT/PATCH | `/admin/financeiro/formas-pagamento/{payment_method}` | `admin.financeiro.formas-pagamento.update` | auth · admin.can:financeiro_formas_pagamento | — |
| DELETE | `/admin/financeiro/formas-pagamento/{payment_method}` | `admin.financeiro.formas-pagamento.destroy` | auth · admin.can:financeiro_formas_pagamento | — |
| GET | `/admin/financeiro/formas-pagamento/{payment_method}/edit` | `admin.financeiro.formas-pagamento.edit` | auth · admin.can:financeiro_formas_pagamento | `Admin/Finance/PaymentMethods/Form` |
| PATCH | `/admin/financeiro/parcelas/{installment}` | `admin.financeiro.parcelas.update` | auth · admin.can:financeiro_vendas ou financeiro_contas_a_receber | — |
| GET | `/admin/financeiro/parcelas/{installment}/comprovante` | `admin.financeiro.parcelas.comprovante` | auth · admin.can:financeiro_vendas ou financeiro_contas_a_receber | — |
| PATCH | `/admin/financeiro/parcelas/{installment}/pagamento` | `admin.financeiro.parcelas.pagamento` | auth · admin.can:financeiro_vendas ou financeiro_contas_a_receber | — |
| GET | `/admin/financeiro/vendas` | `admin.financeiro.vendas.index` | auth · admin.can:financeiro_vendas | `Admin/Finance/Sales/Index` |
| POST | `/admin/financeiro/vendas` | `admin.financeiro.vendas.store` | auth · admin.can:financeiro_vendas | — |
| GET | `/admin/financeiro/vendas/nova` | `admin.financeiro.vendas.create` | auth · admin.can:financeiro_vendas | `Admin/Finance/Sales/Form` |
| PUT | `/admin/financeiro/vendas/{sale}` | `admin.financeiro.vendas.update` | auth · admin.can:financeiro_vendas | — |
| DELETE | `/admin/financeiro/vendas/{sale}` | `admin.financeiro.vendas.destroy` | auth · admin.can:financeiro_vendas | — |
| GET | `/admin/financeiro/vendas/{sale}` | `admin.financeiro.vendas.show` | auth · admin.can:financeiro_vendas | `Admin/Finance/Sales/Show` |
| GET | `/admin/financeiro/vendas/{sale}/editar` | `admin.financeiro.vendas.edit` | auth · admin.can:financeiro_vendas | `Admin/Finance/Sales/Form` |

#### `/admin/interessados-landing`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/admin/interessados-landing` | `admin.landing-interest.index` | auth · admin.can:landing_interest | `Admin/LandingInterest/Index` |
| POST | `/admin/interessados-landing` | `admin.landing-interest.store` | auth · admin.can:landing_interest | — |
| PATCH | `/admin/interessados-landing/{submission}` | `admin.landing-interest.update` | auth · admin.can:landing_interest | — |
| DELETE | `/admin/interessados-landing/{submission}` | `admin.landing-interest.destroy` | auth · admin.can:landing_interest | — |
| POST | `/admin/interessados-landing/{submission}/converter` | `admin.landing-interest.convert` | auth · admin.can:landing_interest · admin.can:companies,create | — |

#### `/admin/mapa-proposito`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/admin/mapa-proposito` | `admin.mapa-proposito.index` | auth · admin.can:companies | — |
| POST | `/admin/mapa-proposito/analisar` | `admin.mapa-proposito.analyze` | auth · admin.can:companies | — |
| GET | `/admin/mapa-proposito/resultados` | `admin.mapa-proposito.dashboard` | auth · admin.can:companies | — |

#### `/admin/methodology-templates`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/admin/methodology-templates` | `admin.methodology-templates.index` | auth · admin.can:methodology | `Admin/Methodology/Templates/Index` |
| POST | `/admin/methodology-templates` | `admin.methodology-templates.store` | auth · admin.can:methodology | — |
| GET | `/admin/methodology-templates/create` | `admin.methodology-templates.create` | auth · admin.can:methodology | `Admin/Methodology/Templates/Create` |
| GET | `/admin/methodology-templates/{template}` | `admin.methodology-templates.show` | auth · admin.can:methodology | `Admin/Methodology/Templates/Show` |
| PUT/PATCH | `/admin/methodology-templates/{template}` | `admin.methodology-templates.update` | auth · admin.can:methodology | — |
| DELETE | `/admin/methodology-templates/{template}` | `admin.methodology-templates.destroy` | auth · admin.can:methodology | — |
| GET | `/admin/methodology-templates/{template}/edit` | `admin.methodology-templates.edit` | auth · admin.can:methodology | `Admin/Methodology/Templates/Edit` |

#### `/admin/metodologia`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/admin/metodologia` | `admin.metodologia.index` | auth · admin.can:methodology | `Admin/Methodology/Index` |

#### `/admin/noticias`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/admin/noticias` | `admin.news.feed` | auth | — |

#### `/admin/oportunidades-nr1`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/admin/oportunidades-nr1` | `admin.nr1-opportunities.index` | auth · admin.can:nr1_oportunidades,view | `Admin/Nr1Opportunities/Index` |
| GET | `/admin/oportunidades-nr1/fila/{opportunity}` | `admin.nr1-opportunities.opportunity` | auth · admin.can:nr1_oportunidades,view | `Admin/Nr1Opportunities/Opportunity` |
| POST | `/admin/oportunidades-nr1/fila/{opportunity}/assumir` | `admin.nr1-opportunities.assume` | auth · admin.can:nr1_oportunidades,edit | — |
| POST | `/admin/oportunidades-nr1/fila/{opportunity}/estado` | `admin.nr1-opportunities.status` | auth · admin.can:nr1_oportunidades,edit | — |
| POST | `/admin/oportunidades-nr1/fila/{opportunity}/proxima-acao` | `admin.nr1-opportunities.next-action` | auth · admin.can:nr1_oportunidades,edit | — |
| GET | `/admin/oportunidades-nr1/{survey}` | `admin.nr1-opportunities.show` | auth · admin.can:nr1_oportunidades,view | `Admin/Nr1Opportunities/Show` |

#### `/admin/plans`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/admin/plans` | `admin.plans.index` | auth · admin.can:plans | `Admin/Plans/Index` |
| POST | `/admin/plans` | `admin.plans.store` | auth · admin.can:plans | — |
| GET | `/admin/plans/create` | `admin.plans.create` | auth · admin.can:plans | `Admin/Plans/Create` |
| PUT/PATCH | `/admin/plans/{plan}` | `admin.plans.update` | auth · admin.can:plans | — |
| DELETE | `/admin/plans/{plan}` | `admin.plans.destroy` | auth · admin.can:plans | — |
| GET | `/admin/plans/{plan}/edit` | `admin.plans.edit` | auth · admin.can:plans | `Admin/Plans/Edit` |

#### `/admin/ponto`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/admin/ponto` | `admin.ponto.index` | auth · admin.can:rhid | `Admin/TimeClock/Index` |
| GET | `/admin/ponto/companies/{company}/configuracao` | `admin.ponto.companies.settings.edit` | auth · admin.can:rhid | `Admin/TimeClock/Settings` |
| GET | `/admin/ponto/companies/{company}/espelhos/auto-import` | `admin.ponto.companies.espelhos.auto-import` | auth · admin.can:rhid | — |
| POST | `/admin/ponto/companies/{company}/espelhos/batch` | `admin.ponto.companies.espelhos.batch.start` | auth · admin.can:rhid | — |
| GET | `/admin/ponto/companies/{company}/espelhos/batch/{batch}` | `admin.ponto.companies.espelhos.batch.show` | auth · admin.can:rhid | — |
| GET | `/admin/ponto/companies/{company}/espelhos/imports` | `admin.ponto.companies.espelhos.imports.index` | auth · admin.can:rhid | — |
| GET | `/admin/ponto/companies/{company}/espelhos/imports/{import}` | `admin.ponto.companies.espelhos.imports.show` | auth · admin.can:rhid | — |
| GET | `/admin/ponto/companies/{company}/espelhos/imports/{import}/file` | `admin.ponto.companies.espelhos.imports.file` | auth · admin.can:rhid | — |
| POST | `/admin/ponto/companies/{company}/espelhos/imports/{import}/parse-sync` | `admin.ponto.companies.espelhos.imports.parse-sync` | auth · admin.can:rhid | — |
| POST | `/admin/ponto/companies/{company}/espelhos/imports/{import}/reparse` | `admin.ponto.companies.espelhos.imports.reparse` | auth · admin.can:rhid | — |
| POST | `/admin/ponto/companies/{company}/espelhos/store` | `admin.ponto.companies.espelhos.store` | auth · admin.can:rhid | — |
| GET | `/admin/ponto/companies/{company}/justification-types` | `admin.ponto.companies.justification-types` | auth · admin.can:rhid | — |
| POST | `/admin/ponto/companies/{company}/justifications` | `admin.ponto.companies.justifications.store` | auth · admin.can:rhid | — |
| POST | `/admin/ponto/companies/{company}/justifications/list` | `admin.ponto.companies.justifications.list` | auth · admin.can:rhid | — |
| PUT | `/admin/ponto/companies/{company}/justifications/{id}` | `admin.ponto.companies.justifications.update` | auth · admin.can:rhid | — |
| DELETE | `/admin/ponto/companies/{company}/justifications/{id}` | `admin.ponto.companies.justifications.destroy` | auth · admin.can:rhid | — |
| GET | `/admin/ponto/companies/{company}/last-punches` | `admin.ponto.companies.last-punches` | auth · admin.can:rhid | — |
| GET | `/admin/ponto/companies/{company}/metrics` | `admin.ponto.companies.metrics` | auth · admin.can:rhid | — |
| GET | `/admin/ponto/companies/{company}/people` | `admin.ponto.companies.people` | auth · admin.can:rhid | — |
| GET | `/admin/ponto/companies/{company}/punch-schedule` | `admin.ponto.companies.punch-schedule.show` | auth · admin.can:rhid | — |
| PUT | `/admin/ponto/companies/{company}/punch-schedule` | `admin.ponto.companies.punch-schedule.update` | auth · admin.can:rhid | — |
| GET | `/admin/ponto/companies/{company}/reports/download` | `admin.ponto.companies.reports.download` | auth · admin.can:rhid | — |
| POST | `/admin/ponto/companies/{company}/reports/start` | `admin.ponto.companies.reports.start` | auth · admin.can:rhid | — |
| GET | `/admin/ponto/companies/{company}/reports/status` | `admin.ponto.companies.reports.status` | auth · admin.can:rhid | — |
| GET | `/admin/ponto/companies/{company}/schedule-adherence` | `admin.ponto.companies.schedule-adherence` | auth · admin.can:rhid | — |
| POST | `/admin/ponto/companies/{company}/schedule-preferences/batch` | `admin.ponto.companies.schedule-preferences.batch` | auth · admin.can:rhid | — |
| PUT | `/admin/ponto/companies/{company}/settings` | `admin.ponto.companies.settings.update` | auth · admin.can:rhid | — |
| POST | `/admin/ponto/companies/{company}/settings/test` | `admin.ponto.companies.settings.test` | auth · admin.can:rhid | — |

#### `/admin/regulamento-interno`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/admin/regulamento-interno` | `admin.regulamento-interno.index` | auth · admin.can:companies | `Admin/InternalRegulations/Index` |
| POST | `/admin/regulamento-interno` | `admin.regulamento-interno.store` | auth · admin.can:companies | — |
| GET | `/admin/regulamento-interno/create` | `admin.regulamento-interno.create` | auth · admin.can:companies | `Admin/InternalRegulations/Form` |
| GET | `/admin/regulamento-interno/{regulamento_interno}` | `admin.regulamento-interno.show` | auth · admin.can:companies | — |
| PUT/PATCH | `/admin/regulamento-interno/{regulamento_interno}` | `admin.regulamento-interno.update` | auth · admin.can:companies | — |
| DELETE | `/admin/regulamento-interno/{regulamento_interno}` | `admin.regulamento-interno.destroy` | auth · admin.can:companies | — |
| GET | `/admin/regulamento-interno/{regulamento_interno}/download` | `admin.regulamento-interno.download` | auth · admin.can:companies | — |
| GET | `/admin/regulamento-interno/{regulamento_interno}/edit` | `admin.regulamento-interno.edit` | auth · admin.can:companies | `Admin/InternalRegulations/Form` |

#### `/admin/reunioes`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/admin/reunioes` | `admin.reunioes.index` | auth · admin.can:entrevistas_reunioes | `Admin/Meetings/Index` |
| POST | `/admin/reunioes` | `admin.reunioes.store` | auth · admin.can:entrevistas_reunioes | — |
| GET | `/admin/reunioes/nova` | `admin.reunioes.create` | auth · admin.can:entrevistas_reunioes | `Admin/Meetings/Create` |
| GET | `/admin/reunioes/{meeting}` | `admin.reunioes.show` | auth · admin.can:entrevistas_reunioes | `Admin/Meetings/Show` |
| DELETE | `/admin/reunioes/{meeting}` | `admin.reunioes.destroy` | auth · admin.can:entrevistas_reunioes | — |
| PATCH | `/admin/reunioes/{meeting}/ata` | `admin.reunioes.minutes.update` | auth · admin.can:entrevistas_reunioes | — |
| POST | `/admin/reunioes/{meeting}/audio` | `admin.reunioes.audio.store` | auth · admin.can:entrevistas_reunioes | — |
| POST | `/admin/reunioes/{meeting}/reprocessar` | `admin.reunioes.reprocess` | auth · admin.can:entrevistas_reunioes | — |

#### `/admin/rhid`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/admin/rhid/{path?}` | `admin.` | auth · admin.can:rhid | — |

#### `/admin/settings`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/admin/settings` | `admin.settings.edit` | auth · admin.can:settings | `Admin/Settings/Index` |
| PUT | `/admin/settings/ai` | `admin.settings.ai.update` | auth · admin.can:settings | — |
| POST | `/admin/settings/ai/test` | `admin.settings.ai.test` | auth · admin.can:settings | — |
| POST | `/admin/settings/ai/test-transcription` | `admin.settings.ai.test-transcription` | auth · admin.can:settings | — |
| PUT | `/admin/settings/mail` | `admin.settings.mail.update` | auth · admin.can:settings | — |
| POST | `/admin/settings/mail/test` | `admin.settings.mail.test` | auth · admin.can:settings | — |
| PUT | `/admin/settings/solides` | `admin.settings.solides.update` | auth · admin.can:settings | — |
| POST | `/admin/settings/solides/test` | `admin.settings.solides.test` | auth · admin.can:settings | — |
| PUT | `/admin/settings/feedbacks-ia/aprovacao` | `admin.settings.feedback-ai.approve` | auth · admin.can:settings | — (exige `confirmed`) |
| DELETE | `/admin/settings/feedbacks-ia/aprovacao` | `admin.settings.feedback-ai.revoke` | auth · admin.can:settings | — |
| PUT | `/admin/settings/feedbacks-ia/limites/{company}` | `admin.settings.feedback-ai.limit` | auth · admin.can:settings | — (`limit_cents`, nulo = padrão) |
| GET | `/admin/frases-do-dia` | `admin.frases-do-dia.index` | auth · admin.can:settings | `Admin/DailyQuotes/Index` |
| GET | `/admin/frases-do-dia/create` | `admin.frases-do-dia.create` | auth · admin.can:settings | `Admin/DailyQuotes/Form` |
| POST | `/admin/frases-do-dia` | `admin.frases-do-dia.store` | auth · admin.can:settings | — |
| GET | `/admin/frases-do-dia/{daily_quote}/edit` | `admin.frases-do-dia.edit` | auth · admin.can:settings | `Admin/DailyQuotes/Form` |
| PUT/PATCH | `/admin/frases-do-dia/{daily_quote}` | `admin.frases-do-dia.update` | auth · admin.can:settings | — |
| DELETE | `/admin/frases-do-dia/{daily_quote}` | `admin.frases-do-dia.destroy` | auth · admin.can:settings | — |

#### `/admin/solides`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/admin/solides/curriculos` | `admin.solides.curriculos.index` | auth · admin.can:solides_banco_talentos | `Admin/Solides/Resumes/Index` |

#### `/admin/solucoes-nr1`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/admin/solucoes-nr1` | `admin.service-matches.index` | auth · admin.can:methodology | `Admin/ServiceMatches/Index` |
| PATCH | `/admin/solucoes-nr1/{match}` | `admin.service-matches.update` | auth · admin.can:methodology | — |
| POST | `/admin/solucoes-nr1/{match}/revisar` | `admin.service-matches.approve` | auth · admin.can:methodology | — |

#### `/admin/sugestoes`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/admin/sugestoes` | `admin.suggestions.index` | auth · admin.can:sugestoes | `Client/Suggestions/Index` |
| POST | `/admin/sugestoes/company` | `admin.suggestions.company.store` | auth · admin.can:sugestoes | — |
| GET | `/admin/sugestoes/{suggestion}` | `admin.suggestions.show` | auth · admin.can:sugestoes · Suggestion selecionada | `Client/Suggestions/Show` |
| PATCH | `/admin/sugestoes/{suggestion}/status` | `admin.suggestions.status` | auth · admin.can:sugestoes · Suggestion selecionada | — |

#### `/admin/survey-templates`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/admin/survey-templates` | `admin.survey-templates.index` | auth · admin.can:survey_templates | `Admin/SurveyTemplates/Index` |
| POST | `/admin/survey-templates` | `admin.survey-templates.store` | auth · admin.can:survey_templates | — |
| GET | `/admin/survey-templates/create` | `admin.survey-templates.create` | auth · admin.can:survey_templates | `Admin/SurveyTemplates/Create` |
| GET | `/admin/survey-templates/{survey_template}` | `admin.survey-templates.show` | auth · admin.can:survey_templates | `Admin/SurveyTemplates/Show` |
| PUT/PATCH | `/admin/survey-templates/{survey_template}` | `admin.survey-templates.update` | auth · admin.can:survey_templates | — |
| DELETE | `/admin/survey-templates/{survey_template}` | `admin.survey-templates.destroy` | auth · admin.can:survey_templates | — |
| GET | `/admin/survey-templates/{survey_template}/edit` | `admin.survey-templates.edit` | auth · admin.can:survey_templates | `Admin/SurveyTemplates/Edit` |

#### `/admin/nr1/videos`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/admin/nr1/videos` | `admin.nr1-videos.index` | auth · admin.can:survey_templates | `Admin/Nr1Videos/Index` |
| POST | `/admin/nr1/videos` | `admin.nr1-videos.store` | auth · admin.can:survey_templates | — |
| PUT | `/admin/nr1/videos/{nr1_video}` | `admin.nr1-videos.update` | auth · admin.can:survey_templates | — |
| POST | `/admin/nr1/videos/{nr1_video}/substituir` | `admin.nr1-videos.replace` | auth · admin.can:survey_templates | — |
| DELETE | `/admin/nr1/videos/{nr1_video}` | `admin.nr1-videos.destroy` | auth · admin.can:survey_templates | — |
| GET | `/admin/nr1/videos/{nr1_video}/arquivo` | `admin.nr1-videos.stream` | auth · admin.can:survey_templates | — |

#### `/admin/tarefas`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| DELETE | `/admin/tarefas/anexos/{attachment}` | `admin.tarefas.anexos.destroy` | auth · admin.can:tarefas | — |
| PATCH | `/admin/tarefas/cards/{card}` | `admin.tarefas.cards.update` | auth · admin.can:tarefas | — |
| DELETE | `/admin/tarefas/cards/{card}` | `admin.tarefas.cards.destroy` | auth · admin.can:tarefas | — |
| POST | `/admin/tarefas/cards/{card}/anexos` | `admin.tarefas.cards.anexos.store` | auth · admin.can:tarefas | — |
| POST | `/admin/tarefas/cards/{card}/arquivar` | `admin.tarefas.cards.arquivar` | auth · admin.can:tarefas | — |
| POST | `/admin/tarefas/cards/{card}/checklists` | `admin.tarefas.cards.checklists.store` | auth · admin.can:tarefas | — |
| POST | `/admin/tarefas/cards/{card}/checklists/reordenar` | `admin.tarefas.cards.checklists.reorder` | auth · admin.can:tarefas | — |
| POST | `/admin/tarefas/cards/{card}/comentarios` | `admin.tarefas.cards.comentarios.store` | auth · admin.can:tarefas | — |
| POST | `/admin/tarefas/cards/{card}/mover` | `admin.tarefas.cards.move` | auth · admin.can:tarefas | — |
| POST | `/admin/tarefas/cards/{card}/restaurar` | `admin.tarefas.cards.restaurar` | auth · admin.can:tarefas | — |
| PATCH | `/admin/tarefas/checklist-itens/{item}` | `admin.tarefas.checklist-itens.update` | auth · admin.can:tarefas | — |
| DELETE | `/admin/tarefas/checklist-itens/{item}` | `admin.tarefas.checklist-itens.destroy` | auth · admin.can:tarefas | — |
| PATCH | `/admin/tarefas/checklists/{checklist}` | `admin.tarefas.checklists.update` | auth · admin.can:tarefas | — |
| DELETE | `/admin/tarefas/checklists/{checklist}` | `admin.tarefas.checklists.destroy` | auth · admin.can:tarefas | — |
| POST | `/admin/tarefas/checklists/{checklist}/itens` | `admin.tarefas.checklists.itens.store` | auth · admin.can:tarefas | — |
| POST | `/admin/tarefas/checklists/{checklist}/itens/reordenar` | `admin.tarefas.checklists.itens.reorder` | auth · admin.can:tarefas | — |
| DELETE | `/admin/tarefas/comentarios/{comment}` | `admin.tarefas.comentarios.destroy` | auth · admin.can:tarefas | — |
| PATCH | `/admin/tarefas/labels/{label}` | `admin.tarefas.labels.update` | auth · admin.can:tarefas | — |
| DELETE | `/admin/tarefas/labels/{label}` | `admin.tarefas.labels.destroy` | auth · admin.can:tarefas | — |
| PATCH | `/admin/tarefas/listas/{list}` | `admin.tarefas.listas.update` | auth · admin.can:tarefas | — |
| DELETE | `/admin/tarefas/listas/{list}` | `admin.tarefas.listas.destroy` | auth · admin.can:tarefas | — |
| POST | `/admin/tarefas/listas/{list}/arquivar` | `admin.tarefas.listas.arquivar` | auth · admin.can:tarefas | — |
| POST | `/admin/tarefas/listas/{list}/cards` | `admin.tarefas.listas.cards.store` | auth · admin.can:tarefas | — |
| POST | `/admin/tarefas/listas/{list}/restaurar` | `admin.tarefas.listas.restaurar` | auth · admin.can:tarefas | — |
| PATCH | `/admin/tarefas/processo-cards/{template_card}` | `admin.tarefas.processo-cards.update` | auth · admin.can:tarefas | — |
| DELETE | `/admin/tarefas/processo-cards/{template_card}` | `admin.tarefas.processo-cards.destroy` | auth · admin.can:tarefas | — |
| PATCH | `/admin/tarefas/processo-listas/{template_list}` | `admin.tarefas.processo-listas.update` | auth · admin.can:tarefas | — |
| DELETE | `/admin/tarefas/processo-listas/{template_list}` | `admin.tarefas.processo-listas.destroy` | auth · admin.can:tarefas | — |
| POST | `/admin/tarefas/processo-listas/{template_list}/cards` | `admin.tarefas.processo-listas.cards.store` | auth · admin.can:tarefas | — |
| GET | `/admin/tarefas/processos` | `admin.tarefas.processos.index` | auth · admin.can:tarefas | `Admin/Tasks/Processes/Index` |
| POST | `/admin/tarefas/processos` | `admin.tarefas.processos.store` | auth · admin.can:tarefas | — |
| GET | `/admin/tarefas/processos/create` | `admin.tarefas.processos.create` | auth · admin.can:tarefas | `Admin/Tasks/Processes/Create` |
| GET | `/admin/tarefas/processos/{template}` | `admin.tarefas.processos.show` | auth · admin.can:tarefas | — |
| PUT/PATCH | `/admin/tarefas/processos/{template}` | `admin.tarefas.processos.update` | auth · admin.can:tarefas | — |
| DELETE | `/admin/tarefas/processos/{template}` | `admin.tarefas.processos.destroy` | auth · admin.can:tarefas | — |
| POST | `/admin/tarefas/processos/{template}/ativar` | `admin.tarefas.processos.ativar` | auth · admin.can:tarefas | — |
| GET | `/admin/tarefas/processos/{template}/edit` | `admin.tarefas.processos.edit` | auth · admin.can:tarefas | `Admin/Tasks/Processes/Edit` |
| POST | `/admin/tarefas/processos/{template}/listas` | `admin.tarefas.processos.listas.store` | auth · admin.can:tarefas | — |
| GET | `/admin/tarefas/quadros` | `admin.tarefas.quadros.index` | auth · admin.can:tarefas | `Admin/Tasks/Boards/Index` (todos os quadros; recarga parcial `boardPayloads` com o cabeçalho `X-Task-Boards`) |
| POST | `/admin/tarefas/quadros` | `admin.tarefas.quadros.store` | auth · admin.can:tarefas | — |
| GET | `/admin/tarefas/quadros/ativar` | `admin.tarefas.quadros.ativar` | auth · admin.can:tarefas | `Admin/Tasks/Boards/Activate` |
| GET | `/admin/tarefas/empresas/{company}/acesso` | `admin.tarefas.empresas.acesso` | auth · admin.can:tarefas | JSON somente leitura (`CompanyTaskAccess`; `?quadro={board}` opcional, 404 se o quadro for de outra empresa) |
| GET | `/admin/tarefas/quadros/create` | `admin.tarefas.quadros.create` | auth · admin.can:tarefas | `Admin/Tasks/Boards/Create` |
| POST | `/admin/tarefas/quadros/reordenar` | `admin.tarefas.quadros.reordenar` | auth · admin.can:tarefas · admin.can:tarefas,edit | — |
| GET | `/admin/tarefas/quadros/{board}` | `admin.tarefas.quadros.show` | auth · admin.can:tarefas | `Admin/Tasks/Boards/Index` (tela única, com o quadro pedido expandido) |
| PATCH | `/admin/tarefas/quadros/{board}` | `admin.tarefas.quadros.update` | auth · admin.can:tarefas | — |
| DELETE | `/admin/tarefas/quadros/{board}` | `admin.tarefas.quadros.destroy` | auth · admin.can:tarefas | — |
| POST | `/admin/tarefas/quadros/{board}/favoritar` | `admin.tarefas.quadros.favoritar` | auth · admin.can:tarefas | — |
| DELETE | `/admin/tarefas/quadros/{board}/favoritar` | `admin.tarefas.quadros.desfavoritar` | auth · admin.can:tarefas | — |
| POST | `/admin/tarefas/quadros/{board}/labels` | `admin.tarefas.quadros.labels.store` | auth · admin.can:tarefas | — |
| POST | `/admin/tarefas/quadros/{board}/listas` | `admin.tarefas.quadros.listas.store` | auth · admin.can:tarefas | — |
| POST | `/admin/tarefas/quadros/{board}/membros` | `admin.tarefas.quadros.membros.store` | auth · admin.can:tarefas | — |
| DELETE | `/admin/tarefas/quadros/{board}/membros/{user}` | `admin.tarefas.quadros.membros.destroy` | auth · admin.can:tarefas | — |
| POST | `/admin/tarefas/quadros/{board}/partilhar-cartoes` | `admin.tarefas.quadros.partilhar-cartoes` | auth · admin.can:tarefas · admin.can:tarefas,edit | — |

#### `/admin/users`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/admin/users` | `admin.users.index` | auth · admin.can:equipe | `Admin/Users/Index` |
| POST | `/admin/users` | `admin.users.store` | auth · admin.can:equipe | — |
| GET | `/admin/users/create` | `admin.users.create` | auth · admin.can:equipe | `Admin/Users/Form` |
| PUT/PATCH | `/admin/users/{user}` | `admin.users.update` | auth · admin.can:equipe | — |
| DELETE | `/admin/users/{user}` | `admin.users.destroy` | auth · admin.can:equipe | — |
| GET | `/admin/users/{user}/edit` | `admin.users.edit` | auth · admin.can:equipe | `Admin/Users/Form` |
| POST | `/admin/users/{user}/resend-invitation` | `admin.users.resend-invitation` | auth · admin.can:equipe | — |

#### `/client/acompanhamento`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/client/acompanhamento` | `client.acompanhamento.index` | auth · can.module:acompanhamento | `Client/HiringFollowUp/Index` |
| POST | `/client/acompanhamento` | `client.acompanhamento.store` | auth · can.module:acompanhamento,create | — |
| POST | `/client/acompanhamento/reordenar` | `client.acompanhamento.reorder` | auth · can.module:acompanhamento,edit | — |
| PATCH | `/client/acompanhamento/{hiringProcess}` | `client.acompanhamento.update` | auth · can.module:acompanhamento,edit | — |
| DELETE | `/client/acompanhamento/{hiringProcess}` | `client.acompanhamento.destroy` | auth · can.module:acompanhamento,delete | — |
| POST | `/client/acompanhamento/{hiringProcess}/avancar` | `client.acompanhamento.advance` | auth · can.module:acompanhamento,edit | — |
| POST | `/client/acompanhamento/{hiringProcess}/observacoes` | `client.acompanhamento.comments.store` | auth · can.module:acompanhamento,edit | — |
| POST | `/client/acompanhamento/{hiringProcess}/recuar` | `client.acompanhamento.retreat` | auth · can.module:acompanhamento,edit | — |

#### `/client/action-plan-items`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| PATCH | `/client/action-plan-items/{item}` | `client.action-plan-items.update` | auth · can.module:planos_acao · survey.published | — |

#### `/client/avaliacoes`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/client/avaliacoes` | `client.avaliacoes.index` | auth · company_admin | `Client/Evaluations/Index` |
| POST | `/client/avaliacoes` | `client.avaliacoes.store` | auth · company_admin | — |
| GET | `/client/avaliacoes/criar` | `client.avaliacoes.create` | auth · company_admin | `Client/Evaluations/Create` |
| GET | `/client/avaliacoes/{evaluation}` | `client.avaliacoes.show` | auth · company_admin | `Client/Evaluations/Show` |
| POST | `/client/avaliacoes/{evaluation}/email` | `client.avaliacoes.email` | auth · company_admin | — |

#### `/client/avisos`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/client/avisos` | `client.notices.index` | auth | `Client/Notices/Index` |
| POST | `/client/avisos/excluir-todos` | `client.notices.destroy-all` | auth | — |
| POST | `/client/avisos/marcar-todos-lidos` | `client.notices.mark-all-read` | auth | — |
| GET | `/client/avisos/recentes` | `client.notices.recent` | auth | — |
| DELETE | `/client/avisos/{notice}` | `client.notices.destroy` | auth | — |
| GET | `/client/avisos/{notice}/abrir` | `client.notices.open` | auth | — |
| POST | `/client/avisos/{notice}/lido` | `client.notices.mark-read` | auth | — |

#### `/client/calendario-estrategico`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/client/calendario-estrategico` | `client.strategic-calendar.index` | auth · can.module:calendario_estrategico | `Client/StrategicCalendar/Index` |
| POST | `/client/calendario-estrategico` | `client.strategic-calendar.store` | auth · can.module:calendario_estrategico | — |
| GET | `/client/calendario-estrategico/anexos/{attachment}/download` | `client.strategic-calendar.attachment-download` | auth · can.module:calendario_estrategico | — |
| PATCH | `/client/calendario-estrategico/tarefas/{card}/conclusao` | `client.strategic-calendar.toggle-task-completion` | auth · can.module:calendario_estrategico | — |
| PUT | `/client/calendario-estrategico/{item}` | `client.strategic-calendar.update` | auth · can.module:calendario_estrategico | — |
| DELETE | `/client/calendario-estrategico/{item}` | `client.strategic-calendar.destroy` | auth · can.module:calendario_estrategico | — |
| PATCH | `/client/calendario-estrategico/{item}/conclusao` | `client.strategic-calendar.toggle-completion` | auth · can.module:calendario_estrategico | — |

#### `/client/complaints`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/client/complaints` | `client.complaints.index` | auth · can.module:denuncias | `Client/Complaints/Index` |
| GET | `/client/complaints/{complaint}` | `client.complaints.show` | auth · can.module:denuncias | `Client/Complaints/Show` |
| POST | `/client/complaints/{complaint}/messages` | `client.complaints.messages.store` | auth · can.module:denuncias | — |
| PATCH | `/client/complaints/{complaint}/status` | `client.complaints.status` | auth · can.module:denuncias | — |

#### `/client/dashboard`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/client/dashboard` | `client.dashboard` | auth | `Client/Dashboard` |
| GET | `/client/convide-sua-equipe/qr` | `client.team-invite.qr` | auth · company_admin | — (SVG) |
| POST | `/client/convide-sua-equipe/liberar` | `client.team-invite.release` | auth · company_admin | — |
| POST | `/client/convide-sua-equipe/desativar` | `client.team-invite.deactivate` | auth · company_admin | — |
| POST | `/client/convide-sua-equipe/regerar` | `client.team-invite.regenerate` | auth · company_admin | — |

#### `/client/departments`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/client/departments` | `client.departments.index` | auth · can.module:departamentos_cargos | `Client/Departments/Index` |
| POST | `/client/departments` | `client.departments.store` | auth · can.module:departamentos_cargos | — |
| GET | `/client/departments/create` | `client.departments.create` | auth · can.module:departamentos_cargos | redireciona à listagem |
| PUT/PATCH | `/client/departments/{department}` | `client.departments.update` | auth · can.module:departamentos_cargos | — |
| DELETE | `/client/departments/{department}` | `client.departments.destroy` | auth · can.module:departamentos_cargos | — |
| GET | `/client/departments/{department}/edit` | `client.departments.edit` | auth · can.module:departamentos_cargos | redireciona à listagem com `?editar={id}` |

#### `/client/desligamento`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/client/desligamento` | `client.desligamento.index` | auth · can.module:desligamento | `Client/Offboarding/Index` |
| POST | `/client/desligamento` | `client.desligamento.store` | auth · can.module:desligamento | — |
| GET | `/client/desligamento/create` | `client.desligamento.create` | auth · can.module:desligamento | `Client/Offboarding/Form` |
| GET | `/client/desligamento/{interview}` | `client.desligamento.show` | auth · can.module:desligamento | `Client/Offboarding/Show` |
| PUT | `/client/desligamento/{interview}` | `client.desligamento.update` | auth · can.module:desligamento | — |
| DELETE | `/client/desligamento/{interview}` | `client.desligamento.destroy` | auth · can.module:desligamento | — |
| GET | `/client/desligamento/{interview}/edit` | `client.desligamento.edit` | auth · can.module:desligamento | `Client/Offboarding/Form` |
| POST | `/client/desligamento/{interview}/link` | `client.desligamento.link.store` | auth · can.module:desligamento | — |
| DELETE | `/client/desligamento/{interview}/link` | `client.desligamento.link.destroy` | auth · can.module:desligamento | — |
| GET | `/client/desligamento/{interview}/pdf` | `client.desligamento.pdf` | auth · can.module:desligamento | — |

#### `/client/feedbacks`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/client/feedbacks` | `client.feedbacks.index` | auth · can.module:feedbacks | `Client/Feedbacks/Index` |
| GET | `/client/feedbacks/employees` | `client.feedbacks.employees.index` | auth · can.module:feedbacks | — |
| POST | `/client/feedbacks/employees` | `client.feedbacks.employees.store` | auth · can.module:feedbacks | — |
| GET | `/client/feedbacks/employees/create` | `client.feedbacks.employees.create` | auth · can.module:feedbacks | — |
| GET | `/client/feedbacks/employees/duplicados` | `client.feedbacks.employees.duplicates` | auth · can.module:feedbacks · quem administra cadastros | `Client/Feedbacks/Employees/Duplicates` |
| GET | `/client/feedbacks/employees/unir` | `client.feedbacks.employees.merge.preview` | auth · can.module:feedbacks · quem administra cadastros | `Client/Feedbacks/Employees/Merge` |
| POST | `/client/feedbacks/employees/unir` | `client.feedbacks.employees.merge` | auth · can.module:feedbacks · quem administra cadastros | — (exige `confirmed` e `counts`) |
| POST | `/client/feedbacks/employees/{employee}/evolucao` | `client.feedbacks.employees.evolution` | auth · can.module:feedbacks (criar) · trava do provedor e limite | — |
| GET | `/client/feedbacks/employees/{employee}` | `client.feedbacks.employees.show` | auth · can.module:feedbacks | `Client/Feedbacks/Employees/Show` (histórico e Evolução) |
| PUT/PATCH | `/client/feedbacks/employees/{employee}` | `client.feedbacks.employees.update` | auth · can.module:feedbacks | — |
| DELETE | `/client/feedbacks/employees/{employee}` | `client.feedbacks.employees.destroy` | auth · can.module:feedbacks | — |
| GET | `/client/feedbacks/employees/{employee}/edit` | `client.feedbacks.employees.edit` | auth · can.module:feedbacks | — |
| GET | `/client/feedbacks/sessions` | `client.feedbacks.sessions.index` | auth · can.module:feedbacks | `Client/Feedbacks/Sessions/Index` |
| POST | `/client/feedbacks/sessions` | `client.feedbacks.sessions.store` | auth · can.module:feedbacks | — |
| GET | `/client/feedbacks/sessions/create` | `client.feedbacks.sessions.create` | auth · can.module:feedbacks | `Client/Feedbacks/Sessions/Create` |
| GET | `/client/feedbacks/sessions/{session}` | `client.feedbacks.sessions.show` | auth · can.module:feedbacks | `Client/Feedbacks/Sessions/Show` |
| PATCH | `/client/feedbacks/sessions/{session}` | `client.feedbacks.sessions.update` | auth · can.module:feedbacks | — |
| DELETE | `/client/feedbacks/sessions/{session}` | `client.feedbacks.sessions.destroy` | auth · can.module:feedbacks (excluir) · administrador | — |
| POST | `/client/feedbacks/sessions/{session}/assinaturas` | `client.feedbacks.sessions.signatures` | auth · can.module:feedbacks | — |
| PATCH | `/client/feedbacks/sessions/{session}/reabrir` | `client.feedbacks.sessions.reopen` | auth · can.module:feedbacks (editar) | — |
| GET | `/client/feedbacks/sessions/{session}/versao` | `client.feedbacks.sessions.version.preview` | auth · can.module:feedbacks | JSON da prévia |
| PATCH | `/client/feedbacks/sessions/{session}/versao` | `client.feedbacks.sessions.version.update` | auth · can.module:feedbacks (editar) | — |
| GET | `/client/feedbacks/sessions/{session}/edit` | `client.feedbacks.sessions.edit` | auth · can.module:feedbacks | `Client/Feedbacks/Sessions/Edit` |
| GET | `/client/feedbacks/sessions/{session}/pdf` | `client.feedbacks.sessions.pdf` | auth · can.module:feedbacks | — |
| POST | `/client/feedbacks/sessions/{session}/gravacao` | `client.feedbacks.sessions.recording.store` | auth · can.module:feedbacks (criar) | — |
| GET | `/client/feedbacks/sessions/{session}/gravacao/original` | `client.feedbacks.sessions.recording.original` | auth · can.module:feedbacks · administrador | JSON do texto original |
| DELETE | `/client/feedbacks/sessions/{session}/gravacao` | `client.feedbacks.sessions.recording.destroy` | auth · can.module:feedbacks (excluir) | — |
| GET | `/client/feedbacks/sessions/{session}/gravacao/trechos` | `client.feedbacks.sessions.recording.samples` | auth · can.module:feedbacks (criar) | JSON (trechos por falante, sem cache) |
| POST | `/client/feedbacks/sessions/{session}/gravacao/falantes` | `client.feedbacks.sessions.recording.speakers` | auth · can.module:feedbacks (criar) | — |
| POST | `/client/feedbacks/sessions/{session}/gravacao/processar` | `client.feedbacks.sessions.recording.process` | auth · can.module:feedbacks (criar) · trava do provedor e limite | — |
| POST | `/client/feedbacks/sessions/{session}/gravacao/tentar-novamente` | `client.feedbacks.sessions.recording.retry` | idem | — |
| POST | `/client/feedbacks/sessions/{session}/gravacao/relatorio` | `client.feedbacks.sessions.recording.report` | idem | — |
| PUT | `/client/feedbacks/sessions/{session}/gravacao/transcricao-limpa` | `client.feedbacks.sessions.recording.clean` | auth · can.module:feedbacks (editar) | — |
| POST | `/client/feedbacks/sessions/{session}/gravacao/voltar` | `client.feedbacks.sessions.recording.rewind` | auth · can.module:feedbacks (criar; «Enviar» exige excluir) · sem assinatura nem processamento | — |
| GET · POST · PUT · DELETE | `/client/feedbacks/templates` (`/create`, `/{template}`, `/{template}/edit`) | `client.feedbacks.templates.{index,create,store,edit,update,destroy}` | auth · can.module:feedbacks · administrador | `Client/Feedbacks/Templates/Index` e `Form` |
| POST | `/client/feedbacks/templates/{template}/duplicar` | `client.feedbacks.templates.duplicate` | auth · can.module:feedbacks · administrador | — |
| PATCH | `/client/feedbacks/templates/{template}/arquivar` | `client.feedbacks.templates.archive` | auth · can.module:feedbacks · administrador (universal: 404) | — |
| PATCH | `/client/feedbacks/templates/{template}/reativar` | `client.feedbacks.templates.unarchive` | auth · can.module:feedbacks · administrador (universal: 404) | — |
| GET | `/client/feedbacks/templates/{template}/exclusao` | `client.feedbacks.templates.deletion` | auth · can.module:feedbacks · administrador | JSON da situação (uso e bloqueio) |

#### `/client/ferias`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/client/ferias` | `client.ferias.index` | auth · company_admin · can.module:ferias | `Client/Leaves/Index` |
| POST | `/client/ferias` | `client.ferias.store` | auth · company_admin · can.module:ferias | — |
| GET | `/client/ferias/create` | `client.ferias.create` | auth · company_admin · can.module:ferias | `Client/Leaves/Form` |
| PUT | `/client/ferias/{leave}` | `client.ferias.update` | auth · company_admin · can.module:ferias | — |
| DELETE | `/client/ferias/{leave}` | `client.ferias.destroy` | auth · company_admin · can.module:ferias | — |
| GET | `/client/ferias/{leave}/edit` | `client.ferias.edit` | auth · company_admin · can.module:ferias | `Client/Leaves/Form` |

#### `/client/import`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| POST | `/client/import/departments` | `client.import.departments` | auth · can.module:departamentos_cargos | — |

#### `/client/mapa-proposito`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/client/mapa-proposito` | `client.mapa-proposito.index` | auth · can.module:pesquisas | — |
| POST | `/client/mapa-proposito/analisar` | `client.mapa-proposito.analyze` | auth · can.module:pesquisas,edit | — |
| GET | `/client/mapa-proposito/resultados` | `client.mapa-proposito.dashboard` | auth · can.module:pesquisas | — |

#### `/client/noticias`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/client/noticias` | `client.news.feed` | auth | — |

#### `/client/positions`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/client/positions` | `client.positions.index` | auth · can.module:departamentos_cargos | `Client/Positions/Index` |
| POST | `/client/positions` | `client.positions.store` | auth · can.module:departamentos_cargos | — |
| GET | `/client/positions/create` | `client.positions.create` | auth · can.module:departamentos_cargos | redireciona à listagem |
| PUT/PATCH | `/client/positions/{position}` | `client.positions.update` | auth · can.module:departamentos_cargos | — |
| DELETE | `/client/positions/{position}` | `client.positions.destroy` | auth · can.module:departamentos_cargos | — |
| GET | `/client/positions/{position}/edit` | `client.positions.edit` | auth · can.module:departamentos_cargos | redireciona à listagem com `?editar={id}` |

#### `/client/rhid`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| POST | `/client/rhid/api/afd/export` | `client.rhid.api.afd.export` | auth · can.module:rhid | — |
| GET | `/client/rhid/api/alert-types` | `client.rhid.api.alert-types` | auth · can.module:rhid | — |
| GET | `/client/rhid/api/departments` | `client.rhid.api.departments.index` | auth · can.module:rhid | — |
| GET | `/client/rhid/api/devices` | `client.rhid.api.devices.index` | auth · can.module:rhid | — |
| POST | `/client/rhid/api/devices` | `client.rhid.api.devices.store` | auth · can.module:rhid | — |
| PUT | `/client/rhid/api/devices` | `client.rhid.api.devices.update` | auth · can.module:rhid | — |
| GET | `/client/rhid/api/devices/{id}` | `client.rhid.api.devices.show` | auth · can.module:rhid | — |
| DELETE | `/client/rhid/api/devices/{id}` | `client.rhid.api.devices.destroy` | auth · can.module:rhid | — |
| POST | `/client/rhid/api/devices/{id}/id-cloud` | `client.rhid.api.devices.id-cloud` | auth · can.module:rhid | — |
| POST | `/client/rhid/api/espelhos/batch` | `client.rhid.api.espelhos.batch.start` | auth · can.module:rhid | — |
| GET | `/client/rhid/api/espelhos/batch/{batch}` | `client.rhid.api.espelhos.batch.show` | auth · can.module:rhid | — |
| GET | `/client/rhid/api/espelhos/imports` | `client.rhid.api.espelhos.imports.index` | auth · can.module:rhid | — |
| GET | `/client/rhid/api/espelhos/imports/{import}` | `client.rhid.api.espelhos.imports.show` | auth · can.module:rhid | — |
| GET | `/client/rhid/api/espelhos/imports/{import}/file` | `client.rhid.api.espelhos.imports.file` | auth · can.module:rhid | — |
| POST | `/client/rhid/api/espelhos/imports/{import}/parse-sync` | `client.rhid.api.espelhos.imports.parse-sync` | auth · can.module:rhid | — |
| POST | `/client/rhid/api/espelhos/imports/{import}/reparse` | `client.rhid.api.espelhos.imports.reparse` | auth · can.module:rhid | — |
| GET | `/client/rhid/api/espelhos/monthly-compliance` | `client.rhid.api.espelhos.monthly-compliance` | auth · can.module:rhid | — |
| GET | `/client/rhid/api/espelhos/monthly-compliance/detail` | `client.rhid.api.espelhos.monthly-compliance.detail` | auth · can.module:rhid | — |
| GET | `/client/rhid/api/espelhos/schedule-adherence` | `client.rhid.api.espelhos.schedule-adherence` | auth · can.module:rhid | — |
| GET | `/client/rhid/api/espelhos/schedule-adherence/marks` | `client.rhid.api.espelhos.schedule-adherence.marks` | auth · can.module:rhid | — |
| POST | `/client/rhid/api/espelhos/store` | `client.rhid.api.espelhos.store` | auth · can.module:rhid | — |
| GET | `/client/rhid/api/justification-types` | `client.rhid.api.justification-types` | auth · can.module:rhid | — |
| POST | `/client/rhid/api/justifications` | `client.rhid.api.justifications.store` | auth · can.module:rhid | — |
| POST | `/client/rhid/api/justifications/list` | `client.rhid.api.justifications.list` | auth · can.module:rhid | — |
| POST | `/client/rhid/api/justifications/mass` | `client.rhid.api.justifications.mass` | auth · can.module:rhid | — |
| DELETE | `/client/rhid/api/justifications/{id}` | `client.rhid.api.justifications.destroy` | auth · can.module:rhid | — |
| GET | `/client/rhid/api/last-punches` | `client.rhid.api.last-punches` | auth · can.module:rhid | — |
| GET | `/client/rhid/api/people` | `client.rhid.api.people.index` | auth · can.module:rhid | — |
| POST | `/client/rhid/api/people/schedule-preferences/batch` | `client.rhid.api.people.schedule-preferences.batch` | auth · can.module:rhid | — |
| GET | `/client/rhid/api/people/{id}` | `client.rhid.api.people.show` | auth · can.module:rhid | — |
| PUT | `/client/rhid/api/people/{id}/schedule-preference` | `client.rhid.api.people.schedule-preference.update` | auth · can.module:rhid | — |
| GET | `/client/rhid/api/person-bank-hours` | `client.rhid.api.person-bank-hours` | auth · can.module:rhid | — |
| GET | `/client/rhid/api/person-bank-hours/all` | `client.rhid.api.person-bank-hours.all` | auth · can.module:rhid | — |
| GET | `/client/rhid/api/person-roles` | `client.rhid.api.person-roles.index` | auth · can.module:rhid | — |
| POST | `/client/rhid/api/person-shift/mass` | `client.rhid.api.person-shift.mass` | auth · can.module:rhid | — |
| GET | `/client/rhid/api/punch-schedule-settings` | `client.rhid.api.punch-schedule-settings.show` | auth · can.module:rhid | — |
| PUT | `/client/rhid/api/punch-schedule-settings` | `client.rhid.api.punch-schedule-settings.update` | auth · can.module:rhid | — |
| GET | `/client/rhid/api/reports/download` | `client.rhid.api.reports.download` | auth · can.module:rhid | — |
| POST | `/client/rhid/api/reports/start` | `client.rhid.api.reports.start` | auth · can.module:rhid | — |
| GET | `/client/rhid/api/reports/status` | `client.rhid.api.reports.status` | auth · can.module:rhid | — |
| POST | `/client/rhid/api/sync/force-all` | `client.rhid.api.sync.force-all` | auth · can.module:rhid | — |
| GET | `/client/rhid/collaborators/{person}` | `client.rhid.collaborators.show` | auth · can.module:rhid | `Client/Rhid/CollaboratorShow` |
| GET | `/client/rhid/compliance` | `client.rhid.compliance.index` | auth · can.module:rhid | `Client/Rhid/Compliance` |
| GET | `/client/rhid/settings` | `client.rhid.settings.edit` | auth · can.module:rhid | `Client/Rhid/Settings` |
| PUT | `/client/rhid/settings` | `client.rhid.settings.update` | auth · can.module:rhid | — |
| POST | `/client/rhid/settings/test` | `client.rhid.settings.test` | auth · can.module:rhid | — |

#### `/client/sugestoes`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/client/sugestoes` | `client.suggestions.index` | auth · can.module:sugestoes | `Client/Suggestions/Index` |
| GET | `/client/sugestoes/{suggestion}` | `client.suggestions.show` | auth · can.module:sugestoes | `Client/Suggestions/Show` |
| PATCH | `/client/sugestoes/{suggestion}/status` | `client.suggestions.status` | auth · can.module:sugestoes | — |

#### `/client/surveys`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/client/surveys` | `client.surveys.index` | auth · can.module:pesquisas | `Client/Surveys/Index` |
| POST | `/client/surveys` | `client.surveys.store` | auth · can.module:pesquisas | — |
| GET | `/client/surveys/create` | `client.surveys.create` | auth · can.module:pesquisas | `Client/Surveys/Create` |
| GET | `/client/surveys/{survey}` | `client.surveys.show` | auth · can.module:pesquisas | `Client/Surveys/Show` |
| PUT/PATCH | `/client/surveys/{survey}` | `client.surveys.update` | auth · can.module:pesquisas | — |
| GET | `/client/surveys/{survey}/action-plan` | — | auth | — |
| GET | `/client/surveys/{survey}/action-plan/technical-opinion-file` | `client.surveys.action-plan.technical-opinion-file` | auth · can.module:planos_acao · survey.published | — |
| POST | `/client/surveys/{survey}/ai-analysis` | `client.surveys.ai-analysis` | auth · can.module:pesquisas,edit · survey.published | — |
| POST | `/client/surveys/{survey}/audiencias` | `client.surveys.audiences.store` | auth · can.module:pesquisas,edit | — |
| PATCH | `/client/surveys/{survey}/audiencias/{link}` | `client.surveys.audiences.update` | auth · can.module:pesquisas,edit | — |
| GET | `/client/surveys/{survey}/audiencias/{link}/qr` | `client.surveys.audiences.qr` | auth · can.module:pesquisas | — |
| GET | `/client/surveys/{survey}/questionario` | `client.surveys.questionnaire` | auth · can.module:pesquisas · company_admin | PDF |
| GET | `/client/surveys/{survey}/documentos` | `client.surveys.documents.index` | auth · can.module:relatorios · survey.published | — (redireciona para o Parecer da campanha) |
| POST | `/client/surveys/{survey}/documentos/ciencia` | `client.surveys.documents.acknowledge` | auth · can.module:relatorios,validate · survey.published | — |
| POST | `/client/surveys/{survey}/documentos/integracao-pgr` | `client.surveys.documents.pgr-integration` | auth · can.module:relatorios,validate · survey.published | — |
| GET | `/client/surveys/{survey}/documentos/{type}/download` | `client.surveys.psychosocial-documents.download` | auth · can.module:relatorios · survey.published | — |
| GET | `/client/surveys/{survey}/edit` | `client.surveys.edit` | auth · can.module:pesquisas | `Client/Surveys/Edit` |
| GET | `/client/surveys/{survey}/export/csv` | `client.surveys.export.csv` | auth · can.module:relatorios · survey.published | — |
| GET | `/client/surveys/{survey}/export/json` | `client.surveys.export.json` | auth · can.module:relatorios · survey.published | — |
| GET | `/client/surveys/{survey}/painel-psicossocial` | — | auth | — |
| GET | `/client/surveys/{survey}/painel-psicossocial/export/csv` | `client.surveys.psychosocial-dashboard.export.csv` | auth · can.module:relatorios · survey.published | — |
| GET | `/client/surveys/{survey}/painel-psicossocial/export/json` | `client.surveys.psychosocial-dashboard.export.json` | auth · can.module:relatorios · survey.published | — |
| GET | `/client/surveys/{survey}/painel-psicossocial/export/perguntas` | `client.surveys.psychosocial-dashboard.export.items` | auth · can.module:relatorios · survey.published | — |
| GET | `/client/surveys/{survey}/painel-psicossocial/imprimir` | `client.surveys.psychosocial-dashboard.print` | auth · can.module:relatorios · survey.published | — |
| GET | `/client/surveys/{survey}/plano-de-acao` | — | auth | — |
| POST | `/client/surveys/{survey}/plano-de-acao/orcamento` | `client.surveys.action-plan.quote` | auth · can.module:planos_acao,edit · survey.published | — |
| POST | `/client/surveys/{survey}/plano-de-acao/{measure}/ajustar` | `client.surveys.measures.adjust` | auth · can.module:planos_acao,edit · survey.published | — |
| POST | `/client/surveys/{survey}/plano-de-acao/{measure}/concluir` | `client.surveys.measures.complete` | auth · can.module:planos_acao,edit · survey.published | — |
| POST | `/client/surveys/{survey}/plano-de-acao/{measure}/confirmar` | `client.surveys.measures.confirm` | auth · can.module:planos_acao,edit · survey.published | — |
| POST | `/client/surveys/{survey}/plano-de-acao/{measure}/eficacia` | `client.surveys.measures.effectiveness` | auth · can.module:planos_acao,edit · survey.published | — |
| POST | `/client/surveys/{survey}/plano-de-acao/{measure}/evidencias` | `client.surveys.measures.evidences.store` | auth · can.module:planos_acao,edit · survey.published | — |
| GET | `/client/surveys/{survey}/plano-de-acao/{measure}/evidencias/{evidence}` | `client.surveys.measures.evidences.download` | auth · can.module:planos_acao · survey.published | — |
| POST | `/client/surveys/{survey}/plano-de-acao/{measure}/iniciar` | `client.surveys.measures.start` | auth · can.module:planos_acao,edit · survey.published | — |
| POST | `/client/surveys/{survey}/plano-de-acao/{measure}/replanejar` | `client.surveys.measures.replan` | auth · can.module:planos_acao,edit · survey.published | — |
| POST | `/client/surveys/{survey}/recalculate` | `client.surveys.recalculate` | auth · can.module:pesquisas,edit | — |
| GET | `/client/surveys/{survey}/reports/action-plan` | `client.surveys.reports.action-plan` | auth · can.module:relatorios · survey.published | — |
| GET | `/client/surveys/{survey}/reports/executive` | `client.surveys.reports.executive` | auth · can.module:relatorios · survey.published | — |
| GET | `/client/surveys/{survey}/reports/referral` | `client.surveys.reports.referral` | auth · can.module:relatorios · survey.published | — |
| GET | `/client/surveys/{survey}/reports/technical` | `client.surveys.reports.technical` | auth · can.module:relatorios · survey.published | — |
| GET | `/client/surveys/{survey}/results` | — | auth | — |
| GET | `/client/surveys/{survey}/resumo-executivo/download` | `client.surveys.executive-brief.download` | auth · can.module:relatorios · survey.published | — |
| GET | `/client/surveys/{survey}/solucoes` | `client.surveys.solutions` | auth · can.module:pesquisas · survey.published | — (redireciona para `/nr1/plano-de-acao#servicos-contrataveis`) |
| POST | `/client/surveys/{survey}/solucoes/{match}/conversa` | `client.surveys.solutions.request` | auth · can.module:pesquisas,edit · survey.published | — |
| POST | `/client/surveys/{survey}/treinamentos/{modality}/{audience}/proposta` | `client.surveys.trainings.request` | auth · can.module:pesquisas,edit | — |

#### `/client/tarefas`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/client/tarefas` | `client.tarefas.index` | auth · can.module:tarefas | `Client/Tasks/Index` (todos os quadros visíveis; recarga parcial `boardPayloads` com o cabeçalho `X-Task-Boards`) |
| DELETE | `/client/tarefas/anexos/{attachment}` | `client.tarefas.anexos.destroy` | auth · can.module:tarefas | — |
| PATCH | `/client/tarefas/cards/{card}` | `client.tarefas.cards.update` | auth · can.module:tarefas | — |
| POST | `/client/tarefas/cards/{card}/anexos` | `client.tarefas.cards.anexos.store` | auth · can.module:tarefas | — |
| POST | `/client/tarefas/cards/{card}/comentarios` | `client.tarefas.cards.comentarios.store` | auth · can.module:tarefas | — |
| POST | `/client/tarefas/cards/{card}/mover` | `client.tarefas.cards.move` | auth · can.module:tarefas | — |
| PATCH | `/client/tarefas/checklist-itens/{item}` | `client.tarefas.checklist-itens.update` | auth · can.module:tarefas | — |
| POST | `/client/tarefas/checklists/{checklist}/itens` | `client.tarefas.checklists.itens.store` | auth · can.module:tarefas | — |
| GET | `/client/tarefas/{board}` | `client.tarefas.show` | auth · can.module:tarefas | `Client/Tasks/Index` (tela única, com o quadro pedido expandido) |
| POST | `/client/tarefas/{board}/favoritar` | `client.tarefas.favoritar` | auth · can.module:tarefas | — |
| DELETE | `/client/tarefas/{board}/favoritar` | `client.tarefas.desfavoritar` | auth · can.module:tarefas | — |

#### `/client/usuarios`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/client/usuarios` | `client.usuarios.index` | auth · company_admin · can.module:usuarios | `Client/Users/Index` |
| POST | `/client/usuarios` | `client.usuarios.store` | auth · company_admin · can.module:usuarios | — |
| GET | `/client/usuarios/create` | `client.usuarios.create` | auth · company_admin · can.module:usuarios | `Client/Users/Form` |
| PUT/PATCH | `/client/usuarios/{user}` | `client.usuarios.update` | auth · company_admin · can.module:usuarios | — |
| DELETE | `/client/usuarios/{user}` | `client.usuarios.destroy` | auth · company_admin · can.module:usuarios | — |
| GET | `/client/usuarios/{user}/edit` | `client.usuarios.edit` | auth · company_admin · can.module:usuarios | `Client/Users/Form` |

#### `/client/voz-do-time`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/client/voz-do-time` | `client.voz-do-time.index` | auth | `Client/TeamVoice/Index` |

#### `/nr1`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/nr1` | `nr1.index` | auth | — |
| GET | `/nr1/campanha` | `nr1.campanha` | auth | `Nr1/Section` |
| GET | `/nr1/documentos` | `nr1.documentos` | auth | — (redireciona para `/nr1/parecer`, mantendo `empresa`/`campanha`) |
| GET | `/nr1/empresas` | `nr1.empresas` | auth (perfil Talents, `companies:view`) | `Nr1/Companies` |
| GET | `/nr1/jornada/{token}/{section?}` | `nr1.jornada` | — | `Survey/Closed`, `Nr1/Section` |
| GET | `/nr1/oportunidades` | `nr1.oportunidades` | auth | `Nr1/Section` |
| GET | `/nr1/parecer` | `nr1.parecer` | auth | `Nr1/Section` |
| GET | `/nr1/plano-de-acao` | `nr1.plano-de-acao` | auth | `Nr1/Section` |
| GET | `/nr1/previa-cliente/{section}` | `nr1.preview` | auth (perfil Talents, `companies:view`; `empresa` e `campanha` obrigatórios; seções `visao-geral`, `resultados`, `parecer`, `plano-de-acao`) | — (JSON da prévia «Ver como o cliente», somente leitura) |
| GET | `/nr1/resultados` | `nr1.resultados` | auth | `Nr1/Section` |
| GET | `/nr1/solucoes` | `nr1.solucoes` | auth | — (Talents: `/nr1/visao-geral#solucoes-talents`; demais: `/nr1/plano-de-acao#servicos-contrataveis`; mantém `empresa`/`campanha`) |
| GET | `/nr1/visao-geral` | `nr1.visao-geral` | auth | `Nr1/Section` |

#### `/`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/` | `landing.home` | tenant.landing | — (view Blade `landing.home`) |

#### `/avaliacao`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/avaliacao/{token}` | `client-evaluation.public` | — | `ClientEvaluation/Unavailable`, `ClientEvaluation/Take` |
| POST | `/avaliacao/{token}` | `client-evaluation.public.submit` | — | — |
| GET | `/avaliacao/{token}/obrigado` | `client-evaluation.public.thanks` | — | `ClientEvaluation/ThankYou` |

#### `/boas-vindas`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| POST | `/boas-vindas` | `welcome.store` | auth · admin do `/admin` ou company_admin | — |

#### `/colaboradores`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/colaboradores/{token}` | `perception.employee.show` | — | `Perception/Employee` |
| POST | `/colaboradores/{token}` | `perception.employee.store` | throttle:public-perception-store | — |
| GET | `/colaboradores/{token}/obrigado` | `perception.employee.thanks` | — | redireciona a `/colaboradores/{token}` (endereço antigo) |

#### `/confirm-password`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/confirm-password` | `password.confirm` | auth | `Auth/ConfirmPassword` |
| POST | `/confirm-password` | — | auth | — |

#### `/contato`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/contato` | `landing.contato` | — | — |

#### `/contratacao-de-talentos`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/contratacao-de-talentos` | `landing.contratacao` | — | — |

#### `/dashboard`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/dashboard` | `dashboard` | auth | — |

#### `/denuncia`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/denuncia/{token}` | `denuncia.create` | — | `Complaint/Submit` |
| POST | `/denuncia/{token}` | `denuncia.store` | — | — |
| GET | `/denuncia/{token}/acompanhar` | `denuncia.track` | — | `Complaint/Track` |
| POST | `/denuncia/{token}/acompanhar` | `denuncia.track.lookup` | — | — |
| GET | `/denuncia/{token}/obrigado/{protocol}` | `denuncia.thanks` | — | `Complaint/Thanks` |
| GET | `/denuncia/{token}/p/{protocol}` | `denuncia.protocol` | — | `Complaint/ReporterView` |
| POST | `/denuncia/{token}/p/{protocol}/mensagem` | `denuncia.reporter.message` | — | — |

#### `/desligamento`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/desligamento/responder/{token}` | `desligamento.public.show` | — | `Offboarding/Public/Closed`, `Offboarding/Public/Take` |
| POST | `/desligamento/responder/{token}` | `desligamento.public.submit` | — | — |
| GET | `/desligamento/responder/{token}/obrigado` | `desligamento.public.thanks` | — | `Offboarding/Public/ThankYou` |

#### `/diagnostico-comportamental`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/diagnostico-comportamental` | `landing.diagnostico` | — | — |

#### `/direcionamento-estrategico`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/direcionamento-estrategico` | `landing.direcionamento` | — | — |

#### `/email`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| POST | `/email/verification-notification` | `verification.send` | auth | — |

#### `/entrar`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/entrar/{slug}` | `portal.login` | — | `Auth/Login` |
| POST | `/entrar/{slug}` | `portal.login.store` | — | — |

#### `/feedback`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/feedback/assinar/{token}` | `feedback.sign.show` | — | `Feedback/Sign` |
| POST | `/feedback/assinar/{token}` | `feedback.sign.store` | — | — (convite cancelado: volta à página com aviso) |

#### `/forgot-password`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/forgot-password` | `password.request` | — | `Auth/ForgotPassword` |
| POST | `/forgot-password` | `password.email` | — | — |

#### `/interesse`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| POST | `/interesse` | `landing.interest` | — | — |

#### `/login`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/login` | `login` | — | `Auth/Login` |
| POST | `/login` | — | — | — |

#### `/logout`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| POST | `/logout` | `logout` | auth | — |

#### `/mapa-proposito`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/mapa-proposito/{token}` | `purpose-map.public` | — | `PurposeMap/Closed`, `PurposeMap/Take` |
| POST | `/mapa-proposito/{token}` | `purpose-map.public.submit` | — | — |
| GET | `/mapa-proposito/{token}/obrigado` | `purpose-map.public.thanks` | — | `PurposeMap/ThankYou` |

#### `/nossos-clientes`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/nossos-clientes` | `landing.clientes` | — | — |

#### `/nr-1`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/nr-1` | `landing.nr1` | — | — |

#### `/para-empresas`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/para-empresas` | `landing.empresas` | — | — |

#### `/para-pessoas`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/para-pessoas` | `landing.pessoas` | — | — |

#### `/password`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| PUT | `/password` | `password.update` | auth | — |

#### `/pesquisa`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/pesquisa/{token}` | `survey.public` | — | `Survey/Closed`, `Survey/Take` |
| POST | `/pesquisa/{token}` | `survey.public.submit` | — | — |
| GET | `/pesquisa/{token}/obrigado` | `survey.public.thanks` | — | `Survey/ThankYou` |
| GET | `/pesquisa/{token}/treinamento/{training}/arquivo` | `survey.public.training-material` | — | — |
| GET | `/pesquisa/{token}/video/{video}` | `survey.public.orientation-video` | — | stream inline do vídeo exigido pela campanha |

#### `/politica-de-privacidade`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/politica-de-privacidade` | `landing.privacidade` | — | `PoliticaPrivacidade` |

#### `/pos-contratacao`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/pos-contratacao/{token}` | `hiring-followup.public` | throttle:public-token-page | `HiringFollowup/Take`, `HiringFollowup/Unavailable` |
| POST | `/pos-contratacao/{token}` | `hiring-followup.public.submit` | throttle:public-hiring-followup-submit | — |
| GET | `/pos-contratacao/{token}/obrigado` | `hiring-followup.public.thanks` | throttle:public-token-page | `HiringFollowup/ThankYou` |

#### `/profile`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/profile` | `profile.edit` | auth | `Profile/Edit` |
| PATCH | `/profile` | `profile.update` | auth | — |
| DELETE | `/profile` | `profile.destroy` | auth | — |

#### `/reset-password`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| POST | `/reset-password` | `password.store` | — | — |
| GET | `/reset-password/{token}` | `password.reset` | — | `Auth/ResetPassword` |

#### `/satisfacao`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/satisfacao/{token}` | `methodology.public` | — | `Survey/Closed`, `Methodology/SurveyTake` |
| POST | `/satisfacao/{token}` | `methodology.public.submit` | — | — |
| GET | `/satisfacao/{token}/obrigado` | `methodology.public.thanks` | — | `Methodology/SurveyThankYou` |

#### `/sitemap.xml`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/sitemap.xml` | `landing.sitemap` | — | — |

#### `/sobre`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/sobre` | `landing.sobre` | — | — |

#### `/sugestoes`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/sugestoes/{token}` | `sugestao.create` | — | `Suggestion/Submit` |
| POST | `/sugestoes/{token}` | `sugestao.store` | — | — |
| GET | `/sugestoes/{token}/obrigado` | `sugestao.thanks` | — | `Suggestion/Thanks` |

#### `/verify-email`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/verify-email` | `verification.notice` | auth | — |
| GET | `/verify-email/{id}/{hash}` | `verification.verify` | auth | — |

#### `/workspaces`

| Método | URI | Nome | Proteção | Tela |
|--------|-----|------|----------|------|
| GET | `/workspaces/selecionar` | `workspaces.select` | auth | `Auth/SelectWorkspace` |
| POST | `/workspaces/selecionar` | `workspaces.select.store` | auth | — |

---

## Apêndice B — Dicionário de dados (tabelas e colunas)

Gerado a partir das migrations (`database/migrations`, 181 arquivos), aplicando criações, alterações, renomeações e remoções de colunas. Tipos, índices e chaves estrangeiras ficam nas migrations. Colunas criptografadas: segredos de IA, SMTP, Sólides, RHID e ZapSign, conteúdo de denúncias e sugestões.

**Inquilino (banco único, 2.7):** toda tabela com modelo, exceto `modules` e `survey_method_versions`, tem também a coluna `tenant_key` (`talents` | `passeg`, padrão `talents`, com índice), omitida nas listas abaixo; a lista completa está em `App\Tenancy\TenantTables`. Nas configurações de uma linha (`ai_settings`, `mail_settings`, `solides_settings`, `commercial_settings`, `admin_dashboard_settings`, `tenant_brand_settings`) o `tenant_key` é único. Unicidades por inquilino: `users.email`, `companies.portal_slug`, `plans.slug`, `daily_quotes.number`, `talent_candidates.solides_id`, `commercial_proposals.code`, `commercial_sales.code`, `commercial_contracts.code`, `commercial_products.slug`, `commercial_contract_templates.name`, `finance_payment_methods.slug`, `task_process_templates.slug`, `nr1_service_matches.factor_label`, `psychosocial_review_rounds.protocol`.

#### Identidade e acesso

| Tabela | Colunas |
|--------|---------|
| `users` | `id`, `name`, `email`, `email_verified_at`, `password`, `remember_token`, `role`, `company_id`, `is_active`, `is_commercial`, `is_owner`, `password_set_at`, `invitation_sent_at` (último convite aceito pelo servidor de e-mail), `provisioned_from_user_id` (no inquilino: usuário da Talents cujo Acesso o criou; sem chave estrangeira; único por inquilino), `commission_percent`, `created_at/updated_at` |
| `password_reset_tokens` | `tenant_key`, `email` (chave: `tenant_key` + `email`), `token`, `created_at` |
| `tenant_access_audit_logs` | `id`, `target_tenant`, `action` (`provisioned`/`updated`/`deactivated`/`reactivated`/`failed`; `owner_changed`/`invitation_resent` só no histórico), `company_id`, `source_user_id` (usuário da Talents, sem chave estrangeira), `target_user_id` (usuário do inquilino; nulo em `failed`), `actor_user_id`, `details` (JSON), `created_at` |
| `tenant_cross_actions` | `id`, `tenant_key` (inquilino dos dados), `actor_tenant_key`, `actor_user_id`, `actor_name`, `actor_email` (autor da Talents em texto, sem FK), `method`, `route_name`, `path`, `status`, `created_at` | Auditoria das ações de escrita da equipe da Talents sobre dados da PASSEG (`RecordTenantContext`, PRD 2.7) |
| `sessions` | `id`, `user_id`, `ip_address`, `user_agent`, `payload`, `last_activity` |
| `user_permissions` | `id`, `module`, `action`, `user_workspace_id`, `created_at/updated_at` |
| `user_workspaces` | `id`, `user_id`, `workspace_type`, `company_id`, `role`, `is_owner`, `is_active`, `approver_organization_id` (obsoleta desde 04/12/2026), `created_at/updated_at` |
| `admin_user_permissions` | `id`, `user_workspace_id`, `module`, `action`, `created_at/updated_at` |
| `approver_organizations` | `id`, `name`, `is_active`, `created_at/updated_at` |
| `user_mfa_credentials` | sem uso desde 17/12/2026 (3.5): `id`, `user_id`, `secret`, `confirmed_at`, `last_used_timestamp`, `created_at/updated_at` |
| `user_mfa_recovery_codes` | sem uso desde 17/12/2026: `id`, `user_id`, `code_hash`, `used_at`, `created_at` |
| `mfa_audit_events` | sem uso desde 17/12/2026: `id`, `actor_id`, `target_id`, `action`, `ip`, `created_at` |

#### Infraestrutura Laravel

| Tabela | Colunas |
|--------|---------|
| `cache` | `key`, `value`, `expiration` |
| `cache_locks` | `key`, `owner`, `expiration` |
| `jobs` | `id`, `queue`, `payload`, `attempts`, `reserved_at`, `available_at`, `created_at` |
| `job_batches` | `id`, `name`, `total_jobs`, `pending_jobs`, `failed_jobs`, `failed_job_ids`, `options`, `cancelled_at`, `created_at`, `finished_at` |
| `failed_jobs` | `id`, `uuid`, `connection`, `queue`, `payload`, `exception`, `failed_at` |

#### Empresas, planos e cadastro

| Tabela | Colunas |
|--------|---------|
| `companies` | `id`, `name`, `legal_name`, `cnpj`, `segment`, `employee_count_estimate`, `is_active`, `tax_regime`, `address_street`, `address_neighborhood`, `address_city`, `address_state`, `address_zip`, `contact_email`, `complaints_public_token`, `rhid_base_url`, `rhid_email`, `rhid_password`, `rhid_domain`, `strategic_calendar_access`, `tasks_access`, `rhid_access`, `denuncias_access`, `activity_branch`, `collective_bargaining_month`, `feedbacks_access`, `feedback_ai_monthly_limit_cents` (limite mensal de IA de Feedbacks; nulo = padrão), `ferias_access`, `desligamento_access`, `acompanhamento_access`, `nr1_access`, `sugestoes_access`, `metodologia_access`, `module_access_backup`, `instagram`, `logo_path`, `logo_disk`, `portal_slug`, `portal_enabled`, `brand_name`, `brand_primary_color`, `brand_secondary_color` (campos `brand_*` e `logo_path` sem leitura: marca por cliente desativada, 2.5), `created_at/updated_at` |
| `modules` | `id`, `key`, `name`, `description`, `created_at/updated_at` |
| `plans` | `id`, `name`, `slug`, `price_monthly_cents`, `max_employees`, `max_surveys_per_year`, `is_active`, `strategic_calendar_view_period`, `created_at/updated_at` |
| `module_plan` | `id`, `plan_id`, `module_id`, `created_at/updated_at` |
| `subscriptions` | `id`, `company_id`, `plan_id`, `starts_at`, `ends_at`, `status`, `created_at/updated_at` |
| `departments` | `id`, `company_id`, `name`, `created_at/updated_at` |
| `positions` | `id`, `company_id`, `name`, `created_at/updated_at` |
| `company_rhid_schedule_settings` | `id`, `company_id`, `settings`, `created_at/updated_at` |
| `landing_interest_submissions` | `id`, `name`, `email`, `company`, `message`, `mail_sent_at`, `mail_error`, `phone`, `source`, `created_by`, `admin_notes`, `is_qualified`, `assigned_to`, `converted_company_id`, `converted_at`, `created_at/updated_at` |
| `company_employees` | `id`, `company_id`, `name`, `email`, `phone`, `department_id`, `position_id`, `leader_user_id`, `is_active`, `notes`, `birth_date`, `emergency_contact_name`, `emergency_contact_relationship`, `emergency_contact_phone`, `admission_date`, `work_schedule`, `cpf`, `rg`, `address_zip`, `address_street`, `address_number`, `address_complement`, `address_neighborhood`, `address_city`, `address_state`, `merged_into_employee_id` (cadastro que ficou, quando unido), `merged_at`, `merged_by_user_id`, `talent_candidate_id` (nulo, nullOnDelete; candidato de Contratação), `created_at/updated_at` |
| `company_internal_regulations` | `id`, `company_id`, `title`, `body_html`, `is_published`, `updated_by`, `file_path`, `file_name`, `created_at/updated_at` |
| `company_monthly_highlights` | `id`, `company_id`, `company_employee_id`, `person_name`, `category`, `year`, `month`, `photo_path`, `photo_disk`, `description`, `is_published`, `created_by`, `updated_by`, `created_at/updated_at` |
| `business_diagnostics` | `id`, `company_id`, `created_by`, `company_name`, `cnpj`, `segment`, `employee_count`, `responsible_name`, `email`, `phone`, `company_history`, `biggest_challenge`, `hr_maturity`, `created_at/updated_at` |
| `client_evaluations` | `id`, `company_id`, `created_by`, `cycle_year`, `cycle_quarter`, `public_token`, `status`, `respondent_name`, `respondent_email`, `respondent_phone`, `expires_at`, `sent_at`, `nps_score`, `service_score`, `delivery_score`, `communication_score`, `comment`, `answered_name`, `answered_role`, `answered_at`, `created_at/updated_at` |

#### NR-1: instrumento, campanha e resultados

| Tabela | Colunas |
|--------|---------|
| `survey_templates` | `id`, `title`, `description`, `is_active`, `created_by`, `forked_from_id`, `created_at/updated_at` |
| `survey_template_sections` | `id`, `survey_template_id`, `title`, `description`, `sort_order`, `created_at/updated_at` |
| `survey_template_questions` | `id`, `survey_template_section_id`, `body`, `reverse_score`, `sort_order`, `weight`, `response_scale`, `created_at/updated_at` |
| `company_survey_template` | `id`, `company_id`, `survey_template_id`, `created_at/updated_at` |
| `surveys` | `id`, `company_id`, `survey_template_id`, `title`, `public_token`, `starts_at`, `ends_at`, `status`, `min_responses_for_breakdown`, `answers_reconstructed_at`, `deleted_by`, `archive_path`, `method_version_id`, `instrument_version_id`, `min_group_size`, `commercial_released_at`, `commercial_released_by`, `show_others_composition`, `requires_publication`, `published_at`, `published_by`, `requires_passeg_review` (obsoleta desde 04/12/2026), `uses_invitations`, `intro_video_required`, `closing_video_required`, `intro_video_id`, `closing_video_id`, `created_at/updated_at`, `deleted_at` |
| `nr1_orientation_videos` | `id`, `title`, `role` (`intro`\|`closing`), `disk`, `path`, `original_name`, `mime`, `size_bytes`, `duration_seconds`, `is_active`, `created_at/updated_at` |
| `survey_responses` | `id`, `survey_id`, `session_token`, `department_id`, `age_range`, `tenure_range`, `completed_at`, `audience`, `created_at/updated_at` |
| `survey_answers` | `id`, `survey_response_id`, `survey_template_question_id`, `value`, `created_at/updated_at` |
| `survey_results` | `id`, `survey_id`, `survey_template_section_id`, `department_id`, `average_score`, `risk_level`, `respondent_count`, `meta`, `method_version_id`, `score_numerator`, `score_denominator`, `created_at/updated_at` |
| `survey_insights` | `id`, `survey_id`, `type`, `message`, `meta`, `created_at/updated_at` |
| `action_plans` | `id`, `company_id`, `survey_id`, `status`, `admin_published_at`, `technical_opinion`, `technical_opinion_file_path`, `technical_opinion_file_name`, `created_at/updated_at` |
| `action_plan_items` | `id`, `action_plan_id`, `title`, `description`, `responsible_name`, `due_date`, `status`, `sort_order`, `created_at/updated_at` |
| `ai_analyses` | `id`, `survey_id`, `type`, `content`, `prompt_tokens`, `completion_tokens`, `model_used`, `generated_by`, `created_at/updated_at` |
| `survey_nr1_reports` | `id`, `survey_id`, `company_id`, `type`, `file_path`, `file_name`, `published_at`, `uploaded_by`, `created_at/updated_at` |
| `survey_method_versions` | `id`, `code`, `label`, `aggregation`, `rounding_mode`, `rounding_scale`, `band_basis`, `green_max`, `yellow_max`, `weighting`, `min_item_coverage`, `min_group_size_new_outputs`, `manual_reference`, `created_at` |
| `survey_instrument_versions` | `id`, `survey_template_id`, `instrument_code`, `version_label`, `source`, `item_matrix`, `item_matrix_sha256`, `validation_reference`, `polarity_audit_status`, `polarity_audit_accepted_at`, `polarity_audit_accepted_by`, `frozen_at`, `created_at/updated_at` |
| `survey_campaign_registrations` | `id`, `survey_id`, `company_id`, `unit_name`, `process_name`, `legal_name_snapshot`, `cnpj_snapshot`, `eligible_count`, `eligible_source`, `exposure_groups`, `aep_summary`, `observation_summary`, `existing_controls`, `technical_responsible_name`, `technical_responsible_role`, `technical_responsible_registration`, `approving_organization_name`, `updated_by`, `created_at/updated_at`. Sem tela desde a remoção do cadastro técnico (8.10.2): só `eligible_count`/`eligible_source` ainda são lidos e gravados (card «Elegíveis cadastrados» da campanha, modelo atual); os demais campos ficam como histórico |
| `survey_group_results` | `id`, `survey_id`, `survey_template_section_id`, `group_key`, `average_score`, `risk_level`, `respondent_count`, `method_version_id`, `score_numerator`, `score_denominator`, `meta`, `created_at/updated_at` |
| `survey_audience_links` | `id`, `survey_id`, `audience`, `token`, `enabled`, `opens_at`, `closes_at`, `created_at/updated_at` |
| `survey_invitation_tokens` | `id`, `survey_id`, `audience`, `token_hash`, `used_month`, `created_at` |

#### NR-1: medidas, documentos, revisão e comercial

| Tabela | Colunas |
|--------|---------|
| `psychosocial_measures` | `id`, `survey_id`, `company_id`, `factor_label`, `evidence_basis`, `measure_description`, `responsible_text`, `suggested_due_date`, `sst_priority`, `evidence_text`, `status`, `implemented_at`, `implemented_by`, `effectiveness_note`, `effectiveness_checked_at`, `origin`, `sort_order`, `objective`, `expected_result`, `suggested_due_origin`, `suggested_due_note`, `indicator`, `confirmed_responsible_user_id`, `confirmed_responsible_text`, `confirmed_due_date`, `confirmed_at`, `confirmed_by`, `effectiveness_result`, `created_at/updated_at` |
| `psychosocial_measure_events` | `id`, `measure_id`, `user_id`, `field`, `old_value`, `new_value`, `reason`, `created_at` |
| `psychosocial_documents` | `id`, `survey_id`, `company_id`, `type`, `current_version_id`, `created_at/updated_at` |
| `psychosocial_document_versions` | `id`, `document_id`, `version_number`, `public_identifier`, `kind`, `parent_version_id`, `method_version_id`, `instrument_version_id`, `snapshot_schema`, `snapshot`, `snapshot_sha256`, `validation_block`, `content_sha256`, `seal`, `pdf_status`, `pdf_path`, `pdf_sha256`, `pdf_error`, `created_at` |
| `psychosocial_document_validations` (só histórico: a etapa de validação foi removida, 8.11.2) | `id`, `version_id`, `path`, `user_id`, `validated_at`, `declaration_text`, `declaration_accepted`, `informed_name`, `informed_role`, `informed_registry`, `informed_date`, `proof_file_path`, `proof_file_name`, `proof_sha256`, `recorded_by`, `recorded_at` |
| `psychosocial_document_attachments` (só histórico do dossiê removido, 8.11.1) | `id`, `version_id`, `kind`, `file_path`, `file_name`, `sha256`, `uploaded_by`, `created_at` |
| `psychosocial_access_logs` | `id`, `user_id`, `company_id`, `survey_id`, `resource`, `document_version_id`, `ip`, `created_at` |
| `document_shares` | `id`, `company_id`, `survey_id`, `document_version_id`, `reviewer_id`, `approver_organization_id`, `shared_by`, `shared_at`, `expires_at`, `revoked_at`, `created_at/updated_at` (**obsoleta desde 04/12/2026**, sem uso) |
| `document_share_reviews` | `id`, `document_share_id`, `user_id`, `kind`, `body`, `created_at` (**obsoleta desde 04/12/2026**, sem uso) |
| `psychosocial_measure_evidences` | `id`, `measure_id`, `user_id`, `kind`, `description`, `file_path`, `file_name`, `file_sha256`, `created_at` |
| `psychosocial_review_rounds` | `id`, `survey_id`, `company_id`, `round_number`, `status`, `executive_version_id`, `technical_version_id`, `created_by`, `sent_at`, `sent_by`, `approved_at`, `approved_by`, `published_at`, `published_by`, `protocol`, `published_without_review`, `created_at/updated_at` |
| `psychosocial_review_events` | `id`, `round_id`, `user_id`, `action`, `from_status`, `to_status`, `body`, `created_at` |
| `psychosocial_review_acknowledgements` | `id`, `round_id`, `user_id`, `protocol`, `acknowledged_at` |
| `psychosocial_pgr_integrations` | `id`, `round_id`, `user_id`, `note`, `evidence_path`, `evidence_name`, `evidence_sha256`, `confirmed_at` |
| `psychosocial_passeg_option_changes` | `id`, `survey_id`, `user_id`, `previous_value`, `new_value`, `changed_at` (**obsoleta desde 04/12/2026**, sem uso) |
| `psychosocial_internal_reviews` | `id`, `survey_id`, `user_id`, `decision`, `note`, `checked_items`, `created_at` |
| `nr1_trainings` | `id`, `survey_id`, `modality`, `audience`, `contracted_at`, `contracted_by`, `price_cents`, `scope`, `starts_on`, `ends_on`, `link_url`, `material_path`, `material_name`, `responsible`, `location`, `event_at`, `facilitator`, `capacity`, `attendance`, `released_at`, `created_at/updated_at` |
| `nr1_opportunities` | `id`, `company_id`, `survey_id`, `origin`, `modality`, `audience`, `service_key`, `need`, `requested_by`, `status`, `assigned_to`, `last_activity_at`, `next_action`, `next_action_at`, `lost_reason`, `open_key`, `created_at/updated_at` |
| `nr1_opportunity_events` | `id`, `opportunity_id`, `user_id`, `action`, `from_status`, `to_status`, `body`, `created_at` |
| `nr1_service_matches` | `id`, `factor_label`, `service_name`, `eligible_services`, `consultative_text`, `confidence`, `active`, `sort_order`, `commercial_owner_id`, `reviewed_at`, `reviewed_by`, `created_at/updated_at` |

#### Voz do Time

| Tabela | Colunas |
|--------|---------|
| `complaints` | `id`, `company_id`, `protocol`, `category`, `description`, `status`, `is_anonymous`, `reporter_name`, `reporter_email`, `resolved_at`, `department_id`, `created_at/updated_at` |
| `complaint_messages` | `id`, `complaint_id`, `author_type`, `user_id`, `content`, `created_at/updated_at` |
| `complaint_audit_logs` | `id`, `complaint_id`, `user_id`, `action`, `meta`, `ip_address`, `created_at/updated_at` |
| `exit_interviews` | `id`, `company_id`, `company_employee_id`, `interview_date`, `status`, `answers`, `consultant_notes`, `created_by`, `rhid_person_id`, `employee_name`, `employee_email`, `public_token`, `employee_submitted_at`, `created_at/updated_at` |
| `purpose_map_campaigns` | `id`, `company_id`, `title`, `public_token`, `status`, `starts_at`, `ends_at`, `themes_analyzed_at`, `created_at/updated_at` |
| `purpose_map_responses` | `id`, `purpose_map_campaign_id`, `sector`, `why_work`, `dream`, `pain_self`, `pain_sector`, `pain_company`, `respondent_cookie`, `created_at/updated_at` |
| `purpose_map_themes` | `id`, `purpose_map_campaign_id`, `question_key`, `sector`, `theme`, `count`, `sample_excerpts`, `created_at/updated_at` |
| `purpose_map_insights` | `id`, `purpose_map_campaign_id`, `kind`, `message`, `sort_order`, `created_at/updated_at` |
| `team_suggestions` | `id`, `company_id`, `topic`, `area`, `message`, `response_preference`, `contact`, `status`, `reporter_name`, `created_at/updated_at` |
| `perception_onboarding_responses` | `id`, `user_id`, `company_id` (nulo para admin do `/admin`), `audience` (`owner`), `answers` (JSON: 7 × `{dimension, value 1–4}`), `video_completed`, `completed_at`, `created_at/updated_at`; único por `tenant_key` + `user_id` (7.14) |
| `perception_employee_links` | `id`, `company_id` (único por inquilino), `token_hash` (SHA-256, único por inquilino), `token_encrypted`, `active`, `released_at`, `released_by`, `regenerated_at`, `created_at/updated_at` |
| `perception_employee_responses` | `id`, `company_id`, `answers` (JSON: `{dimension, value 1–4}`), `completed_month` («AAAA-MM»); sem coluna que identifique a pessoa e sem `created_at` |
| `perception_owner_links` | `id`, `company_id` (único por inquilino), `token_hash` (SHA-256, único por inquilino), `token_encrypted`, `active`, `released_at`, `released_by`, `regenerated_at`, `created_at/updated_at` (7.14) |
| `perception_owner_responses` | `id`, `company_id`, `answers` (JSON: 7 × `{dimension, value 1–4}`), `video_completed`, `completed_month` («AAAA-MM»); único por `tenant_key` + `company_id` + `completed_month`; sem `user_id`, sem `created_at` (7.14) |

#### Direcionamento Estratégico

| Tabela | Colunas |
|--------|---------|
| `company_methodology` | `id`, `company_id`, `is_active`, `activated_at`, `created_at/updated_at` |
| `methodology_form_templates` | `id`, `title`, `description`, `step_number`, `is_active`, `created_by`, `created_at/updated_at` |
| `methodology_form_sections` | `id`, `methodology_form_template_id`, `title`, `description`, `sort_order`, `created_at/updated_at` |
| `methodology_form_questions` | `id`, `methodology_form_section_id`, `body`, `type`, `is_required`, `scale_min`, `scale_max`, `sort_order`, `created_at/updated_at` |
| `company_methodology_form_template` | `id`, `company_id`, `methodology_form_template_id`, `created_at/updated_at` |
| `methodology_surveys` | `id`, `company_id`, `methodology_form_template_id`, `title`, `public_token`, `status`, `starts_at`, `ends_at`, `collect_email`, `created_at/updated_at` |
| `methodology_survey_responses` | `id`, `methodology_survey_id`, `email`, `session_token`, `department_id`, `completed_at`, `created_at/updated_at` |
| `methodology_survey_answers` | `id`, `methodology_survey_response_id`, `methodology_form_question_id`, `value_numeric`, `value_text`, `created_at/updated_at` |

#### Feedbacks e férias

| Tabela | Colunas |
|--------|---------|
| `feedback_templates` | `id`, `company_id` (nulo = universal, da Talents), `converted_from_company_id` (empresa de origem de modelo convertido em universal; nulo nos demais), `title`, `description`, `is_default`, `is_active` (legado; espelha o arquivamento), `version` (contador legado), `current_version_id`, `archived_at`, `archived_by_user_id`, `created_by`, `created_at/updated_at`, `deleted_at` |
| `feedback_template_versions` | `id`, `feedback_template_id`, `number` (único por modelo), `title`, `description`, `structure` (json: snapshot canônico de seções e perguntas), `structure_hash` (sha256), `created_by`, `created_at/updated_at` |
| `feedback_template_sections` | `id`, `feedback_template_id`, `feedback_template_version_id`, `key`, `title`, `description`, `section_type`, `audience`, `sort_order`, `config`, `created_at/updated_at` |
| `feedback_template_questions` | `id`, `feedback_template_section_id`, `key`, `body`, `question_type`, `options`, `is_required`, `sort_order`, `config`, `created_at/updated_at` |
| `feedback_sessions` | `id`, `company_id`, `feedback_template_id`, `feedback_template_version_id` (versão usada), `company_employee_id`, `leader_user_id`, `created_by_user_id`, `title`, `status`, `scheduled_at`, `next_alignment_at`, `completed_at`, `section_extras`, `rhid_person_id`, `employee_name`, `employee_email`, `created_at/updated_at`, `deleted_at` |
| `feedback_session_answers` | `id`, `feedback_session_id`, `feedback_template_question_id`, `value_text`, `value_json`, `created_at/updated_at`, `deleted_at` |
| `feedback_session_signatures` | `id`, `feedback_session_id`, `role`, `signer_name`, `signer_email`, `token`, `sent_at`, `signed_at`, `cancelled_at`, `cancelled_by_user_id` (convite cancelado por «Reabrir para edição»), `signature_path`, `ip`, `user_agent`, `created_at/updated_at` |
| `feedback_audit_logs` | `id`, `company_id`, `user_id`, `action` (`session_deleted`, `template_deleted`, `template_version_created`, `template_archived`, `template_unarchived`, `session_version_updated`, `session_reopened`, `recording_uploaded`, `recording_original_viewed`, `recording_deleted`, `recording_step_reverted`, `recording_speakers_mapped`, `recording_processing_requested`, `recording_clean_edited`, `recording_report_generated`, `recording_samples_viewed`, `employees_merged`, `evolution_requested`), `subject_type`, `subject_id`, `subject_label`, `sessions_count`, `answers_count`, `details` (json), `created_at/updated_at` |
| `feedback_recordings` | `id`, `company_id`, `feedback_session_id`, `source_format` (`txt`/`srt`/`docx`/`pdf`), `original_filename` (criptografado), `file_sha256`, `file_size_bytes`, `original_text` (criptografado), `original_chars`, `has_speaker_labels`, `has_timestamps`, `uploaded_by_user_id`, `consent_by_user_id`, `consent_confirmed_at`, `speaker_map` (json rótulo → `leader`/`employee`/`other`), `speakers_mapped_by_user_id`, `speakers_mapped_at`, `processing_status` (`uploaded`/`processing`/`ready`/`failed`), `processing_mode` (`full`/`report`), `processing_stage` (`cleaning`/`report`), `processing_chunks_done`, `processing_chunks_total`, `processing_error`, `processing_attempts`, `processing_requested_by_user_id`, `processing_started_at`, `processed_at`, `clean_text` (criptografado), `clean_generated_at`, `clean_revision`, `clean_edited_by_user_id`, `clean_edited_at`, `created_at/updated_at`, `deleted_at` |
| `feedback_recording_reports` | `id`, `company_id`, `feedback_session_id`, `feedback_recording_id`, `report_json` (criptografado), `prompt_version`, `schema_version`, `provider`, `model`, `clean_revision`, `generated_by_user_id`, `is_current`, `created_at/updated_at`, `deleted_at` |
| `feedback_evolution_reports` | `id`, `company_id`, `company_employee_id`, `session_ids` (json), `report_ids` (json), `status` (`processing`/`ready`/`failed`), `error`, `report_json` (criptografado), `prompt_version`, `schema_version`, `provider`, `model`, `generated_by_user_id`, `created_at/updated_at`, `deleted_at` |
| `ai_usage_logs` | `id`, `company_id`, `user_id`, `purpose` (`feedback_transcript_clean`, `feedback_report`, `feedback_evolution`), `subject_type`, `subject_id`, `provider`, `model`, `input_tokens`, `output_tokens`, `estimated_cost_cents`, `duration_ms`, `success`, `error_code`, `created_at/updated_at` |
| `employee_leaves` | `id`, `company_id`, `company_employee_id`, `start_date`, `end_date`, `status`, `notes`, `created_by`, `rhid_person_id`, `employee_name`, `employee_email`, `created_at/updated_at` |

#### Calendário e avisos

| Tabela | Colunas |
|--------|---------|
| `strategic_calendar_items` | `id`, `title`, `description`, `kind`, `occurs_on`, `company_id`, `recurrence`, `recurrence_ends_on`, `ends_on`, `source`, `created_by`, `created_at/updated_at` |
| `strategic_calendar_item_attachments` | `id`, `strategic_calendar_item_id`, `disk`, `path`, `original_name`, `mime`, `size`, `uploaded_by_user_id`, `created_at/updated_at` |
| `strategic_calendar_completions` | `id`, `company_id`, `strategic_calendar_item_id`, `occurs_on`, `completed_at`, `completed_by_user_id`, `created_at/updated_at` |
| `company_notices` | `id`, `company_id`, `title`, `body`, `source_type`, `source_id`, `event_kind`, `published_at`, `created_by_user_id`, `audience`, `target_user_id`, `created_at/updated_at` |
| `company_notice_reads` | `id`, `company_notice_id`, `user_id`, `read_at`, `created_at/updated_at` |
| `strategic_calendar_item_company` | `id`, `strategic_calendar_item_id`, `company_id`, `created_at/updated_at` |

#### Tarefas

| Tabela | Colunas |
|--------|---------|
| `task_process_templates` | `id`, `name`, `slug`, `description`, `cover_color`, `is_active`, `created_at/updated_at` |
| `task_template_lists` | `id`, `process_template_id`, `name`, `position`, `default_visibility`, `allow_company_drop_in`, `created_at/updated_at` |
| `task_template_cards` | `id`, `template_list_id`, `title`, `description`, `position`, `default_visibility`, `default_due_offset_days`, `created_at/updated_at` |
| `task_boards` | `id`, `company_id`, `process_template_id`, `name`, `description`, `cover_color`, `is_archived`, `created_by_user_id`, `position`, `created_at/updated_at` |
| `task_lists` | `id`, `board_id`, `name`, `position`, `visibility`, `allow_company_drop_in`, `is_archived`, `color`, `created_at/updated_at` |
| `task_cards` | `id`, `list_id`, `title`, `description`, `position`, `visibility`, `cover_color`, `cover_attachment_id`, `start_date`, `due_date`, `completed_at`, `is_archived`, `created_by_user_id`, `company_id`, `recurrence`, `recurrence_ends_on`, `created_at/updated_at` |
| `task_labels` | `id`, `board_id`, `name`, `color`, `position`, `created_at/updated_at` |
| `task_card_label` | `id`, `task_card_id`, `task_label_id`, `created_at/updated_at` |
| `task_board_members` | `id`, `board_id`, `user_id`, `role`, `created_at/updated_at` |
| `task_card_members` | `id`, `task_card_id`, `user_id`, `created_at/updated_at` |
| `task_checklists` | `id`, `task_card_id`, `name`, `position`, `is_completed`, `created_at/updated_at` |
| `task_checklist_items` | `id`, `task_checklist_id`, `text`, `position`, `is_completed`, `due_date`, `assignee_user_id`, `description`, `created_at/updated_at` |
| `task_attachments` | `id`, `task_card_id`, `disk`, `path`, `original_name`, `mime`, `size`, `uploaded_by_user_id`, `created_at/updated_at` |
| `task_comments` | `id`, `task_card_id`, `user_id`, `body`, `mentioned_user_ids`, `created_at/updated_at`, `deleted_at` |
| `task_activity_logs` | `id`, `board_id`, `task_card_id`, `actor_user_id`, `action`, `payload`, `created_at` |
| `task_board_user_favorites` | `id`, `board_id`, `user_id`, `created_at/updated_at` |

#### Comercial

| Tabela | Colunas |
|--------|---------|
| `commercial_settings` | `id`, `profiler_tier1_max`, `profiler_tier1_cents`, `profiler_tier2_max`, `profiler_tier2_cents`, `profiler_tier3_max`, `profiler_tier3_cents`, `profiler_tier4_cents`, `pesquisas_tier1_max`, `pesquisas_tier1_cents`, `pesquisas_tier2_max`, `pesquisas_tier2_cents`, `pesquisas_tier3_max`, `pesquisas_tier3_cents`, `pesquisas_tier4_cents`, `direcionamento_tier1_max`, `direcionamento_tier1_cents`, `direcionamento_tier2_max`, `direcionamento_tier2_cents`, `direcionamento_tier3_max`, `direcionamento_tier3_cents`, `direcionamento_tier4_cents`, `nr1_tier1_max`, `nr1_tier1_cents`, `nr1_tier2_max`, `nr1_tier2_cents`, `nr1_tier3_max`, `nr1_tier3_cents`, `nr1_tier4_cents`, `devolutiva_individual_cents`, `devolutiva_grupo_cents`, `nr1_implantacao_online_cents`, `nr1_implantacao_presencial_cents`, `palestras_base_cents`, `palestras_threshold_funcionarios`, `palestras_multiplier`, `pdf_validade_dias`, `pdf_observacoes`, `pdf_aceite_texto`, `updated_by`, `company_name`, `company_cnpj`, `company_address`, `company_city_state`, `company_phone`, `company_email`, `default_payment_terms`, `default_prazo_dias`, `company_representative_line`, `company_forum_city_state`, `company_contract_signatory_name`, `company_contract_signatory_cpf`, `zapsign_api_token`, `zapsign_api_base_url`, `zapsign_send_automatic_email`, `default_commission_percent`, `pdf_descricoes_servicos`, `pdf_condicoes_pagamento`, `pdf_texto_encerramento`, `direcionamento_hora_cents`, `created_at/updated_at` |
| `commercial_proposals` | `id`, `code`, `client_name`, `client_cnpj`, `client_email`, `client_phone`, `indication`, `employee_count`, `seller_id`, `svc_pesquisas`, `svc_profiler`, `svc_devolutiva`, `svc_nr1`, `svc_nr1_implantacao_modo`, `svc_contratacao`, `svc_contratacao_salario_cents`, `svc_direcionamento`, `svc_palestras`, `total_pesquisas_cents`, `total_profiler_cents`, `total_devolutiva_cents`, `total_nr1_cents`, `total_nr1_implantacao_cents`, `total_contratacao_cents`, `total_direcionamento_cents`, `total_palestras_cents`, `total_final_cents`, `commission_percent`, `commission_cents`, `is_closed`, `closed_at`, `notes`, `created_by`, `client_address`, `client_representative`, `client_representative_role`, `palestra_topic`, `palestra_event_date`, `palestra_start_time`, `palestra_duration_hours`, `palestra_venue_address`, `palestra_audience_estimate`, `palestra_format`, `total_catalog_products_cents`, `pdf_subtitle`, `pdf_objetivo`, `service_descriptions`, `direcionamento_horas`, `pdf_optional_sections`, `payment_method`, `include_publico_atendido`, `include_minimum_stay`, `list_status`, `payment_method_id`, `payment_method_label`, `is_recurring`, `recurring_months`, `recurring_monthly_cents`, `recurring_notes`, `lost_reason`, `lost_reason_notes`, `contacted_at`, `created_at/updated_at` |
| `commercial_contract_templates` | `id`, `name`, `source_type`, `body_html`, `docx_path`, `is_active`, `created_by`, `updated_by`, `created_at/updated_at` |
| `commercial_contracts` | `id`, `code`, `proposal_id`, `template_id`, `template_name_snapshot`, `pdf_path`, `html_snapshot`, `generated_by`, `generated_at`, `zapsign_document_token`, `zapsign_status`, `zapsign_sent_at`, `zapsign_primary_sign_url`, `created_at/updated_at` |
| `commercial_products` | `id`, `name`, `slug`, `description`, `pricing_type`, `pricing_config`, `sort_order`, `is_active`, `created_at/updated_at` |
| `commercial_proposal_product_lines` | `id`, `commercial_proposal_id`, `commercial_product_id`, `options`, `label_snapshot`, `detail_snapshot`, `total_cents`, `created_at/updated_at` |
| `commercial_sales` | `id`, `code`, `proposal_id`, `client_name`, `client_cnpj`, `client_email`, `client_phone`, `seller_id`, `total_cents`, `commission_percent`, `commission_cents`, `payment_method`, `installments_count`, `status`, `sold_at`, `created_by`, `notes`, `is_recurring`, `recurring_months`, `recurring_monthly_cents`, `created_at/updated_at` |
| `commercial_sale_installments` | `id`, `sale_id`, `number`, `amount_cents`, `due_date`, `method`, `status`, `paid_at`, `paid_amount_cents`, `receipt_path`, `notes`, `bank_account_id`, `created_at/updated_at` |
| `commercial_commissions` | `id`, `sale_id`, `seller_id`, `base_cents`, `percent`, `amount_cents`, `status`, `paid_at`, `notes`, `paid_cents`, `loss_notified_at`, `created_at/updated_at` |
| `commercial_processes` | `id`, `title`, `summary`, `body_html`, `file_path`, `file_name`, `sort_order`, `is_published`, `updated_by`, `created_at/updated_at` |
| `commercial_proposal_extra_commissions` | `id`, `proposal_id`, `user_id`, `percent`, `notes`, `created_at/updated_at` |
| `commercial_commission_payments` | `id`, `commission_id`, `amount_cents`, `advance_cents`, `paid_at`, `paid_by`, `notes`, `deleted_by`, `created_at/updated_at`, `deleted_at` |
| `commercial_commission_refunds` | `id`, `commission_id`, `origin` (`ceiling_drop`/`client_default`), `amount_cents`, `returned_cents`, `written_off_cents`, `cancelled_cents`, `status` (`pending`/`resolved`), `justification`, `requested_by`, `created_at/updated_at` |
| `commercial_commission_refund_entries` | `id`, `refund_id`, `type` (`returned`/`loss_assumed`/`cancelled`), `amount_cents`, `occurred_at`, `bank_account_id`, `notes`, `user_id`, `created_at/updated_at` |

#### Financeiro

| Tabela | Colunas |
|--------|---------|
| `finance_payment_methods` | `id`, `name`, `slug`, `is_active`, `sort_order`, `created_at/updated_at` |
| `finance_payables` | `id`, `title`, `supplier_name`, `amount_cents`, `due_date`, `status`, `payment_method_id`, `paid_at`, `paid_amount_cents`, `notes`, `created_by`, `is_recurring`, `recurring_months`, `recurring_index`, `recurring_group_id`, `bank_account_id`, `commission_payment_id`, `created_at/updated_at` |
| `finance_bank_accounts` | `id`, `name`, `bank_name`, `agency`, `account_number`, `type`, `initial_balance_cents`, `initial_balance_at`, `is_active`, `sort_order`, `notes`, `created_by`, `created_at/updated_at` |
| `finance_receivables` | `id`, `title`, `payer_name`, `amount_cents`, `due_date`, `status`, `payment_method_id`, `bank_account_id`, `paid_at`, `paid_amount_cents`, `notes`, `created_by`, `created_at/updated_at` |
| `admin_dashboard_settings` | `id`, `monthly_revenue_goal_cents`, `updated_by`, `created_at/updated_at` |
| `finance_bank_transfers` | `id`, `from_bank_account_id`, `to_bank_account_id`, `amount_cents`, `transferred_at`, `notes`, `created_by`, `created_at/updated_at` |
| `finance_audit_logs` | `id`, `auditable`, `field`, `old_value`, `new_value`, `user_id`, `reason`, `created_at/updated_at` |
| `dre_service_lines` | `id`, `tenant_key`, `name`, `sort_order`, `is_active`, `created_at/updated_at` |
| `dre_accounts` | `id`, `tenant_key`, `group`, `name`, `service_line_id`, `sort_order`, `is_active`, `created_at/updated_at` |
| `dre_entries` | `id`, `tenant_key`, `company_id` (nulo nesta versão), `account_id`, `service_line_id`, `year`, `month`, `amount_cents`, `created_by`, `updated_by`, `created_at/updated_at`; único por (inquilino, empresa, conta, ano, mês, linha) com `COALESCE` |
| `dre_month_closings` | `id`, `tenant_key`, `company_id`, `year`, `month`, `closed_at`, `closed_by`, `reopened_at`, `reopened_by`, `reopen_reason`, `created_at/updated_at` |

#### Contratação, entrevistas e reuniões

| Tabela | Colunas |
|--------|---------|
| `interview_questionnaires` | `id`, `name`, `description`, `is_default`, `version` (versão na família), `parent_id` (raiz da família de versões), `created_by`, `created_at/updated_at` |
| `interview_questionnaire_sections` | `id`, `questionnaire_id`, `title`, `position`, `created_at/updated_at` |
| `interview_questionnaire_questions` | `id`, `section_id`, `question_key`, `text`, `position`, `created_at/updated_at` |
| `interviews` | `id`, `questionnaire_id`, `talent_candidate_id` (nulo, nullOnDelete), `hiring_application_id` (nulo, nullOnDelete), `candidate_name`, `position_title`, `company_id`, `status`, `transcript_source` (`InterviewTranscriptSource`; antigas = `audio_whisper`), `audio_path`, `audio_mime`, `audio_size`, `duration_seconds`, `transcript_text`, `failure_reason`, `started_at`, `finished_at`, `reviewed_at`, `reviewed_by`, `created_by`, `created_at/updated_at`, `deleted_at` (soft delete) |
| `interview_answers` | `id`, `interview_id`, `question_id`, `answer` (nulo quando sem evidência), `raw_quote`, `origin` (`InterviewAnswerOrigin`; antigas = `ai_suggestion`), `evidence_missing`, `reviewer_note`, `created_at/updated_at` |
| `hiring_processes` | `id`, `company_id`, `title`, `current_stage`, `notes`, `updated_by`, `sort_order`, `notes_at`, `candidates_count`, `candidates_count_at`, `commercial_proposal_id`, `created_at/updated_at` |
| `hiring_process_comments` | `id`, `hiring_process_id`, `user_id`, `body`, `created_at/updated_at` |
| `meetings` | `id`, `title`, `company_id`, `participants_text`, `status`, `audio_path`, `audio_mime`, `audio_size`, `duration_seconds`, `transcript_text`, `minutes_text`, `failure_reason`, `started_at`, `finished_at`, `created_by`, `created_at/updated_at` |
| `hiring_process_stage_entries` | `id`, `hiring_process_id`, `stage`, `notes`, `candidates_count`, `created_by`, `created_at/updated_at` |
| `talent_candidates` | `id`, `solides_id` (único, nulo), `name`, `email`, `email_normalized` (índice; identifica a pessoa junto com `solides_id`), `phone`, `phone_digits` (índice; só os dígitos, para a busca), `email_reviewed`, `phone_reviewed`, `email_opt_in`, `contact_preference`, `source`, `current_role`, `current_company`, `notes`, `archived_at`, `archived_by`, `created_by`, `updated_by`, `created_at/updated_at` |
| `hiring_vacancies` | `id`, `hiring_process_id` (obrigatório, cascade), `company_id` (copiado do processo), `title`, `description`, `status` (`HiringVacancyStatus`), `closed_at`, `created_by`, `updated_by`, `created_at/updated_at` |
| `hiring_vacancy_stages` | `id`, `hiring_vacancy_id`, `name`, `position`, `is_hired` (uma por vaga), `created_at/updated_at` |
| `hiring_applications` | `id`, `hiring_vacancy_id`, `talent_candidate_id` (restrict), `hiring_vacancy_stage_id` (restrict), `sort_order`, `hired_at`, `created_by`, `created_at/updated_at`; único (`hiring_vacancy_id`, `talent_candidate_id`) |
| `hiring_application_events` | `id`, `hiring_application_id`, `type` (`HiringApplicationEventType`), `from_stage_id`, `to_stage_id` (nulos se a etapa for excluída), `note`, `user_id`, `created_at`; só inserção |
| `talent_candidate_attachments` | `id`, `talent_candidate_id` (restrict), `original_name`, `path` (disco `local`, `candidates/{id}/{uuid}.{ext}`; nunca exposto), `mime` (detectado pelo conteúdo), `size`, `sha256`, `sender_name`, `received_on`, `purpose`, `privacy_confirmed_at`, `uploaded_by`, `created_at/updated_at`; único (`talent_candidate_id`, `sha256`) |
| `company_contacts` | `id`, `company_id` (cascade), `name`, `role`, `email` (minúsculas), `phone`, `phone_digits` (índice), `channel_email`, `channel_whatsapp`, `topics` (JSON com `vagas`, `pos_contratacao`, `pesquisas`), `is_enabled`, `reviewed_at`, `reviewed_by`, `is_primary` (um por empresa, garantido no service), `responsible_user_id`, `notes`, `archived_at`, `created_by`, `updated_by`, `created_at/updated_at` |
| `company_contact_events` | `id`, `company_contact_id`, `type` (`CompanyContactEventType`), `meta` (JSON, só nomes de campos), `user_id`, `created_at`; só inserção |
| `employment_cycles` | `id`, `company_id`, `company_employee_id`, `hiring_application_id` (nulo), `status` (`EmploymentCycleStatus`), `admission_date`, `active_confirmed_at`, `role_title`, `manager_contact_id` (contato da empresa), `collaborator_email`, `collaborator_phone`, `collaborator_email_opt_in`, `paused_at`, `pause_reason`, `terminated_on` (nulo), `termination_note`, `created_by`, `created_at/updated_at`; um ciclo em aberto por colaborador e empresa (garantido no service) |
| `employment_cycle_events` | `id`, `employment_cycle_id`, `type` (`EmploymentCycleEventType`), `note`, `meta` (JSON), `user_id`, `created_at`; só inserção |
| `hiring_followup_milestones` | `id`, `employment_cycle_id`, `moment` (`FollowupMoment`), `due_on`, `skipped_at`, `skip_reason`, `completed_at`, `created_at/updated_at`; único (`employment_cycle_id`, `moment`) |
| `hiring_followup_invitations` | `id`, `milestone_id`, `audience` (`FollowupAudience`), `recipient_name`, `recipient_email`, `recipient_phone`, `token` (UUID, único), `expires_at` (30 dias), `revoked_at`, `revoke_reason`, `copied_at`, `emailed_at`, `email_failure_reason`, `answered_at`, `created_by`, `created_at/updated_at` |
| `hiring_followup_responses` | `id`, `invitation_id` (único), `rating` (1 a 5), `comment`, `support_requested`, `support_note`, `created_at` |
| `hiring_communications` | `id`, `hiring_vacancy_id` (cascade), `hiring_application_id` (nulo; dossiê), `company_contact_id`, `kind` (`HiringCommunicationKind`), `channel` (`HiringCommunicationChannel`), `stage_name`, `recipient` (e-mail ou telefone no momento), `subject`, `body`, `idempotency_key` (único), `status` (`HiringCommunicationStatus`), `sent_at`, `failure_reason`, `created_by`, `created_at/updated_at` |
| `hiring_assessments` | `id`, `hiring_application_id` (único, cascade), `success_profile`, `case_description`, `case_result`, `criteria` (JSON `[{criterio, evidencia, origem, avaliacao}]`), `interviewer_summary`, `limitations`, `decision` (`HiringAssessmentDecision`), `approved_at`, `approved_by`, `created_by`, `updated_by`, `created_at/updated_at` |
| `talent_candidate_audit_logs` | `id`, `talent_candidate_id` (restrict), `user_id`, `action` (`TalentCandidateAuditAction`), `meta` (JSON, sem conteúdo de arquivo), `ip`, `created_at`; só inserção |

#### RHID / Ponto

| Tabela | Colunas |
|--------|---------|
| `rhid_audit_logs` | `id`, `company_id`, `user_id`, `action`, `endpoint`, `http_status`, `request_summary`, `response_summary`, `created_at/updated_at` |
| `rhid_espelho_imports` | `id`, `company_id`, `user_id`, `id_person`, `period_ini`, `period_fim`, `guid`, `storage_path`, `file_hash`, `source`, `parse_status`, `parse_error`, `parsed_at`, `raw_extract_json`, `created_at/updated_at` |
| `rhid_espelho_days` | `id`, `import_id`, `ref_date`, `row_json`, `created_at/updated_at` |
| `rhid_espelho_batches` | `id`, `company_id`, `user_id`, `status`, `total`, `processed`, `succeeded`, `skipped`, `current_id_person`, `skipped_person_ids`, `meta_json`, `message`, `created_at/updated_at` |
| `rhid_person_schedule_preferences` | `id`, `company_id`, `id_person`, `use_second_lunch_interval`, `created_at/updated_at` |

#### Configurações

| Tabela | Colunas |
|--------|---------|
| `mail_settings` | `id`, `host`, `port`, `encryption`, `username`, `password`, `from_address`, `from_name`, `is_enabled`, `updated_by`, `created_at/updated_at` |
| `solides_settings` | `id`, `base_url`, `locale`, `api_token`, `is_enabled`, `last_tested_at`, `last_test_status`, `last_test_message`, `updated_by`, `created_at/updated_at` |
| `ai_settings` | `id`, `provider`, `api_key`, `model`, `is_enabled`, `max_tokens`, `temperature`, `updated_by`, `openai_transcription_api_key`, `feedback_approved_provider` (`openai`/`anthropic`/`demo`, nulo = não liberado), `feedback_approved_by`, `feedback_approved_at`, `created_at/updated_at` |
| `daily_quotes` | `id`, `number` (único, ordem do rodízio), `word`, `phrase`, `is_active`, `created_at/updated_at` |


---

## Apêndice C — Enums de domínio

Valores gravados no banco e rótulos exibidos (`label()`), extraídos de `app/Enums`.

| Enum | Valores (rótulo) |
|------|------------------|
| `AdminPermissionModule` | `dashboard` (Painel) · `landing_interest` (Clientes · Leads) · `companies` (Clientes · Empresas) · `companies_diagnostico` (Clientes · Diagnóstico empresarial) · `companies_contratos_fechados` (Clientes · Contratos fechados) · `rhid` (RHID - Empresas) · `plans` (Comercial · Assinaturas) · `survey_templates` (Voz do Time · Pesquisas / Mapeamentos) · `methodology` (Direcionamento Estratégico) · `strategic_calendar` (Calendário estratégico) · `tarefas` (Tarefas) · `comercial_resumo` (Comercial · Resumo (legado)) · `comercial_propostas` (Comercial · Gestão) · `comercial_processos` (Comercial · Processos) · `comercial_valores_contratos` (Comercial · Valores e contratos) · `financeiro_resumo` (Financeiro · Resumo) · `financeiro_dre` (Financeiro · DRE) · `financeiro_vendas` (Financeiro · Vendas) · `financeiro_comissoes` (Financeiro · Comissões) · `financeiro_comissoes_adiantamento` (Financeiro · Comissões · Pagar antes do recebimento) · `financeiro_contas_bancarias` (Financeiro · Contas bancárias) · `financeiro_contas_a_pagar` (Financeiro · Contas a pagar) · `financeiro_contas_a_receber` (Financeiro · Contas a receber) · `financeiro_formas_pagamento` (Financeiro · Formas de pagamento) · `empresa_talents` (Configuração · Empresa Talents) · `solides_banco_talentos` (Contratação · Banco de talentos) · `solides_acompanhamento` (Contratação · Acompanhamento) · `solides_profiler` (Contratação · Profiler) · `contratacao_vagas` (Contratação · Vagas) · `contratacao_candidatos` (Contratação · Candidatos) · `contratacao_anexos` (Contratação · Anexos internos (restrito)) · `contratacao_pos` (Contratação · Pós-contratação) · `nr1_dados_brutos` (Pesquisas NR-1 · Dados brutos (interno)) · `nr1_oportunidades` (Comercial · Oportunidades NR-1 (agregado)) · `settings` (Configuração · Geral) · `training` (Capacitação) · `equipe` (Configuração · Equipe) · `entrevistas_ia` (Contratação · Entrevistas IA) · `entrevistas_roteiros` (Contratação · Roteiros) · `entrevistas_reunioes` (Reuniões) · `feedbacks` (Feedbacks internos) · `ferias` (Férias) · `desligamento` (Voz do Time · Desligamento) · `denuncias` (Voz do Time · Canal de denúncias) · `sugestoes` (Voz do Time · Canal de sugestões e dúvidas) · `financeiro` (Financeiro (legado)) · `comercial` (Comercial (legado)) · `solides` (Sólides (legado)) · `entrevistas` (Entrevistas (legado)) |
| `ClientEvaluationStatus` | `pending` (Pendente) · `answered` (Respondida) · `expired` (Expirada) · `superseded` (Substituída) |
| `CommercialProductPricingType` | `fixed` · `per_employee` · `tiered_per_employee` · `fixed_modality` · `salary_times_employees` · `threshold_multiplier` · `flexible_rates` |
| `CommercialProposalPaymentMethod` | `boleto` (Boleto) · `pix` (PIX) · `credito` (Cartão de crédito) · `debito` (Cartão de débito) |
| `CompanyNoticeAudience` | `company` (empresa) · `talents` (Talents) |
| `CompanyContactEventType` | `created` (Contato criado) · `updated` (Contato alterado) · `reviewed` (Contato conferido) · `archived` (Contato arquivado) · `restored` (Contato restaurado) |
| `CompanyContactTopic` | `vagas` (Vagas) · `pos_contratacao` (Pós-contratação) · `pesquisas` (Pesquisas) |
| `CompanyNoticeEventKind` | `created` (novo item) · `updated` (item atualizado) · `deleted` (item removido) · `date_changed` (data alterada) · `proposal_created` (nova proposta) · `proposal_won` (proposta fechada) · `hiring_follow_up_from_proposal` (acompanhamento criado) · `sale_created` (nova venda) · `installment_paid` (parcela paga) · `installment_overdue` (parcela vencida) · `commission_paid` (comissão paga) · `commission_loss_assumed` (perda de comissão assumida) · `commission_refund_due` (devolução de comissão pendente) · `lead_received` (novo lead) · `feedback_awaiting_signature` (feedback enviado para assinatura) · `feedback_completed` (feedback concluído) · `complaint_created` (nova denúncia) · `complaint_updated` (denúncia atualizada) · `nr1_opportunity_created` (nova oportunidade NR-1) · `nr1_proposal_requested` (nova solicitação de proposta ou conversa) · `nr1_report_published` (relatório publicado) · `hiring_followup_support_requested` (pedido de apoio no pós-contratação) |
| `EmployeeLeaveStatus` | `scheduled` (Agendado) · `in_progress` (Em férias) · `completed` (Concluído) · `cancelled` (Cancelado) |
| `EmploymentCycleEventType` | `created` (Vínculo registrado) · `admission_confirmed` (Admissão confirmada) · `updated` (Dados do vínculo alterados) · `paused` (Acompanhamento pausado) · `resumed` (Acompanhamento retomado) · `terminated` (Desligamento registrado) · `readmitted` (Readmissão registrada) · `milestone_skipped` (Marco pulado) · `invitation_revoked` (Convite revogado) · `note` (Anotação) |
| `EmploymentCycleStatus` | `pending_admission` (Admissão pendente) · `active` (Ativo) · `paused` (Pausado) · `terminated` (Desligado) |
| `ExitInterviewStatus` | `draft` (Rascunho) · `completed` (Concluída) |
| `FeedbackQuestionType` | `text` · `textarea` · `single_choice` · `bullet_list` · `ccm_block` · `action_table` · `rating_group` |
| `FeedbackSessionStatus` | `draft` (Rascunho) · `in_progress` (Em preenchimento) · `awaiting_signatures` (Aguardando assinaturas) · `completed` (Concluído) · `cancelled` (Cancelado) |
| `FeedbackSignatureRole` | `employee` (Colaborador(a)) · `leader` (Líder) |
| `FinanceBankAccountType` | `checking` (Conta corrente) · `savings` (Poupança) · `cash` (Caixa) · `other` (Outra) |
| `DreGroup` | `revenue` (Receitas) · `returns` (Devoluções) · `taxes` (Impostos) · `costs` (Custos) · `administrative_expenses` (Despesas administrativas) · `investments` (Investimentos) · `director_expenses` (Despesas da diretoria) |
| `FinancePayableStatus` | `pending` (Pendente) · `paid` (Pago) · `cancelled` (Cancelado) |
| `FinanceReceivableStatus` | `pending` (Pendente) · `paid` (Recebido) · `cancelled` (Cancelado) |
| `FollowupAudience` | `collaborator` (Colaborador) · `manager` (Gestor) |
| `FollowupInvitationState` | `generated` (Gerado) · `copied` (Link copiado) · `emailed` (Enviado ao servidor de e-mail) · `failed` (Falhou) · `answered` (Respondido) · `expired` (Expirado) · `revoked` (Revogado) |
| `FollowupMoment` | `d15` (D15) · `d30` (D30) · `d60` (D60) · `d90` (D90) |
| `FollowupStatus` | `pending_admission` (Admissão pendente) · `scheduled` (Programado) · `due` (Devido) · `overdue` (Vencido · revisar) · `paused` (Pausado) · `completed` (Concluído) · `terminated` (Desligado) |
| `HiringAssessmentDecision` | `pending` (Pendente) · `recommended` (Recomendado) · `not_recommended` (Não recomendado) · `on_hold` (Em espera) |
| `HiringAssessmentRating` | `atende` (Atende) · `parcial` (Atende parcialmente) · `nao_atende` (Não atende) · `sem_evidencia` (Sem evidência) |
| `HiringCommunicationChannel` | `email` (E-mail) · `whatsapp` (WhatsApp) |
| `HiringCommunicationKind` | `stage_update` (Comunicação de etapa) · `dossier` (Envio do dossiê) |
| `HiringCommunicationStatus` | `draft` (Rascunho) · `sent` (Enviado ao servidor de e-mail) · `failed` (Falhou) · `copied` (Texto copiado) |
| `HiringProcessStage` | `engenharia_cargo` (Engenharia de Cargo) · `anuncio_vagas` (Anúncio de Vagas) · `analise_curriculo` (Análise de currículo) · `analise_comportamental` (Análise Comportamental) · `entrevista_presencial` (Entrevista Presencial) · `entrevista_gestor` (Entrevista com o Gestor) · `visita_empresa` (Visita à Empresa (Opcional)) · `contratacao` (Contratação) |
| `HiringVacancyStatus` | `open` (Em andamento) · `paused` (Pausada) · `filled` (Concluída) · `cancelled` (Cancelada) |
| `HiringApplicationEventType` | `added` (Incluído na vaga) · `moved` (Mudança de etapa) · `note` (Anotação) |
| `InterviewAnswerOrigin` | `ai_suggestion` (Sugestão da IA) · `human` (Revisão humana) |
| `InterviewStatus` | `queued` (Na fila) · `transcribing` (Transcrevendo áudio) · `extracting` (Gerando relatório) · `completed` (Concluída) · `failed` (Falhou) |
| `InterviewTranscriptSource` | `audio_whisper` (Áudio (transcrição pelo Whisper)) · `manual_text` (Texto colado) · `file_upload` (Arquivo TXT ou VTT) · `plaud` (Plaud (texto colado ou TXT)) |
| `LandingInterestSource` | `site` (Site) · `phone` (Telefone) · `whatsapp` (WhatsApp) · `referral` (Indicação) · `event` (Evento) · `other` (Outro) |
| `MeetingStatus` | `draft` (Rascunho) · `queued` (Na fila) · `transcribing` (Transcrevendo áudio) · `generating_minutes` (Gerando ata) · `completed` (Concluída) · `failed` (Falhou) |
| `MonthlyHighlightCategory` | `produtividade` (Produtividade) · `pontualidade` (Pontualidade) · `engajamento` (Engajamento) · `atendimento` (Atendimento) · `comercial` (Comercial) · `indicacao` (Indicação) |
| `NewsCategory` | `hr` (RH e Gestão de Pessoas) · `entrepreneurship` (Empreendedorismo e Negócios) · `accounting` (Contabilidade e Legislação) · `health` (Saúde e Bem-estar) · `trends` (Tendências e oportunidades) · `launches` (Novidades e lançamentos) · `important_dates` (Datas importantes próximas) · `events` (Eventos relevantes) |
| `PermissionAction` | `view` (Ver) · `create` (Criar) · `edit` (Editar) · `delete` (Apagar) · `validate` (Validar) |
| `PermissionModule` | `pesquisas` (Pesquisas NR1) · `planos_acao` (Planos de ação) · `denuncias` (Denúncias) · `sugestoes` (Canal de sugestões e dúvidas) · `metodologia` (Direcionamento Estratégico) · `calendario_estrategico` (Calendário estratégico) · `rhid` (RHID / Ponto) · `departamentos_cargos` (Setores e cargos) · `relatorios` (Relatórios e exportações) · `configuracoes_empresa` (Configurações da empresa) · `usuarios` (Usuários) · `capacitacao` (Capacitação) · `tarefas` (Tarefas) · `feedbacks` (Feedbacks internos) · `ferias` (Férias) · `desligamento` (Pesquisa de Desligamento) · `acompanhamento` (Acompanhamento) |
| `ProposalLostReason` | `preco` (Preço) · `timing` (Timing) · `concorrencia` (Concorrência) · `sem_retorno` (Sem retorno) · `escopo` (Escopo) · `outros` (Outros) |
| `StrategicCalendarItemKind` | `event` (Evento) · `ritual` (Ritual) · `birthday` (Aniversário) |
| `StrategicCalendarRecurrence` | `weekly` (Semanal) · `biweekly` (Quinzenal) · `monthly` (Mensal) · `annual` (Anual) |
| `StrategicCalendarSource` | `talents` (Talents) · `company` (Empresa) |
| `StrategicCalendarViewPeriod` | `two_months` (2 meses) · `three_months` (3 meses) · `quarter` (Trimestre atual) · `annual` (Ano civil atual) |
| `TalentCandidateAuditAction` | `created` (Cadastro criado) · `updated` (Cadastro alterado) · `archived` (Cadastro arquivado) · `restored` (Cadastro restaurado) · `imported_solides` (Importado da Sólides) · `attachment_uploaded` (Anexo interno enviado) · `attachment_downloaded` (Anexo interno baixado) · `attachment_deleted` (Anexo interno excluído) |
| `TaskBoardMemberRole` | `owner` · `editor` · `commenter` · `viewer` |
| `TaskCardRecurrence` | `daily` (Diariamente) · `weekly` (Semanalmente) · `monthly` (Mensalmente) · `annual` (Anualmente) |
| `TaskCardVisibility` | `internal` (Interno) · `company` (Visível à empresa) · `inherit` (Seguir a lista) |
| `TaskListVisibility` | `internal` (Interno (só Talents)) · `company` (Visível à empresa) |
| `UserRole` | `super_admin` (Administrador + nome do inquilino: «Administrador Talents», «Administrador PASSEG») · `company_admin` (Administrador da empresa) · `company_user` (Usuário da empresa) · `external_reviewer` (Revisor externo; obsoleto desde 04/12/2026, login recusado) |
| `WorkspaceType` | `talents` (Equipe Talents) · `company` (Empresa) · `external_review` (Revisão externa; obsoleto desde 04/12/2026, vínculo ignorado) |

---

## Apêndice D — Campos de formulário validados no servidor

Extraído das validações inline dos controllers (`$request->validate`). «obrig.» = obrigatório; «opc.» = opcional; «máx» = tamanho máximo (caracteres, ou KB para arquivos); «mín» = mínimo (caracteres ou valor); conjuntos entre chaves são valores aceitos. Formulários que usam Form Request (`app/Http/Requests`) ou regras em métodos privados estão descritos nos capítulos dos módulos (proposta, contas, colaboradores, destaques, regulamento, férias, desligamento, avaliações).

| Controller::método | Campos |
|--------------------|--------|
| `LandingInterestController.php::store` | name (obrig.; string; máx 255); email (obrig.; email; máx 255); phone (opc.; string; máx 40); company (opc.; string; máx 255); message (opc.; string; máx 5000); source (obrig.; lista fixa) |
| `NewsFeedController.php::__invoke` | category (opc.; lista fixa) |
| `ProfileController.php::destroy` | password (obrig.) |
| `Suggestion/PublicSuggestionController.php::store` | topic (obrig.; lista fixa); area (opc.; lista fixa); message (obrig.; string; máx 20000; mín 10); response_preference (obrig.; lista fixa); reporter_name (opc.) |
| `PurposeMap/PublicPurposeMapController.php::submit` | sector (obrig.; lista fixa); why_work (obrig.; string; mín 3); dream (obrig.; string; mín 3); pain_self (obrig.; string; mín 3); pain_sector (obrig.; string; mín 3); pain_company (obrig.; string; mín 3) |
| `Feedback/PublicFeedbackSignController.php::store` | signature_data (obrig.; string); declaration_accepted (opc.) |
| `Admin/ActionPlanAdminController.php::documentPdf` | technical_opinion (opc.; string); is_draft (opc.; boolean) |
| `Admin/ActionPlanAdminController.php::update` | technical_opinion (opc.; string); technical_opinion_file (opc.; file; máx 20480); remove_technical_opinion_file (opc.; boolean); executive_report_file (opc.; file; máx 20480); remove_executive_report_file (opc.; boolean); technical_referral_file (opc.; file; máx 20480); remove_technical_referral_file (opc.; boolean) |
| `Admin/AiSettingsController.php::update` | provider (obrig.; ∈ {openai,anthropic}); model (obrig.; string; máx 128); api_key (opc.; string; máx 4000); openai_transcription_api_key (opc.; string; máx 4000); max_tokens (obrig.; integer; máx 16000; mín 100); temperature (obrig.; numeric; máx 2; mín 0) |
| `Admin/AiSettingsController.php::test` | provider (obrig.; ∈ {openai,anthropic}); model (obrig.; string; máx 128); api_key (opc.; string; máx 4000); openai_transcription_api_key (opc.; string; máx 4000); max_tokens (obrig.; integer; máx 16000; mín 100); temperature (obrig.; numeric; máx 2; mín 0) |
| `Admin/AiSettingsController.php::testTranscription` | provider (obrig.; ∈ {openai,anthropic}); api_key (opc.; string; máx 4000); openai_transcription_api_key (opc.; string; máx 4000) |
| `Admin/CampaignAdminController.php::contract` | modality (obrig.); audience (obrig.); scope (obrig.; string; máx 2000); price_cents (opc.; integer; máx 100000000; mín 0); starts_on (opc.; date); ends_on (opc.; date); link_url (opc.; máx 500); material (opc.; file; máx 20480); responsible (opc.; string; máx 255); location (opc.; string; máx 255); event_at (opc.; date); facilitator (opc.; string; máx 255); capacity (opc.; integer; máx 100000; mín 1); attendance (opc.; integer; máx 100000; mín 0); released (opc.; boolean) |
| `Admin/CampaignAdminController.php::uncontract` | modality (obrig.); audience (obrig.) |
| `Admin/CampaignAdminController.php::updateEligible` | eligible_count (obrig.; integer; máx 1000000); eligible_source (obrig.; string; máx 255; mín 3) |
| `Admin/CampaignAdminController.php::generateInvitations` | audience (opc.); count (obrig.; integer; mín 1) |
| `Admin/CompanyController.php::lookupCnpj` | cnpj (obrig.; string) |
| `Admin/CompanyController.php::store` | name (obrig.; string; máx 255); contact_email (obrig.; email; máx 255); instagram (opc.; string; máx 255); legal_name (opc.; string; máx 255); cnpj (opc.; string; máx 18); segment (opc.; string; máx 120); activity_branch (opc.; string; máx 120); collective_bargaining_month (opc.; integer); address_street (opc.; string; máx 255); address_neighborhood (opc.; string; máx 120); address_city (opc.; string; máx 120); address_state (opc.; string; máx 2); address_zip (opc.; string; máx 12); tax_regime (opc.; string; máx 255); employee_count_estimate (opc.; integer; mín 0); plan_id (opc.); modules (opc.; lista chave => booleano); is_active (opc.; boolean); logo (opc.; file; máx 2048) |
| `Admin/CompanyController.php::update` | name (obrig.; string; máx 255); contact_email (opc.; email; máx 255); instagram (opc.; string; máx 255); legal_name (opc.; string; máx 255); cnpj (opc.; string; máx 18); segment (opc.; string; máx 120); activity_branch (opc.; string; máx 120); collective_bargaining_month (opc.; integer); address_street (opc.; string; máx 255); address_neighborhood (opc.; string; máx 120); address_city (opc.; string; máx 120); address_state (opc.; string; máx 2); address_zip (opc.; string; máx 12); tax_regime (opc.; string; máx 255); employee_count_estimate (opc.; integer; mín 0); is_active (opc.; boolean); modules (obrig. na edição, opc. no cadastro; lista chave => booleano; num inquilino restrito, chaves fora de `company_modules` são ignoradas); plan_id (opc.); logo (opc.; file; máx 2048); remove_logo (opc.; boolean); portal_slug (opc.); portal_enabled (opc.; boolean); brand_name (opc.; máx 255); brand_primary_color e brand_secondary_color (opc.; `#RRGGBB`) |
| `Admin/CompanyEmployeeController.php::lookupCep` | cep (obrig.; string; máx 16) |
| `Admin/CompanyNoticeController.php::store` | company_id (obrig.); title (obrig.; string; máx 255); body (obrig.; string; máx 5000) |
| `Admin/ComplaintCompanySelectController.php::store` | company_id (obrig.; integer) |
| `Admin/DashboardController.php::updateMonthlyGoal` | goal_reais (obrig.; numeric; mín 0) |
| `Admin/DesligamentoCompanySelectController.php::store` | company_id (obrig.; integer) |
| `Admin/FeedbackCompanySelectController.php::store` | company_id (obrig.; integer) |
| `Admin/FeriasCompanySelectController.php::store` | company_id (obrig.; integer) |
| `Admin/HiringProcessController.php::store` | company_id (obrig.); title (obrig.; string; máx 255); current_stage (opc.; lista fixa); notes (opc.; string; máx 2000); candidates_count (opc.; integer; máx 100000; mín 0) |
| `Admin/HiringProcessController.php::update` | title (obrig.; string; máx 255); notes (opc.; string; máx 2000); candidates_count (opc.; integer; máx 100000; mín 0); current_stage (obrig.; lista fixa); company_id (obrig.) |
| `Admin/HiringProcessController.php::reorder` | stage (obrig.; lista fixa); ordered_ids (obrig.; lista; mín 1); ordered_ids.* (opc.; integer) |
| `Admin/HiringProcessController.php::advance` | notes (opc.; string; máx 2000); candidates_count (opc.; integer; máx 100000; mín 0) |
| `Admin/HiringProcessController.php::storeComment` | body (obrig.; string; máx 2000) |
| `Admin/LandingInterestSubmissionController.php::index` | search (opc.; string; máx 255); source (opc.; lista fixa); qualified (opc.; lista fixa); created_from (opc.; date); created_to (opc.; date) |
| `Admin/LandingInterestSubmissionController.php::store` | name (obrig.; string; máx 255); email (obrig.; email; máx 255); phone (opc.; string; máx 40); company (opc.; string; máx 255); message (opc.; string; máx 5000); source (obrig.; lista fixa); assigned_to (opc.) |
| `Admin/LandingInterestSubmissionController.php::update` | admin_notes (opc.; string; máx 10000); is_qualified (opc.; boolean) |
| `Admin/MailSettingsController.php::update` | host (opc.; string; máx 255); port (opc.; integer; máx 65535; mín 1); encryption (opc.; lista fixa); username (opc.; string; máx 255); password (opc.; string; máx 500); from_address (opc.; email; máx 255); from_name (opc.; string; máx 255); is_enabled (opc.; boolean) |
| `Admin/MailSettingsController.php::test` | test_to (obrig.; email) |
| `Admin/Nr1OpportunityController.php::index` | origin (opc.; lista fixa); status (opc.; lista fixa) |
| `Admin/Nr1OpportunityController.php::queuePage` | origin (opc.; lista fixa); status (opc.; lista fixa); pagina (opc.; integer; mín 1) |
| `Admin/Nr1OpportunityController.php::changeStatus` | status (obrig.; lista fixa); note (opc.; string; máx 2000) |
| `Admin/Nr1OpportunityController.php::nextAction` | next_action (obrig.; string; máx 1000); next_action_at (opc.; date) |
| `Admin/PlanController.php::store` | name (obrig.; string; máx 255); max_surveys_per_year (opc.; integer; mín 0); module_ids (opc.; lista); module_ids.* (opc.); strategic_calendar_view_period (opc.; lista fixa); is_active (opc.; boolean) |
| `Admin/PlanController.php::update` | name (obrig.; string; máx 255); max_surveys_per_year (opc.; integer; mín 0); module_ids (opc.; lista); module_ids.* (opc.); strategic_calendar_view_period (opc.; lista fixa); is_active (opc.; boolean) |
| `Admin/PlatformCompanyController.php::update` | company_name (opc.; string; máx 255); company_cnpj (opc.; string; máx 32); company_address (opc.; string; máx 500); company_city_state (opc.; string; máx 255); company_phone (opc.; string; máx 64); company_email (opc.; email; máx 255); company_representative_line (opc.; string; máx 5000); company_forum_city_state (opc.; string; máx 255); company_contract_signatory_name (opc.; string; máx 255); company_contract_signatory_cpf (opc.; string; máx 32); default_payment_terms (opc.; string; máx 5000); default_prazo_dias (opc.; integer; máx 3650; mín 0) |
| `Admin/PontoEspelhoController.php::batchSchedulePreferences` | id_people (obrig.; lista; máx 500; mín 1); id_people.* (opc.; integer; mín 1); use_second_lunch_interval (obrig.; boolean) |
| `Admin/PontoEspelhoController.php::downloadReport` | guid (obrig.; string); format (obrig.; string; máx 20) |
| `Admin/PontoEspelhoController.php::storeEspelhoPdf` | guid (obrig.; string; máx 64); id_person (obrig.; integer; mín 1); ini (obrig.; string); fim (obrig.; string) |
| `Admin/PontoEspelhoController.php::startEspelhoBatch` | person_ids (obrig.; lista; máx 500; mín 1); person_ids.* (opc.; integer; mín 1); ini (obrig.; string); fim (obrig.; string); rhid_status (opc.; string; ∈ {1,2}); list_columns (opc.; lista); list_columns.* (opc.; string; máx 64); filters (opc.; lista); filters.list_company_str (opc.; lista); filters.list_company_str.* (opc.; integer); filters.list_department_str (opc.; lista); filters.list_department_str.* (opc.; integer); filters.list_cost_center_str (opc.; lista); filters.list_cost_center_str.* (opc.; integer); filters.list_person_role_str (opc.; lista); filters.list_person_role_str.* (opc.; integer); filters.list_shift_str (opc.; lista); filters.list_shift_str.* (opc.; integer) |
| `Admin/PontoPanelController.php::people` | page (opc.; integer; mín 0); maxSize (opc.; integer; máx 500; mín 1); status (opc.; integer; ∈ {1,2}) |
| `Admin/PontoPanelController.php::scheduleAdherence` | ini (obrig.; date); fim (obrig.; date); id_person (opc.; integer; mín 1) |
| `Admin/PontoPanelController.php::listJustifications` | ini (obrig.; string); fim (obrig.; string); page (opc.; integer; mín 0); maxSize (opc.; integer; máx 500; mín 1); people (opc.; lista); people.* (opc.; integer); justificationTypes (opc.; lista); justificationTypes.* (opc.; integer) |
| `Admin/PontoPanelController.php::storeJustification` | idPerson (obrig.; integer; mín 1); idJustificationType (obrig.; integer; mín 1); justificativa (obrig.; string; máx 2000); inicio (obrig.; string); fim (obrig.; string); minutesDiurno (opc.; integer; mín 0); minutesNoturno (opc.; integer; mín 0) |
| `Admin/PontoPanelController.php::updateJustification` | idPerson (obrig.; integer; mín 1); idJustificationType (obrig.; integer; mín 1); justificativa (obrig.; string; máx 2000); inicio (obrig.; string); fim (obrig.; string); minutesDiurno (opc.; integer; mín 0); minutesNoturno (opc.; integer; mín 0) |
| `Admin/PsychosocialMeasureAdminController.php::updateSuggestion` | factor_label (obrig.; string; máx 255); measure_description (obrig.; string; máx 5000); objective (opc.; string; máx 5000); expected_result (opc.; string; máx 5000); responsible_text (opc.; string; máx 255); suggested_due_date (opc.; date); suggested_due_origin (opc.; string); suggested_due_note (opc.; string; máx 2000); indicator (opc.; string; máx 255); reason (opc.; string; máx 2000) |
| `Admin/PsychosocialMeasureAdminController.php::store` | factor_label (obrig.; string; máx 255); measure_description (obrig.; string; máx 5000); evidence_basis (obrig.; string); responsible_text (opc.; string; máx 255); suggested_due_date (opc.; date); objective (opc.; string; máx 5000); expected_result (opc.; string; máx 5000); indicator (opc.; string; máx 255) |
| `Admin/PsychosocialMeasureAdminController.php::updateStatus` | status (obrig.; string) |
| `Admin/PsychosocialResultsAdminController.php::storeInternalReview` | decision (obrig.; lista fixa); note (opc.; string; máx 5000); checked_items (opc.; lista); checked_items.* (opc.; string; máx 60) |
| `Admin/ServiceMatchAdminController.php::update` | service_name (obrig.; string; máx 255); eligible_services (obrig.; string; máx 500); consultative_text (obrig.; string; máx 2000); confidence (obrig.; lista fixa); active (obrig.; boolean); commercial_owner_id (opc.; integer) |
| `Admin/SolidesCurriculumController.php::index` | page (opc.; integer; mín 1); data_inicial (opc.; string); data_final (opc.; string); view (opc.; ∈ {list,grouped}); origem_contains (opc.; string; máx 120); grupo_contains (opc.; string; máx 120) |
| `Admin/SolidesSettingsController.php::update` | base_url (obrig.; máx 255); locale (obrig.); api_token (opc.; string; máx 4000); is_enabled (opc.; boolean) |
| `Admin/SolidesSettingsController.php::test` | base_url (obrig.; máx 255); locale (obrig.); api_token (opc.; string; máx 4000) |
| `Admin/StrategicCalendarController.php::index` | kind (opc.) |
| `Admin/StrategicCalendarController.php::updateDate` | occurs_on (obrig.; date) |
| `Admin/StrategicCalendarController.php::attachmentsStore` | files (obrig.; lista; mín 1); files.* (opc.; file) |
| `Admin/SuggestionCompanySelectController.php::store` | company_id (obrig.; integer) |
| `Admin/SurveyTemplateController.php::store` | title (obrig.; string; máx 255); description (opc.; string); sections (obrig.; lista; mín 1); sections.*.title (obrig.; string; máx 255); sections.*.description (opc.; string); sections.*.questions (obrig.; lista; mín 1); sections.*.questions.*.body (obrig.; string); sections.*.questions.*.reverse_score (opc.; boolean); sections.*.questions.*.weight (opc.; numeric; máx 100; mín 0); sections.*.questions.*.response_scale (opc.; string; ∈ {frequency,agreement}) |
| `Admin/SurveyTemplateController.php::update` | title (obrig.; string; máx 255); description (opc.; string); is_active (opc.; boolean); sections (obrig.; lista; mín 1); sections.*.id (opc.; integer); sections.*.title (obrig.; string; máx 255); sections.*.description (opc.; string); sections.*.questions (obrig.; lista; mín 1); sections.*.questions.*.id (opc.; integer); sections.*.questions.*.body (obrig.; string); sections.*.questions.*.reverse_score (opc.; boolean); sections.*.questions.*.weight (opc.; numeric; máx 100; mín 0); sections.*.questions.*.response_scale (opc.; string; ∈ {frequency,agreement}) |
| `Admin/Interviews/InterviewController.php::store` | candidate_name (obrig.; string; máx 255); position_title (opc.; string; máx 255); questionnaire_id (obrig.); company_id (opc.); audio (opc.) |
| `Admin/Finance/BankAccountController.php::transfer` | from_bank_account_id (opc.) |
| `Admin/Finance/CommissionController.php::update` | notes (opc.; string; máx 2000) |
| `Admin/Finance/CommissionController.php::storePayment` | amount (obrig.; numeric); bank_account_id (opc.) |
| `Admin/Finance/InstallmentController.php::registerPayment` | status (obrig.; lista fixa) |
| `Admin/Finance/InstallmentController.php::update` | due_date (obrig.; date); amount_reais (obrig.; numeric; mín 0); method (obrig.; lista fixa); status (obrig.; lista fixa) |
| `Admin/Finance/PayableController.php::markPaid` | payment_method_id (opc.); bank_account_id (obrig.) |
| `Admin/Finance/ReceivableController.php::markPaid` | payment_method_id (opc.); bank_account_id (obrig.) |
| `Admin/Finance/SaleController.php::update` | client_name (obrig.; string; máx 255); client_cnpj (opc.; string; máx 18); client_email (opc.; email; máx 255); client_phone (opc.; string; máx 32); seller_id (opc.; integer); sold_at (obrig.; date); notes (opc.; string; máx 2000) |
| `Admin/Finance/SaleController.php::storeManual` | client_name (obrig.; string; máx 255); client_cnpj (opc.; string; máx 18); client_email (opc.; email; máx 255); client_phone (opc.; string; máx 32); seller_id (opc.; integer); total_reais (obrig.; numeric; mín 0); payment_method (obrig.; lista fixa); installments_count (opc.) |
| `Admin/Finance/SaleController.php::store` | payment_method (opc.) |
| `Admin/Tasks/BoardActivationController.php::store` | company_id (obrig.); board_name (opc.; string; máx 255) |
| `Admin/Tasks/ProcessTemplateController.php::store` | name (obrig.; string; máx 255); description (opc.; string); cover_color (opc.; string; máx 32); is_active (opc.; boolean) |
| `Admin/Tasks/ProcessTemplateController.php::update` | name (obrig.; string; máx 255); slug (obrig.; string; máx 255); description (opc.; string); cover_color (opc.; string; máx 32); is_active (opc.; boolean) |
| `Admin/Tasks/TaskBoardAttachmentController.php::store` | file (opc.) |
| `Admin/Tasks/TaskBoardCardController.php::store` | title (obrig.; string; máx 255); description (opc.; string); visibility (obrig.; ∈ {internal,company,inherit}); company_id (opc.); position (opc.; numeric); start_date (opc.; date); due_date (opc.; date); recurrence (opc.; string); recurrence_ends_on (opc.; date) |
| `Admin/Tasks/TaskBoardCardController.php::update` | complete (obrig.; boolean); title (opc.; string; máx 255); description (opc.; string); visibility (opc.; ∈ {internal,company,inherit}); company_id (opc.); position (opc.; numeric); start_date (opc.; date); due_date (opc.; date); recurrence (opc.; string); recurrence_ends_on (opc.; date); completed_at (opc.; date); cover_color (opc.; string; máx 32); member_ids (opc.; lista); member_ids.* (opc.; integer); label_ids (opc.; lista); label_ids.* (opc.; integer) |
| `Admin/Tasks/TaskBoardCardController.php::move` | list_id (obrig.); position (obrig.; numeric) |
| `Admin/Tasks/TaskBoardChecklistController.php::store` | name (obrig.; string; máx 255); position (opc.; numeric); items (opc.; lista); items.* (obrig.; string; máx 2000) |
| `Admin/Tasks/TaskBoardChecklistController.php::update` | name (opc.; string; máx 255); is_completed (opc.; boolean) |
| `Admin/Tasks/TaskBoardChecklistController.php::reorder` | checklist_ids (obrig.; lista; mín 1); checklist_ids.* (opc.; integer) |
| `Admin/Tasks/TaskBoardChecklistItemController.php::store` | text (obrig.; string; máx 2000); description (opc.; string; máx 5000); position (opc.; numeric); due_date (opc.; date); assignee_user_id (opc.) |
| `Admin/Tasks/TaskBoardChecklistItemController.php::update` | text (opc.; string; máx 2000); description (opc.; string; máx 5000); position (opc.; numeric); is_completed (opc.; boolean); due_date (opc.; date); assignee_user_id (opc.) |
| `Admin/Tasks/TaskBoardChecklistItemController.php::reorder` | item_ids (obrig.; lista; mín 1); item_ids.* (opc.; integer) |
| `Admin/Tasks/TaskBoardCommentController.php::store` | body (obrig.; string; máx 10000); mentioned_user_ids (opc.; lista); mentioned_user_ids.* (opc.; integer) |
| `Admin/Tasks/TaskBoardController.php::store` | name (obrig.; string; máx 255); description (opc.; string; máx 2000); cover_color (opc.; string; máx 32) |
| `Admin/Tasks/TaskBoardController.php::reorder` | scope (obrig.; lista fixa); board_ids (obrig.; lista; mín 1); board_ids.* (opc.; integer) |
| `Admin/Tasks/TaskBoardController.php::update` | name (obrig.; string; máx 255); description (opc.; string); cover_color (opc.; string; máx 32) |
| `Admin/Tasks/TaskBoardController.php::shareCards` | company_id (obrig.; integer) |
| `Admin/Tasks/TaskBoardLabelController.php::store` | name (opc.; string; máx 120); color (obrig.; string; máx 32); position (opc.; numeric) |
| `Admin/Tasks/TaskBoardLabelController.php::update` | name (opc.; string; máx 120); color (opc.; string; máx 32); position (opc.; numeric) |
| `Admin/Tasks/TaskBoardListController.php::store` | name (obrig.; string; máx 255); visibility (obrig.; ∈ {internal,company}); allow_company_drop_in (opc.; boolean); position (opc.; numeric); color (opc.; string; máx 32) |
| `Admin/Tasks/TaskBoardListController.php::update` | name (opc.; string; máx 255); visibility (opc.; ∈ {internal,company}); allow_company_drop_in (opc.; boolean); position (opc.; numeric); color (opc.; string; máx 32) |
| `Admin/Tasks/TaskBoardMemberController.php::store` | user_id (obrig.; integer); role (opc.; lista fixa) |
| `Admin/Tasks/TemplateCardController.php::store` | title (obrig.; string; máx 255); description (opc.; string); default_visibility (obrig.; ∈ {internal,company,inherit}); default_due_offset_days (opc.; integer; máx 3650; mín 0); position (opc.; numeric) |
| `Admin/Tasks/TemplateCardController.php::update` | title (opc.; string; máx 255); description (opc.; string); default_visibility (opc.; ∈ {internal,company,inherit}); default_due_offset_days (opc.; integer; máx 3650; mín 0); position (opc.; numeric) |
| `Admin/Tasks/TemplateListController.php::store` | name (obrig.; string; máx 255); default_visibility (obrig.; ∈ {internal,company}); allow_company_drop_in (opc.; boolean); position (opc.; numeric) |
| `Admin/Tasks/TemplateListController.php::update` | name (opc.; string; máx 255); default_visibility (opc.; ∈ {internal,company}); allow_company_drop_in (opc.; boolean); position (opc.; numeric) |
| `Admin/Meetings/MeetingController.php::store` | title (obrig.; string; máx 255); company_id (opc.); participants_text (opc.; string; máx 5000) |
| `Admin/Meetings/MeetingController.php::storeAudio` | audio (opc.) |
| `Admin/Meetings/MeetingController.php::updateMinutes` | minutes_text (obrig.; string; máx 100000) |
| `Admin/Commercial/ContractController.php::store` | template_id (opc.) |
| `Admin/Commercial/PreviewController.php::calculate` | employee_count (obrig.; integer; máx 100000; mín 0); commission_percent (opc.; numeric; máx 100; mín 0); catalog_products (opc.; lista); catalog_products.*.product_id (obrig.; integer); catalog_products.*.enabled (opc.; boolean); catalog_products.*.modality (opc.; string; máx 64); catalog_products.*.salary_cents (opc.; integer; mín 0); catalog_products.*.rate_mode (opc.; string; máx 16); catalog_products.*.units (opc.; numeric; máx 100000; mín 0); catalog_products.*.custom_cents (opc.; integer; mín 0); catalog_products.*.adjustment (opc.; string; máx 16); catalog_products.*.discount_type (opc.; string; máx 16); catalog_products.*.discount_percent (opc.; numeric; máx 100; mín 0); catalog_products.*.discount_value_cents (opc.; integer; mín 0) |
| `Admin/Commercial/ProposalController.php::index` | search (opc.; string; máx 255); seller_id (opc.; integer); status (opc.; lista fixa) |
| `Admin/Commercial/ProposalController.php::updateStatus` | status (obrig.; lista fixa) |
| `Admin/Commercial/ProposalController.php::updateNotes` | notes (opc.; string; máx 2000) |
| `Admin/Commercial/ProposalController.php::storeExtraCommission` | user_id (obrig.; integer); notes (opc.; string; máx 500) |
| `Admin/Commercial/SettingsController.php::update` | default_commission_percent (opc.; numeric; máx 100; mín 0); pdf_validade_dias (opc.; integer; máx 365; mín 1); pdf_observacoes (opc.; string; máx 2000); pdf_aceite_texto (opc.; string; máx 1000); pdf_descricoes_servicos (opc.; lista); pdf_descricoes_servicos.* (opc.; string; máx 10000); pdf_condicoes_pagamento (opc.; string; máx 5000); pdf_texto_encerramento (opc.; string; máx 5000); company_name (opc.; string; máx 255); company_cnpj (opc.; string; máx 32); company_address (opc.; string; máx 500); company_city_state (opc.; string; máx 255); company_phone (opc.; string; máx 64); company_email (opc.; email; máx 255); company_representative_line (opc.; string; máx 5000); company_forum_city_state (opc.; string; máx 255); company_contract_signatory_name (opc.; string; máx 255); company_contract_signatory_cpf (opc.; string; máx 32); default_payment_terms (opc.; string; máx 5000); default_prazo_dias (opc.; integer; máx 3650; mín 0); zapsign_api_token (opc.; string; máx 8192); zapsign_api_base_url (opc.; string; máx 255); zapsign_send_automatic_email (opc.; boolean) |
| `Auth/NewPasswordController.php::store` | token (obrig.); email (opc.); password (obrig.) |
| `Auth/PasswordController.php::update` | current_password (obrig.); password (obrig.) |
| `Auth/PasswordResetLinkController.php::store` | email (opc.) |
| `Auth/RegisteredUserController.php::store` | name (opc.); email (opc.); password (obrig.) |
| `Auth/WorkspaceSelectionController.php::store` | workspace_id (obrig.; integer) |
| `Client/AcompanhamentoController.php::store` | title (obrig.; string; máx 255); current_stage (opc.; lista fixa); notes (opc.; string; máx 2000); candidates_count (opc.; integer; máx 100000; mín 0) |
| `Client/AcompanhamentoController.php::update` | title (obrig.; string; máx 255); notes (opc.; string; máx 2000); candidates_count (opc.; integer; máx 100000; mín 0); current_stage (obrig.; lista fixa) |
| `Client/AcompanhamentoController.php::reorder` | stage (obrig.; lista fixa); ordered_ids (obrig.; lista; mín 1); ordered_ids.* (opc.; integer) |
| `Client/AcompanhamentoController.php::advance` | notes (opc.; string; máx 2000); candidates_count (opc.; integer; máx 100000; mín 0) |
| `Client/AcompanhamentoController.php::storeComment` | body (obrig.; string; máx 2000) |
| `Client/ActionPlanController.php::updateItem` | responsible_name (opc.; string; máx 255); due_date (opc.; date); status (obrig.; ∈ {pending,in_progress,done}) |
| `Client/ActionPlanMeasureController.php::confirm` | responsible_user_id (opc.; integer); responsible_text (opc.; string; máx 255); due_date (obrig.; date); reason (opc.; string; máx 2000) |
| `Client/ActionPlanMeasureController.php::adjust` | responsible_user_id (opc.; integer); responsible_text (opc.; string; máx 255); due_date (obrig.; date); reason (obrig.; string; máx 2000) |
| `Client/ActionPlanMeasureController.php::replan` | due_date (obrig.; date); reason (obrig.; string; máx 2000) |
| `Client/ActionPlanMeasureController.php::storeEvidence` | description (obrig.; string; máx 2000); file (opc.; file; máx 20480) |
| `Client/ActionPlanMeasureController.php::recordEffectiveness` | note (obrig.; string; máx 5000); result (obrig.; string); checked_at (opc.; date) |
| `Client/ComplaintController.php::updateStatus` | status (obrig.; string; ∈ {new,under_review,resolved,archived}) |
| `Client/ComplaintController.php::storeMessage` | content (obrig.; string; máx 10000; mín 5) |
| `Client/DepartmentController.php::store` | name (obrig.; string; máx 255) |
| `Client/DepartmentController.php::update` | name (obrig.; string; máx 255) |
| `Client/DocumentsController.php::confirmPgrIntegration` | evidence (obrig.; file; máx 20480); note (opc.; string; máx 2000) |
| `Client/ImportController.php::departments` | file (obrig.; file) |
| `Client/MethodologySurveyController.php::store` | methodology_form_template_id (obrig.); title (obrig.; string; máx 255); status (opc.; string; ∈ {active,draft,closed}); starts_at (opc.; date); ends_at (opc.; date); collect_email (opc.; boolean) |
| `Client/MethodologySurveyController.php::update` | title (obrig.; string; máx 255); status (obrig.; string; ∈ {active,draft,closed}); starts_at (opc.; date); ends_at (opc.; date); collect_email (opc.; boolean) |
| `Client/PositionController.php::store` | name (obrig.; string; máx 255) |
| `Client/PositionController.php::update` | name (obrig.; string; máx 255) |
| `Client/RhidApiController.php::listJustifications` | ini (obrig.; string); fim (obrig.; string); page (opc.; integer; mín 0); maxSize (opc.; integer; máx 500; mín 1); companies (opc.; lista); companies.* (opc.; integer); costcenters (opc.; lista); costcenters.* (opc.; integer); departments (opc.; lista); departments.* (opc.; integer); personroles (opc.; lista); personroles.* (opc.; integer); people (opc.; lista); people.* (opc.; integer); shifts (opc.; lista); shifts.* (opc.; integer); justificationTypes (opc.; lista); justificationTypes.* (opc.; integer) |
| `Client/RhidApiController.php::storeJustification` | idPerson (obrig.; integer; mín 1); idJustificationType (obrig.; integer; mín 1); justificativa (obrig.; string; máx 2000); inicio (obrig.; string); fim (obrig.; string); minutesDiurno (opc.; integer; mín 0); minutesNoturno (opc.; integer; mín 0) |
| `Client/RhidApiController.php::massJustification` | idJustificationType (obrig.; integer); justificativa (obrig.; string); inicio (obrig.; string); fim (obrig.; string); minutesDiurno (opc.; integer); minutesNoturno (opc.; integer); selectedIdPerson (obrig.; lista; mín 1); selectedIdPerson.* (opc.; integer) |
| `Client/RhidApiController.php::personBankHours` | date (obrig.); companies (opc.; integer); costcenters (opc.; integer); departments (opc.; integer); people (opc.; lista); people.* (opc.; integer); personroles (opc.; integer) |
| `Client/RhidApiController.php::allPersonBankHours` | date (obrig.); listPageSize (opc.; integer; máx 500; mín 1); bankChunk (opc.; integer; máx 200; mín 1) |
| `Client/RhidApiController.php::listPeople` | page (opc.; integer; mín 0); maxSize (opc.; integer; máx 500; mín 1); status (opc.; integer; ∈ {1,2}) |
| `Client/RhidApiController.php::listDepartments` | page (opc.; integer; mín 0); maxSize (opc.; integer; máx 500; mín 1) |
| `Client/RhidApiController.php::listPersonRoles` | page (opc.; integer; mín 0); maxSize (opc.; integer; máx 500; mín 1) |
| `Client/RhidApiController.php::batchPersonSchedulePreferences` | id_people (obrig.; lista; máx 500; mín 1); id_people.* (opc.; integer; mín 1); use_second_lunch_interval (obrig.; boolean) |
| `Client/RhidApiController.php::updatePersonSchedulePreference` | use_second_lunch_interval (obrig.; boolean) |
| `Client/RhidApiController.php::massPersonShift` | *.idPerson (obrig.; integer); *.idShift (obrig.; integer); *.startStr (obrig.; string); *.endStr (obrig.; string) |
| `Client/RhidApiController.php::downloadReport` | guid (obrig.; string); format (obrig.; string; máx 20) |
| `Client/RhidApiController.php::exportAfd` | tipo (obrig.; string; ∈ {afd,afd671}); ini (obrig.); fim (obrig.); idCompany (opc.; integer); idDepartament (opc.; integer); idCostCenter (opc.; integer); idPerson (opc.; integer); body (opc.; string) |
| `Client/RhidApiController.php::espelhoScheduleAdherence` | ini (obrig.; date); fim (obrig.; date); id_person (opc.; integer; mín 1) |
| `Client/RhidApiController.php::espelhoMonthlyCompliance` | ini (obrig.; date); fim (obrig.; date) |
| `Client/RhidApiController.php::espelhoScheduleAdherenceMarks` | ini (obrig.; date); fim (obrig.; date); id_person (obrig.; integer; mín 1) |
| `Client/RhidApiController.php::storeDevice` | name (obrig.; string; máx 255); deviceType (opc.; string; máx 100); ipAddress (opc.; string; máx 45); port (opc.; integer; máx 65535; mín 1); serialNumber (opc.; string; máx 100); active (opc.; boolean); idTimezone (opc.; integer) |
| `Client/RhidApiController.php::updateDevice` | id (obrig.; integer; mín 1); name (obrig.; string; máx 255); deviceType (opc.; string; máx 100); ipAddress (opc.; string; máx 45); port (opc.; integer; máx 65535; mín 1); serialNumber (opc.; string; máx 100); active (opc.; boolean); idTimezone (opc.; integer) |
| `Client/RhidApiController.php::storeEspelhoPdf` | guid (obrig.; string; máx 64); id_person (obrig.; integer; mín 1); ini (obrig.; string); fim (obrig.; string) |
| `Client/RhidApiController.php::startEspelhoBatch` | person_ids (obrig.; lista; máx 500; mín 1); person_ids.* (opc.; integer; mín 1); ini (obrig.; string); fim (obrig.; string); rhid_status (opc.; string; ∈ {1,2}); list_columns (opc.; lista); list_columns.* (opc.; string; máx 64); filters (opc.; lista); filters.list_company_str (opc.; lista); filters.list_company_str.* (opc.; integer); filters.list_department_str (opc.; lista); filters.list_department_str.* (opc.; integer); filters.list_cost_center_str (opc.; lista); filters.list_cost_center_str.* (opc.; integer); filters.list_person_role_str (opc.; lista); filters.list_person_role_str.* (opc.; integer); filters.list_shift_str (opc.; lista); filters.list_shift_str.* (opc.; integer) |
| `Client/StrategicCalendarController.php::toggleCompletion` | occurs_on (obrig.; date); completed (opc.; boolean) |
| `Client/StrategicCalendarController.php::toggleTaskCompletion` | completed (opc.; boolean) |
| `Client/SuggestionController.php::updateStatus` | status (obrig.; lista fixa) |
| `Client/SurveyAudienceController.php::update` | enabled (obrig.; boolean); opens_at (opc.; date); closes_at (opc.; date) |
| `Client/SurveyController.php::store` | survey_template_id (obrig.); title (obrig.; string; máx 255); starts_at (opc.; date); ends_at (opc.; date); status (opc.; string; ∈ {draft,active,closed}); min_group_size (opc.; integer; máx 1000) |
| `Client/SurveyController.php::update` | title (obrig.; string; máx 255); starts_at (opc.; date); ends_at (opc.; date); status (obrig.; ∈ {draft,active,closed}); min_group_size (opc.; integer; máx 1000) |
| `Client/UserController.php::store` | name (obrig.; string; máx 255); email (opc.) |
| `Client/UserController.php::update` | name (obrig.; string; máx 255); email (obrig.; email; máx 255); is_active (opc.; boolean); permissions (opc.; lista); permissions.*.module (obrig.; lista fixa); permissions.*.action (obrig.; lista fixa) |
| `Client/Feedback/FeedbackSessionController.php::store` | employee_name (obrig.; string; máx 255); employee_email (opc.; email; máx 255); feedback_template_id (opc.); leader_user_id (obrig.); scheduled_at (obrig.; date); next_alignment_at (opc.; date); title (opc.; string; máx 255) |
| `Client/Feedback/FeedbackSessionController.php::update` | scheduled_at (opc.; date); next_alignment_at (opc.; date); answers (opc.; lista); section_extras (opc.; lista); section_extras.*.question (opc.; string; máx 500); section_extras.*.answer (opc.; string; máx 10000); submit_for_signature (opc.; boolean) |
| `Client/Tasks/CardAttachmentController.php::store` | file (opc.) |
| `Client/Tasks/CardChecklistItemController.php::update` | text (opc.; string; máx 2000); description (opc.; string; máx 5000); is_completed (opc.; boolean); position (opc.; numeric) |
| `Client/Tasks/CardCommentController.php::store` | body (obrig.; string; máx 10000); mentioned_user_ids (opc.; lista); mentioned_user_ids.* (opc.; integer) |
| `Client/Tasks/CardController.php::update` | title (opc.; string; máx 255); description (opc.; string); position (opc.; numeric); start_date (opc.; date); due_date (opc.; date); completed_at (opc.; date) |
| `Client/Tasks/CardMoveController.php::store` | list_id (obrig.); position (obrig.; numeric) |
| `Complaint/PublicComplaintController.php::store` | category (obrig.; string; ∈ {assedio_moral,assedio_sexual,discriminacao,corrupcao,seguranca,outros}); description (obrig.; string; máx 20000; mín 20); is_anonymous (obrig.; boolean); reporter_name (opc.; string; máx 255); reporter_email (opc.; email; máx 255); department_id (opc.); reporter_name (obrig.; string; máx 255); reporter_email (obrig.; email; máx 255) |
| `Complaint/PublicComplaintController.php::trackLookup` | protocol (obrig.; string; máx 32) |
| `Complaint/PublicComplaintController.php::reporterMessage` | content (obrig.; string; máx 10000; mín 5) |
| `Offboarding/PublicExitInterviewController.php::submit` | answers (opc.; lista) |

---

## Apêndice E — Mapa de arquivos de referência

| Assunto | Caminho |
|---------|---------|
| Regras para o agente | `CLAUDE.md`, `.cursor/rules/*.mdc` |
| Rotas | `routes/web.php`, `auth.php`, `admin.php`, `client.php`, `nr1.php`, `external-review.php`, `survey.php`, `complaint.php`, `suggestion.php`, `feedback.php`, `offboarding.php`, `purpose-map.php`, `client-evaluation.php`, `methodology.php` |
| Carregamento de rotas, middlewares e agendamentos | `bootstrap/app.php` |
| Permissões | `app/Enums/AdminPermissionModule.php`, `PermissionModule.php`, `PermissionAction.php`; `app/Http/Middleware/EnsureAdminPermission.php`, `EnsureModulePermission.php` |
| Módulos por empresa | `app/Models/Company.php` (`hasModuleEnabled`), `Module.php`, `Plan.php` |
| Workspaces e portal | `app/Support/WorkspaceManager.php`, `CompanyPortal.php`, `AdminHomeResolver.php` |
| Home do admin | `app/Support/Admin/AdminHomeDashboardBuilder.php`, `resources/js/Pages/Admin/Dashboard.vue` |
| Painel NR-1 | `app/Support/Nr1Shell/*`, `app/Http/Controllers/Nr1/*`, `resources/js/Pages/Nr1/Section.vue`, `resources/js/Pages/Nr1/Companies.vue`, `resources/js/Components/Nr1Shell/*` |
| NR-1 cálculo e privacidade | `app/Services/SurveyResultCalculator.php`, `app/Support/Nr1Scoring.php`, `Nr1PooledItemScore.php`, `Nr1GroupPrivacy.php`, `Nr1BandLabels.php`, `SurveyPublicationGate.php`, `config/nr1.php` |
| NR-1 documentos e revisão | `app/Services/Psychosocial/*`, `app/Services/ExecutiveBrief*.php`, `app/Services/PsychosocialDashboardBuilder.php` |
| NR-1 campanha, jornada, soluções, oportunidades | `app/Services/Nr1/*`, `app/Support/Nr1ServiceCards.php`, `Nr1Orientation.php` |
| Instrumento V11 | `database/seeders/Talents39InstrumentData.php`, `app/Console/Commands/Nr1ImportInstrumentV11Command.php` |
| Requisitos da V11 | `docs/nr1-v11/CADERNO_NR1_V11.md`, `Talents_NR1_V11_Aprovacao_Final.html` |
| Comercial | `app/Services/Commercial/*`, `app/Support/Commercial/*`, `app/Actions/Commercial/*` |
| Financeiro | `app/Support/Finance/*`, `app/Actions/Finance/*`, `app/Http/Controllers/Admin/Finance/*` |
| RHID | `app/Services/Rhid/*`, `tools/rhid-espelho-parser/` |
| IA | `app/Services/Interview/*`, `Meeting/*`, `Nr1AiAnalyzer.php`, `PurposeMapThemeAnalyzer.php` |
| Avisos | `app/Actions/Notices/*`, `app/Support/Notices/*` |
| Menus | `resources/js/Layouts/AdminLayout.vue`, `ClientLayout.vue`; sub-navegação do NR-1 em `Components/Nr1Shell/Nr1SubNav.vue` |
| Detalhe da empresa | `resources/js/Pages/Admin/Companies/Show.vue` |
| Infra | `docker-compose.yml`, `docker-compose.prod.yml`, `docker/` |
| Checklists e demo | `SMOKE_CHECKLIST.md`, `USUARIOS_DEMO.md` |
