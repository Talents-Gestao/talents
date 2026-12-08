# Inquilino PASSEG — diagnóstico e plano

> **Superado em 08/12/2026:** a gestão decidiu banco único com separação por `tenant_key` (sem `talents_passeg`). O que vale está no PRD 2.7 e em [progresso.md](progresso.md); este diagnóstico fica como histórico.

Data: 07/12/2026. Base: `main` em `9def96d9` (após os PRs #192, #193 e #194).
Decisão da gestão de 07/12/2026: a PASSEG ganha um admin próprio, white-label, em `https://talentsgestao.com/passeg`, com todas as funcionalidades do `/admin`, portal e NR-1 para os clientes dela, isolamento total nos dois sentidos, catálogos próprios (nascem como cópia dos da Talents) e e-mails e documentos com a marca da PASSEG (principal `#1B2A4A`, secundária `#93C983`). A PASSEG continua cliente da Talents (`/entrar/passeg` fica intacto). O desenho deve admitir um segundo parceiro.

## Números que pesam na decisão

| Item | Quantidade | Fonte |
|------|-----------:|-------|
| Tabelas criadas por migration | ~190 | `database/migrations` (201 arquivos) |
| Models | 158 | `app/Models` |
| Chamadas `DB::table/select/statement/raw/...` (SQL fora do Eloquent) | 121 | `app/` (inclui o ledger de contas a receber em SQL) |
| Rotas | ~430 admin, ~195 portal, 12 NR-1, ~60 demais | `routes/*.php` |
| Uso de `Storage::disk('local')` | 60 | `app/` |
| Jobs / comandos agendados | 11 jobs, 4 agendamentos | `app/Jobs`, `bootstrap/app.php` |
| Configurações globais gravadas no banco | `ai_settings`, `mail_settings`, `solides_settings`, `commercial_settings`, `admin_dashboard_settings` | `app/Models` |
| Ocorrências da palavra «Talents» | ~280 em `resources/js` (127 arquivos), ~320 em `app/`, 27 views Blade | grep |

Em produção, o Postgres roda no mesmo stack do Compose (`docker-compose.prod.yml`, volume `talents_pgdata`) com o usuário criado pela imagem oficial (superusuário do servidor); Redis, fila (`queue:work`) e scheduler (`schedule:work`) são um contêiner cada; o `entrypoint.sh` roda `migrate --force`, três seeders, `config:cache` e `route:cache`.

## 1. Arquitetura

| Critério | A) mesmo banco + `tenant_id` | B) mesmo código e deploy, banco por inquilino (escolhido pelo prefixo `/passeg`) | C) instância separada atrás de `/passeg` no proxy |
|---|---|---|---|
| Isolamento | **Por disciplina**: cada uma das ~190 tabelas, 121 consultas em SQL cru, relatórios, exportações, contagens de validação (`unique`, `exists`) e jobs precisa filtrar. Um esquecimento vaza dado. | **Por construção**: a conexão do inquilino aponta para outro banco; uma consulta esquecida simplesmente não acha o dado do outro lado. Os riscos ficam concentrados em poucos pontos compartilhados (Redis, disco, fila, cookies), cobertos por teste. | Por construção (processos, banco, disco e Redis separados). |
| Sessão e cookies | Mesmo cookie; o inquilino teria de ir na sessão. | Cookie próprio (`talents-passeg-session`, path `/passeg`), prefixo de cache/sessão próprio no Redis e chave de criptografia derivada por inquilino: o cookie de um lado não decifra no outro. | Cookie com path `/passeg`; `APP_KEY` próprio. |
| Storage e uploads | Mesma pasta; caminho por inquilino em cada upload. | Raiz do disco `local` e `public` por inquilino (`storage/app/tenants/passeg/...`), trocada na configuração. | Volume próprio. |
| Filas, jobs, scheduler, comandos | Cada job e comando teria de carregar e respeitar o `tenant_id`. | Um único worker: o payload do job leva o inquilino e o worker troca o contexto antes de executar. Scheduler roda cada comando em cada inquilino (`tenants:run`). | Worker e scheduler próprios (mais dois contêineres). |
| Cache | Prefixo por inquilino em todas as chaves. | Prefixo por inquilino na configuração (`talents-passeg-cache-`). | Redis/prefixo próprio. |
| E-mails | SMTP global hoje; viraria por inquilino em código. | `mail_settings` e `ai_settings` já ficam no banco: cada inquilino tem os seus, sem código novo. Marca no layout por inquilino. | Idem B. |
| Migrations | Uma rodada, mas **migration pesada no banco da Talents** (coluna + índice + backfill em ~190 tabelas com dados reais). | `tenants:migrate` roda as mesmas migrations em cada banco; o banco da Talents não muda. | Um deploy por instância. |
| Deploy e manutenção | Um deploy. | Um deploy, uma imagem, um worker. Passo extra: criar o banco do inquilino uma vez e migrar todos os bancos a cada deploy. | Dois apps no Coolify, duas imagens/ambientes, duas filas, duas versões para manter em sincronia; o proxy precisa reescrever o prefixo. |
| Impacto em produção para a Talents | Alto (migration em todas as tabelas, risco de regressão em todo o sistema). | Baixo: o contexto padrão é a Talents com a mesma conexão, cookies, disco e cache de hoje. | Baixo no app; médio na infra (proxy e roteamento). |
| Segundo parceiro | Mais um valor de `tenant_id`. | Mais uma entrada em `config/tenants.php` e um banco. | Mais uma instância inteira. |
| Esforço | Muito alto (meses, com auditoria de cada consulta). | Médio (núcleo de contexto + adaptação de caminhos, marca e catálogos). | Médio no app, alto na operação, e depende inteiramente do Murilo. |

**Recomendação: B, com implementação própria (sem `stancl/tenancy`).** Isola por construção, não toca no banco nem nas URLs da Talents e mantém um único deploy. A implementação própria é pequena para dois inquilinos e evita uma dependência que reescreve bootstrap, filas e cache de forma ampla. A identificação é por prefixo de caminho, feita no começo da requisição: `/passeg/admin/...` vira, para o Laravel, uma aplicação montada no subdiretório `/passeg` (base path), então as mesmas rotas, os mesmos nomes de rota, o Ziggy e os `url()`/`route()` passam a gerar `/passeg/...` sem duplicar uma linha de rota.

## 2. Rotas e autenticação

- **Reaproveitamento sem duplicar:** o middleware global `IdentifyTenant` (e o provider, nas requisições reais) detecta o prefixo `/passeg`, marca a requisição com base path `/passeg` e troca o contexto. O roteador recebe `/admin/...`, `/client/...`, `/nr1/...`; os nomes de rota (`admin.dashboard`, `client.dashboard`…) continuam os mesmos e o Ziggy recebe `url = https://talentsgestao.com/passeg`. `URL::forceRootUrl` passa a ser `APP_URL + /passeg` no inquilino (também na fila e nos comandos), então links absolutos em e-mails e PDFs saem com `/passeg`. Assets (`/build`) continuam na raiz (`app.asset_url = APP_URL`).
- **Caminhos fixos no front-end:** 10 ocorrências de `'/admin/'`, `'/client/'`, `'/nr1'`, `'/login'` em `AdminLayout.vue`, `ClientLayout.vue`, `nr1SubNav.js`, `TeamVoice/Index.vue` e `navigationHistory.js` comparam `page.url` (que inclui o prefixo). Passam a usar um helper que remove o base path.
- **Login próprio:** `/passeg/login` é a mesma tela de login, sobre o banco da PASSEG. Usuários, senhas, MFA, convites e redefinição de senha são do banco do inquilino: uma conta da Talents não existe na PASSEG e vice-versa, mesmo com o mesmo e-mail.
- **Perfis:** os mesmos. No banco da PASSEG, o «workspace `talents`» (identificador interno) é a equipe interna da PASSEG; Owner do inquilino = `is_owner` nesse vínculo; Usuários com a matriz `admin_user_permissions`. Os rótulos visíveis passam a usar o nome do inquilino.
- **Primeiro Owner:** comando `tenants:create-owner passeg --name= --email=` cria o usuário `super_admin` com vínculo Owner e envia o convite (link de definição de senha em `/passeg/...`). Rodado uma vez em produção pelo Murilo.
- **Portal dos clientes da PASSEG:** `/passeg/entrar/{slug}` (o `CompanyPortal` atual, no banco da PASSEG). Públicas por token também ganham o prefixo (`/passeg/pesquisa/...`, `/passeg/nr1/jornada/...`).
- **Conflitos:** nenhuma rota atual começa com `/passeg` (verificado em `routes/`). `/entrar/passeg` é rota da Talents (portal da PASSEG cliente) e não muda: só `/passeg` e `/passeg/...` são do inquilino. Um slug de portal `passeg` dentro do inquilino seria `/passeg/entrar/passeg`, sem conflito. A landing (`/`, `/nr-1`…) não existe no inquilino: `/passeg` e `/passeg/` levam ao login.

## 3. Dados e catálogos

**Tudo o que está no banco é do inquilino** (o banco é dele). Não há dado global de aplicação que precise ser compartilhado: `migrations`, `jobs`/`failed_jobs`, `cache`, `sessions`, `password_reset_tokens` existem em cada banco e cada um cuida dos seus. Nada muda nas tabelas na opção B; nenhuma coluna nova é necessária para isolar.

| Grupo | Tabelas | No inquilino |
|---|---|---|
| Configurações do sistema | `ai_settings`, `mail_settings`, `solides_settings`, `commercial_settings`, `admin_dashboard_settings` | Próprias. A PASSEG configura SMTP, remetente, chaves de IA e Whisper e Sólides na Configuração · Geral dela. |
| Catálogos (nascem como cópia) | `plans`, `modules`, `module_plan`; `survey_templates` (+ seções, perguntas), `survey_method_versions`, `survey_instrument_versions`; `methodology_form_templates` (+ seções, perguntas); `feedback_templates` (+ versões, seções, perguntas); `interview_questionnaires` (+ seções, perguntas); `strategic_calendar_items` (+ anexos); `commercial_products`, `commercial_contract_templates`, `commercial_processes`; `task_process_templates`, `task_template_lists`, `task_template_cards`; `nr1_trainings`, `nr1_orientation_videos`; `finance_payment_methods` | Copiados da Talents na criação (`tenants:copy-catalogs passeg`), depois independentes. A cópia lê o banco da Talents e só escreve no da PASSEG. |
| Catálogos em código | Frases do dia (`App\Support\MetamorfoseDailyQuote`), instrumento V11 (`Talents39InstrumentData`), HSE-IT | Frases do dia viram tabela editável (`daily_quotes`) semeada com as atuais nos dois bancos; instrumentos continuam vindo do seeder/importação. |
| Dados operacionais | empresas, usuários, campanhas, respostas, documentos, comercial, financeiro, tarefas, RHID, feedbacks, denúncias… | Começam vazios. |

**Configurações por inquilino:** SMTP e remetente (`mail_settings`), IA e Whisper (`ai_settings`), Sólides (`solides_settings`) ficam no banco: já são por inquilino. A **marca** (nome, razão social, cores, logo, site, e-mail de contato) tem padrão em `config/tenants.php` e é editável pelo Owner numa tabela `tenant_brand` do próprio banco (fase E). O registro do inquilino (caminho, banco) fica em `config/tenants.php`, no código: não há variável de ambiente nova.

## 4. Marca, e-mails e documentos

- **Telas:** o `app.blade.php` já injeta `BrandTheme::rootCss()` nas páginas do portal. No inquilino, a marca padrão passa a ser a dele em **todas** as páginas (admin, portal, NR-1, login, públicas), e a marca de cada empresa cliente da PASSEG continua sobrepondo no portal dela. `theme-color` e `og:site_name` seguem a marca.
- **Inventário de pontos fixos** (passam a ler `TenantBrand`):

| Arquivo:linha | O que está fixo |
|---|---|
| `resources/views/components/email/layout.blade.php:2,35,49-51` | título «Talents», `images/logo.png`, «Talents Gestão de Pessoas», rodapé «sistema Talents», cor `#632a7e` |
| `resources/views/components/email/button.blade.php:13,19,27`, `notice.blade.php:6`, `data.blade.php:15` | cor `#632a7e` |
| `resources/views/mail/*.blade.php` (11 e-mails, HTML e texto) | «Talents», «portal Talents», «Entrar no Talents», «avise a Talents», links `url('/login')` (corretos com o base path) |
| `app/Services/Hiring/HiringCommunicationService.php:56,72` | assinatura «Equipe Talents Gestão de Pessoas» |
| `app/Support/TalentsLogoDataUri.php` → `ContractPdfService.php:27`, `CommercialProposalPdfService.php:33`, `Nr1QuestionnairePdf.php:104`, `PsychosocialDocumentService.php:217,266` | logo da Talents nos PDFs |
| `resources/views/psychosocial/questionnaire.blade.php:33,38`, `technical_report.blade.php:67,72`, `pgr_subsidy.blade.php:90` | `alt="Talents"`, «Instrumento Talents NR-1», «Pesquisa Talents NR-1» |
| `resources/views/reports/commercial-proposal.blade.php:477-479,521`, `commercial-contract.blade.php:127-129,141` | `contato@talentsgestao.com`, `www.talentsgestao.com`, logo |
| `resources/views/reports/action_plan.blade.php:12,100`, `action_plan_document.blade.php:41`, `exit-interview.blade.php:7-8`, `feedback-session.blade.php:7-8` | cor `#632a7e`, logo |
| `resources/views/admin/contratacao/dossie-pdf.blade.php:102` | «uso interno da Talents» |
| `resources/views/app.blade.php:11,25` | `theme-color` `#632a7e`, `og:site_name` |
| `resources/js` (~280 ocorrências) | rótulos «Equipe Talents», «Admin Talents», «Talents» em menus, telas e textos de ajuda |

Remetente: `MAIL_FROM_*` é sobrescrito por `mail_settings` (`MailSetting::applyToRuntimeConfig`), reaplicado a cada troca de contexto.

## 5. Funcionalidades

| Módulo | Funciona como está? | Adaptação | Dependência global | Esforço |
|---|---|---|---|---|
| Painel, Avisos, Equipe, matriz de permissões | Sim (banco próprio) | Rótulos «Talents» → nome do inquilino | — | Baixo |
| Clientes, Acessos, portal com marca | Sim | Caminhos fixos no front; marca padrão do inquilino | — | Baixo |
| Comercial (propostas, contratos, vendas, comissões) | Sim | Cabeçalho/rodapé dos PDFs pela marca; catálogo copiado | ZapSign (chave global no `.env`) | Médio |
| Financeiro | Sim | — | — | Baixo |
| Contratações, Acompanhamento | Sim | Assinatura dos e-mails, dossiê | — | Baixo |
| Feedbacks, Férias, Desligamento, Denúncias, Sugestões, Voz do Time | Sim | Textos de e-mail | IA (chave por inquilino) | Baixo |
| Tarefas, Calendário estratégico | Sim | Catálogo copiado; lembrete agendado por inquilino | — | Baixo |
| NR-1 (painel, campanhas, documentos, plano, publicação, MFA) | Sim | Logo/nome nos PDFs e no questionário; comandos `nr1:*` por inquilino | IA | Médio |
| Oportunidades NR-1, Soluções/metodologia | Sim | Catálogo copiado | — | Baixo |
| Configurações (IA, Whisper, SMTP, Sólides) | Sim, por inquilino | — | — | Baixo |
| RHID/Ponto | Sim | Importação agendada em cada inquilino; arquivos no disco do inquilino | parser Python (mesmo contêiner) | Baixo |
| Entrevistas/reuniões (áudio) | Sim | Disco do inquilino | ffmpeg, Whisper | Baixo |
| Landing e leads (`/interesse`) | **Não se aplica** | Não existe no inquilino; menu de leads fica sem entradas | — | — |
| Notícias (`Services/News`) | Sim | Feed externo, igual para os dois | feed público | — |
| ZapSign | Parcial | Token global no `.env`: a PASSEG assinaria pela conta da Talents → **pergunta aberta** | conta ZapSign | — |

## 6. Riscos e testes

Riscos, do mais grave ao menos grave:

1. **Sessão ou cookie de um lado aceito no outro** (login cruzado). Mitigação: cookie de sessão com nome e path próprios, prefixo de sessão/cache próprio, chave de criptografia derivada por inquilino (o cookie «lembrar-me» de um lado não decifra no outro).
2. **Consulta no banco errado** em job, comando agendado ou e-mail enfileirado. Mitigação: inquilino no payload do job, troca de contexto no worker com pilha (volta ao anterior), `tenants:run` no scheduler, log com o inquilino.
3. **Upload acessível pelo outro lado.** Mitigação: raiz de disco por inquilino; downloads passam por controllers com escopo do banco do inquilino.
4. **E-mail ou documento com a marca errada** (logo da Talents num laudo da PASSEG ou o contrário). Mitigação: `TenantBrand` como única fonte; testes por e-mail e PDF.
5. **Cache compartilhado** (painéis, rate limit, locks de jobs). Mitigação: prefixo por inquilino.
6. **Cópia de catálogo escrevendo na Talents.** Mitigação: comando só lê da origem e recusa destino = Talents.
7. **Link absoluto sem `/passeg`** (convite que abre o login da Talents). Mitigação: raiz de URL forçada no contexto; teste nos convites.

Bateria obrigatória de isolamento (cresce a cada fase): usuário da Talents não entra em `/passeg` e vice-versa (mesmo e-mail, senhas diferentes); sessão autenticada num lado não vale no outro; empresa criada num lado não aparece no outro (admin, portal, NR-1); job despachado no inquilino roda no banco dele; disco do inquilino separado; cache separado; URL gerada no inquilino tem `/passeg`; `/entrar/passeg` continua sendo o portal da PASSEG cliente da Talents; e-mails e PDFs com a marca do contexto; cópia de catálogos não altera a Talents.

## 7. Plano em fases

| Fase | Escopo | Migrations | Infra (Murilo) | Testes obrigatórios | Estimativa |
|---|---|---|---|---|---|
| **A** Base do inquilino | `config/tenants.php`, `TenantManager` (banco, cache, sessão, disco, chave, URL, e-mail), middleware `IdentifyTenant`, fila e scheduler por inquilino, comandos `tenants:list`, `tenants:migrate`, `tenants:run`, `tenants:create-owner`, login em `/passeg`, marca padrão do inquilino nas telas | Nenhuma no banco da Talents; o banco `talents_passeg` recebe todas as migrations existentes | Criar o banco `talents_passeg` (mesmo servidor e usuário); acrescentar `php artisan tenants:migrate --force` ao deploy (já no `entrypoint.sh` do PR); rodar `tenants:create-owner` | Login cruzado, sessão cruzada, banco, cache, disco, fila, URL, `/entrar/passeg` | 3–4 dias |
| **B** Módulos do admin | Caminhos fixos no front, rótulos com o nome do inquilino, módulos sem sentido no inquilino (landing/leads), varredura de rotas do admin no inquilino | Nenhuma | — | Varredura de páginas do admin no inquilino sem erro e sem dado da Talents | 3–5 dias |
| **C** Portal e NR-1 dos clientes da PASSEG | `/passeg/entrar/{slug}`, públicas por token, jornada NR-1, marca padrão do inquilino no portal | Nenhuma | — | Portal e jornada no inquilino; token da Talents não abre em `/passeg` | 2–3 dias |
| **D** Catálogos próprios | `tenants:copy-catalogs`, frases do dia em tabela editável | `daily_quotes` (aditiva, nos dois bancos) | Rodar a cópia uma vez | Cópia não altera a Talents; edição na PASSEG não altera a Talents | 3–4 dias |
| **E** Marca em e-mails e documentos | `TenantBrand` (config + tabela editável pelo Owner), layout de e-mail, PDFs, textos | `tenant_brand` (aditiva) | — | Cada e-mail e PDF com a marca do contexto | 3–5 dias |

## Perguntas abertas para a gestão (por impacto)

1. **ZapSign:** a PASSEG terá conta própria? Hoje o token é global (`.env`); sem conta própria, contratos da PASSEG seriam assinados pela conta da Talents.
2. **Primeiro Owner da PASSEG:** nome e e-mail de quem recebe o convite.
3. **Domínio de e-mail e SMTP da PASSEG:** qual remetente (ex.: `nao-responda@passeg...`)? Até configurar, os e-mails sairiam pelo SMTP do `.env` com o nome da PASSEG.
4. **Logo da PASSEG** em alta (PNG/SVG) para e-mails e PDFs.
5. **Landing/leads e Notícias** no inquilino: assumido que não há landing da PASSEG.
6. **Integrações pagas por chave** (IA, Whisper, Sólides): a PASSEG usa as próprias chaves? Assumido que sim (configura na tela dela).
