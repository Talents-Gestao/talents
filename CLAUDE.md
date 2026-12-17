# CLAUDE.md

Orientação para o Claude Code neste repositório. O contexto completo do produto (perfis, navegação, fluxos, regras, rotas, tabelas e enums) está em **`PRD.md`**; este arquivo resume o que é preciso para trabalhar sem quebrar regras. Em caso de dúvida sobre comportamento, consulte o PRD (capítulo indicado entre parênteses) e confirme no código.

# 1. Regras de Git (obrigatórias)

- **Branch única: `develop`.** Todo trabalho (tarefa, ajuste, correção, fase) é feito direto na `develop`, em commits pequenos e com mensagem clara por assunto. Uma tarefa com várias fases continua na `develop`, sem branch por fase.
- **Proibido criar branches** (de tarefa, de feature, de correção, temporárias ou de teste) e proibido trocar de branch por conta própria (`git checkout -b`, `git switch -c`, `git branch <nome>` não devem ser usados).
- Antes de alterar qualquer arquivo, confirmar com `git branch --show-current` que está na `develop`. Se não estiver, **parar e avisar o usuário**; não trocar sozinho.
- Existe um único PR `develop` → `main`.
- Esta regra **prevalece** sobre `.cursor/rules/git-commit-push.mdc`, `git-pull-request.mdc` e `uma-branch-por-demanda.mdc`.
- Nunca commitar, fazer merge ou rebase sem autorização explícita do usuário na conversa.
- Ao pedir autorização, mostrar `git status` e a lista exata de arquivos que entrarão no commit.
- **Todo commit na `develop` é seguido, na mesma tarefa e sem pedir, de push para `origin/develop` e do PR `develop` → `main`** (regra permanente):
  - **Ressalva: não subimos código quebrado.** Antes de qualquer commit, rodar as verificações que se aplicam ao que mudou e mostrar o resultado no relatório. Se alguma falhar, **não commitar, não fazer push e não abrir PR**: corrigir ou, se não der, relatar o erro e parar. Verificação não rodada é dita, com o motivo, sem afirmar que está tudo funcionando.
    - Build do front (`npm run build`) sem erro.
    - Backend: `php artisan route:list` sem erro e `php -l` nos PHP tocados.
    - Testes das áreas tocadas e os de Tenancy/Admin, em lotes; funcionalidade nova ou correção de bug leva teste novo. A suíte completa roda antes de o usuário autorizar o merge.
    - Com migration: `php artisan migrate` (e rollback, se reversível) em banco local ou de teste, nunca em produção.
    - UI: console do navegador sem erro e sem imagem ou link quebrado, em 1440px e 390px.
    - Pint, ESLint ou equivalente sem erro **nos arquivos tocados** (não reformatar arquivos fora da tarefa).
  1. Conferir se já há PR aberto (`gh pr list --base main --head develop --state open`). Se houver, não abrir outro (o push já o atualiza).
  2. Antes de abrir, mostrar `git diff --stat origin/main...origin/develop`. Com arquivo fora do escopo (`docs/` que não é da tarefa, `.env`, `HandleInertiaRequests.php`, `WelcomeModal.vue`, os 4 controllers só formatados pelo Pint), **não abrir**: relatar e parar.
  3. Abrir com `gh pr create --base main --head develop`, título curto em português no padrão dos commits e corpo com: commits incluídos (`git log --oneline origin/main..origin/develop`), arquivos principais, como testar, resultado das verificações, riscos ou pendências (variáveis de ambiente, migrations, SMTP, ações no Coolify).
  4. No relatório final, informar a URL do PR e se foi criado ou só atualizado.
- **Nunca** fazer merge, auto-merge nem aprovar o PR: o merge é manual e só depois de autorização explícita do usuário.
- Usar sempre `git add <caminhos explícitos>`; nunca `git add -A` nem `git add .`.
- Depois de cada merge da `develop` na `main`, sincronizar a `develop` com a `main` antes de continuar.
- Mais de uma sessão pode trabalhar na mesma pasta e na `develop`: commitar só os próprios arquivos, com caminhos explícitos, e conferir `git status`/`git log` antes de build, suíte ou push.
- Não incluir em commits alterações em `docs/` que não fazem parte da tarefa, salvo pedido expresso.

# 2. Regra de entrega (obrigatória)

Sem feature flags em implementações e ajustes novos.

1. O código novo vai direto ao comportamento final: validar localmente, passar nos testes, PR e deploy.
2. Não criar variável de ambiente, entrada em config ou parâmetro de URL para ligar/desligar funcionalidade nova.
3. Reversão por rollback do deploy anterior no Coolify ou revert do PR; isso consta na descrição do PR.
4. Fallbacks técnicos de compatibilidade (sem WebGL, movimento reduzido, navegador antigo) são permitidos: não são interruptores de produto.
5. Nada experimental vai para a `main`: seletores de teste, comparações A/B/C e parâmetros de depuração ficam só na branch local e saem antes do PR.

**Exceções (só com ordem explícita do usuário):** módulos que dependem de homologação ou decisão jurídica, migrations pesadas, mudanças que podem bloquear acesso, operações irreversíveis com dados reais ou dependentes de integração inexistente. Interruptores que existem hoje e permanecem como estão: `NR1_SOLUTIONS_REQUIRE_REVIEW` (`true`), `NR1_DUPLICATE_POLICY` (`none`), `NR1_CLIENT_DRAFT` (`false`). `NR1_SHELL_ENABLED`, `NR1_SHELL_LEGACY_EMBED`, `NR1_EXTERNAL_REVIEW_ENABLED`, `NR1_EXTERNAL_REVIEW_MFA_REQUIRED` e as `MFA_*` **não existem mais** (a verificação em duas etapas foi removida em 17/12/2026; tabelas `user_mfa_*` e `mfa_audit_events` ficam no banco sem uso). Toda variável `NR1_*` nova precisa estar no `.env.example` (o teste `EnvExampleCoversNr1Test` falha se faltar).

# 3. Projeto

Talents: SaaS multi-tenant (Laravel 12 + Inertia 2 + Vue 3, Tailwind, Vite 7, PostgreSQL 16, Redis 7) da consultoria **Talents Gestão de Pessoas** (Várzea Paulista/SP). Serve a operação interna da consultoria (comercial, financeiro, clientes, contratação, tarefas, calendário) e entrega às empresas clientes um portal com os módulos contratados: NR-1 (riscos psicossociais), Voz do Time, feedbacks, férias, ponto (RHID), tarefas e calendário (PRD cap. 1).

Interface e domínio em **português do Brasil**: textos visíveis com acentuação correta; não alterar chaves de API, rotas ou identificadores só para acentuar. Valores em reais na tela e em **centavos** no banco (`*_cents`). Datas informadas pelo usuário e agendamentos no fuso **America/Sao_Paulo**.

# 4. Ambiente e comandos

Tudo roda em **Docker**, no ambiente que já existe (projeto `talents`, porta **8080**). Não usar PHP/Composer/npm do host, não criar containers, projetos de compose nem ambientes paralelos em outras portas.

```bash
docker compose up -d --build                         # app, nginx, postgres, redis, queue, scheduler → http://localhost:8080
docker compose exec app php artisan migrate --seed   # migrations e seeders sempre via container
docker compose exec app sh -c 'php artisan test $(find tests/Unit tests/Feature -name "*Test.php" | sort)'   # suíte completa (ver nota abaixo)
docker compose exec app php artisan test --filter=NomeDoTesteOuMetodo
docker compose exec app php artisan test tests/Feature/Nr1ShellTest.php
docker compose exec app ./vendor/bin/pint <arquivos alterados>   # lint PHP só no que mudou
docker compose exec app php artisan optimize:clear   # rotas/config antigos ("Route [x] not defined")

docker compose --profile dev up vite                 # HMR em :5173
docker compose --profile tools run --rm node npm run build    # após pull/troca de branch sem HMR
docker compose --profile tools run --rm node npm run test:js  # node --test em tests/JavaScript/*.test.mjs
```

- Neste ambiente (projeto montado no container por 9p do WSL2), `php artisan test` **sem argumentos pula pastas de teste sem avisar** (a listagem de diretórios do PHP perde entradas nessa montagem; ~30% dos testes deixam de rodar). A suíte completa se roda sempre com o comando que passa os arquivos explicitamente (`find … | sort`, acima).
- `docker compose up/restart` não recompila o frontend; sem Vite dev, o navegador serve `public/build/`.
- Ao gerar relatório de testes no container, usar caminho **relativo** (`--log-junit=storage/logs/junit-x.xml`); caminho absoluto do Windows cria uma pasta lixo no projeto.
- Fila: `queue:work` com timeout de 1.800 s (áudios de entrevista e reunião, parser de espelho, PDFs). Agendamentos (`bootstrap/app.php`): 00:30 `rhid:import-closed-day`, 08:00 lembrete de tarefas, 08:15 `commercial:notify-overdue-installments`, de hora em hora `dre:prune-imports`, a cada 10 min `tenants:provision-accesses`.
- Usuários de demonstração em `USUARIOS_DEMO.md` (após `migrate --seed`); empresa demo NR-1 com `db:seed --class=Nr1DemoSeeder` (só local/testing).

# 5. Superfícies e acesso (PRD cap. 2 a 4)

| Superfície | Prefixo | Quem | Layout |
|------------|---------|------|--------|
| Landing | `/`, `/para-empresas`, `/nr-1`… | público | `Landing/LandingLayout` |
| Admin Talents | `/admin/*` | `super_admin` | `AdminLayout` |
| Portal da empresa | `/client/*` | `company_admin`, `company_user` | `ClientLayout` (identidade Talents) |
| Painel NR-1 | `/nr1/*` | Talents, Empresa, Comercial; colaborador em `/nr1/jornada/{token}` | `AdminLayout`/`ClientLayout` + moldura `Nr1Frame` (jornada: só a moldura mínima) |
| Públicas por token | `/pesquisa`, `/denuncia`, `/sugestoes`, `/colaboradores`, `/boas-vindas`, `/desligamento`, `/mapa-proposito`, `/avaliacao`, `/feedback/assinar`, `/satisfacao` | sem login | páginas públicas |

Arquivos de rota carregados em `bootstrap/app.php`: `web.php` (+ `auth.php`), `admin.php`, `client.php`, `nr1.php`, `survey.php`, `purpose-map.php`, `complaint.php`, `suggestion.php`, `perception.php`, `methodology.php`, `feedback.php`, `offboarding.php`, `client-evaluation.php`.

**Workspaces** (`App\Support\WorkspaceManager`): a sessão roda num workspace `talents` ou `company` (vínculos `external_review` antigos ficam no banco, mas `activeWorkspacesFor` os ignora); com mais de um, o usuário escolhe em `/workspaces/selecionar`. Portal em `/entrar/{slug}` (`CompanyPortal`) seleciona direto o workspace da empresa. A marca por cliente está desativada: `CompanyPortal::brandFor` devolve nome e cores nulos, e o portal usa a identidade da Talents. A empresa cliente não tem logo (removido); as colunas `brand_*`, `logo_path` e `logo_disk` ficam no banco sem leitura nem escrita, e `BrandTheme`/`brandTheme.js` ficam para a marca do inquilino. Acesso por convite (link sem expiração até o primeiro uso); cadastro público desligado.

**Inquilinos (PRD 2.7):** o mesmo código, o mesmo deploy e o **mesmo banco** servem inquilinos isolados (`config/tenants.php`, `app/Tenancy`). A Talents é o padrão, na raiz, com cookies, disco e cache de sempre; a **PASSEG** vive em `/passeg` com cookie `…-passeg` (path `/passeg`), prefixo de cache, disco (`storage/app/tenants/passeg`) e chave de criptografia derivada. **Banco único com `tenant_key`** (`talents`|`passeg`) em toda tabela de dados (`App\Tenancy\TenantTables`): todo modelo de dados usa o trait `BelongsToTenant` (filtro global, preenchimento no `creating`, recusa de gravar no outro inquilino; saída só por `withoutTenantScope()`, com motivo e teste); consulta sem Eloquent só por `TenantDb::table()`, nunca `DB::table`/`DB::select` direto (o teste `TenantDataRulesTest` falha); regras `exists:`/`unique:` já filtram pelo inquilino (`TenantPresenceVerifier`). Tabela nova de dados: coluna `tenant_key` na migration, entrada em `TenantTables` e o trait no modelo. Globais: `modules`, `survey_method_versions`, pontes sem modelo e infraestrutura. Unicidade nova de dado é por inquilino (`tenant_key` + coluna). Escrever de um inquilino no outro só em `App\Tenancy\TenantCatalogCopier` (catálogos: comando `tenants:copy-catalogs` e, uma vez por inquilino, os do NR-1 pela rotina `tenants:provision-accesses`, auditado como `catalogs_copied`) e em `App\Tenancy\TenantAccessProvisioner` (Acesso da empresa cliente vinculada pelo CNPJ em `tenants.*.client_company_cnpj` vira login no inquilino de forma invisível: nada na tela menciona o outro sistema; criar/editar/desativar/excluir sincronizam, Administrador da empresa = Owner, Usuário = sem permissões, falhas só no log e na auditoria, rotina `tenants:provision-accesses` a cada 10 min cria o que falta); trocar de inquilino fora dele, do contexto da requisição/fila e dos comandos `tenants:*` faz o `TenantDataRulesTest` falhar. O `TenantManager` decide o inquilino pelo primeiro segmento do caminho e monta a requisição com esse prefixo como base path: rotas, nomes de rota, Ziggy e `url()`/`route()` são os mesmos e geram `/passeg/...`. Jobs levam o inquilino no payload (job sem inquilino falha); o scheduler roda cada comando em cada inquilino (`tenants:run`); comandos `tenants:list|run|create-owner|copy-catalogs|check-consistency` (catálogos copiados listados em `App\Tenancy\TenantCatalogs`; tabela nova de catálogo entra lá). Não existe banco nem conexão por inquilino. No inquilino, o workspace `talents` é a equipe interna dele. Nada é compartilhado entre inquilinos, com **uma exceção de mão única**: a equipe interna da Talents opera os clientes da PASSEG com autonomia total (listas misturadas por origem, ficha, edição, Nova empresa na PASSEG, NR-1 completo; `App\Tenancy\CrossTenantReader::READS`); a PASSEG não vê nada da Talents. A troca é central e só dos DADOS (`App\Tenancy\RecordTenantContext`: middleware `ActAsRecordTenant` + `RecordTenantControllerDispatcher` + `TenantManager::runData`): filtro, chave, disco, cache, catálogo, SMTP e fila da PASSEG; login, sessão, permissões, moldura e links das telas internas continuam da Talents. Autoria gravada como o usuário-sistema «Equipe Talents» da PASSEG (`TenantAuthorship`) e auditoria em `tenant_cross_actions`. Não usar `run()`/`switchTo` para isso nem desligar o escopo. Cor do cartão por origem só pelos tokens `--ui-origin-*`. Landing e leads só existem na Talents (`tenant.landing`). Admin da PASSEG só com o NR-1 (`tenants.passeg.menu` = `nr1`, `tenants.passeg.allowed_modules` = `nr1`, `companies`; `App\Tenancy\TenantModules`, middleware `tenant.modules`: menu só com NR-1 no `AdminLayout` e 404 por nome de rota, também para o Owner, Configuração inclusive; gestão das empresas sem item no menu, aberta pelo fluxo do NR-1; primeira tela `/passeg/nr1/empresas`); tela nova do admin que deva existir lá entra em `TenantModules::ROUTES` (e a que deva ficar fora, dentro de um módulo liberado, em `EXCLUDED_ROUTES`), e link para outro módulo numa tela liberada passa por `allowsAdminRoute` (`useTenant`). Marca do inquilino só por `App\Tenancy\TenantBrand` (prop Inertia `tenant`, com `logo_url`/`icon_url`: logo enviado pelo Owner > padrão do config em `public/brands/{inquilino}/`, se o arquivo existir > inicial; nas views de e-mail e PDF, `$tenantBrand` com `palette` e `doc`, via view composer): nunca escrever «Talents», o roxo `#632a7e`/`#4a2070` ou o logo fixos em e-mail ou documento. **Cor nunca fixa, sempre token** (PRD 2.7, «Paleta por inquilino»): tons de marca só no bloco «brand-palette» de `resources/css/tokens.css` (`--brand-{rrggbb}`, convertidos para a cor do inquilino por `App\Support\BrandPalette` e injetados no `<head>` por `BrandTheme::rootCss`); usar `bg-brand-632a7e`/`talents-*`/`primary` no Tailwind, `rgb(var(--brand-…))` no CSS, `brandColor('…')` no JS e `$tenantBrand['doc']['…']` em PDF e e-mail; tom novo entra no bloco; exceções (semânticas, faixas de risco, cores de dados, landing) só na lista do `BrandPaletteRulesTest`. A tela de marca do Owner (aba «Marca» de Configuração · Geral, `tenant_brand_settings`) só existe em inquilino com Configuração (não na Talents nem na PASSEG); sem ela, a marca vem só do config. Nunca usar `route(..., absolute: false)` nem caminho fixo `'/admin/…'` para navegação: perdem o prefixo. Testes de inquilino: trait `Tests\Concerns\UsesPassegTenant` (`inPasseg()`). Plano e progresso em `docs/passeg-inquilino/`.

**Perfis (PRD 2.1):** na Equipe Talents, `super_admin` (acesso por módulo pela matriz `admin_user_permissions`) e o **Owner** (`is_owner`, acesso master); na empresa, **Administrador da empresa** (`company_admin`) e **Usuário da empresa** (`company_user`). A revisão externa (PASSEG) foi removida em 04/12/2026: contas `external_reviewer` antigas ficam no banco, mas o login é recusado com «Acesso não disponível» (`WorkspaceManager::EXTERNAL_REVIEW_UNAVAILABLE`), antes de autenticar.

**Permissões do admin:** `EnsureSuperAdmin` + `admin.can:{módulo}[,ação]` (`EnsureAdminPermission`, `AdminPermissionModule`, `AdminUserPermission`). Ações: `view`, `create`, `edit`, `delete`, `validate`. `|` na rota = OR. O Owner (`is_owner`) ignora a matriz. Grants legados (`financeiro`, `comercial`, `solides`, `entrevistas`, `companies`) expandem para os filhos (`legacyExpansionMap`). Módulo novo sem backfill só aparece para o Owner até ser concedido em Configuração → Equipe (ex.: `nr1_oportunidades`).

**Permissões do portal:** duas condições sempre: módulo **habilitado na empresa** (`Company::hasModuleEnabled`: sim ou não por empresa nas colunas `*_access`, via `CompanyModuleAccess`; a assinatura só pré-preenche o formulário e o cadastro, e editar a assinatura não propaga; coluna nula ainda segue a assinatura ativa; no inquilino PASSEG só o NR-1 e obrigatório, `company_modules`/`required_company_modules`) **e** permissão do usuário (`can.module:{módulo}[,ação]`, `EnsureModulePermission`; `company_admin` tem todas as dos módulos habilitados). Férias, Avaliações e Usuários exigem `company_admin`. `relatorios:validate` valida documentos NR-1. `capacitacao` é sempre falso; `metodologia` tem rotas comentadas no portal.

**Admin «por empresa selecionada»:** Feedbacks, Férias, Desligamento, Denúncias e Sugestões no admin reaproveitam os controllers do portal (concerns `Resolves*Routes`) e exigem empresa escolhida na sessão (`Ensure*CompanySelected`).

Esconder item de menu nunca é a única barreira: a rota precisa recusar (403/404) com a mesma regra. Ao criar tela ou rota, aplicar o middleware certo **e** o filtro por empresa na consulta.

# 6. Mapa do código

**Backend (`app/`)**
- `Http/Controllers/{Admin,Client,Auth,Nr1,Survey,Complaint,Suggestion,Feedback,Offboarding,PurposeMap,ClientEvaluation}`: controllers finos.
- `Actions/`: uma operação por classe (`Notices/Publish*`, `Tasks/*`, `Commercial/*Commission*`, `Finance/*`, `Hiring/*`, `Leads/*`, `Surveys/ArchiveAndDeleteSurvey`).
- `Services/`: regras por domínio (`Psychosocial`, `Nr1`, `Commercial`, `Rhid`, `Solides`, `Interview`, `Meeting`, `Feedback`, `Offboarding`, `ClientEvaluation`, `News`) e cálculo/painel NR-1 (`SurveyResultCalculator`, `PsychosocialDashboardBuilder`, `ExecutiveBriefSnapshotBuilder`).
- `Support/`: políticas e helpers puros (`Nr1Scoring`, `Nr1PooledItemScore`, `Nr1GroupPrivacy`, `Nr1BandLabels`, `SurveyPublicationGate`, `SurveyTemplateLock`, `WorkspaceManager`, `CompanyPortal`, `Finance/*`, `Commercial/*`, `Nr1Shell/*`, `Notices/*`).
- `Enums/` (33, com `label()` em PT-BR), `Jobs/`, `Mail/`, `Notifications/`, `Console/Commands/`.
- Validação inline (`$request->validate`) ou Form Request em `Http/Requests`, mensagens em português.

**Frontend (`resources/js`)**
- `Pages/{Admin,Client,Auth,Nr1,…}` (Inertia), `Layouts/`, `Components/` por domínio (`Nr1Shell/*`, `Nr1Campaign/*`, `Nr1Documents/*`, `Nr1Plan/*`, `Finance/*`, `Commercial/*`, `Tasks/*`, `Feedback/*`, `Rhid/*`, `AdminHome/*`, `Landing/*`), `composables/` (`usePermissions`…), `utils/`.
- Alias `@` → `resources/js`; rotas no JS via Ziggy (`route()`); ApexCharts, TipTap, vue-draggable-plus, PWA.
- Menus: `AdminLayout.vue` (itens condicionados por `canAdmin`), `ClientLayout.vue` (por `can`), sub-navegação do NR-1 em `Components/Nr1Shell/Nr1SubNav.vue` (itens vêm do servidor, `shell.menu`). Reuniões e Assinaturas estão ocultas no menu do admin por constante.
- Tema do painel NR-1 escopado em `.nr1-shell` (`resources/css/nr1-shell*.css`, carregado só pelo `Nr1Frame`), aplicado ao cabeçalho e ao conteúdo; a moldura (sidebar principal e sub-navegação) usa os tokens do Talents. Botões do painel só com `Nr1Button`.
- Animações respeitam `prefers-reduced-motion`.
- Cor de marca nunca fixa (hex, rgb, `violet-*`/`purple-*`/`fuchsia-*`): sempre token (seção 5, Inquilinos; `BrandPaletteRulesTest`).

## 6.1 Design system (identidade da landing e do login)

- **Tokens:** `resources/css/tokens.css`, bloco «Design system» (`--ui-*`: primária, destaque, realce, fundo, texto, linhas, status, raios 10/14/20px, sombra). Tons de marca apontam para `--brand-*` e seguem o inquilino; `--ui-highlight` vira a secundária do inquilino (`BrandTheme`). E-mails, PDFs e o `primary_color` da configuração não usam esses tokens.
- **Fonte:** Montserrat variável (400–800) hospedada (`resources/css/fonts.css`, `resources/fonts/`, OFL).
- **Componentes:** `resources/js/Components/Ui/` (`UiButton`, `UiField`, `UiInput`, `UiSelect`, `UiTextarea`, `UiCheckbox`, `UiToggle`, `UiUpload`, `UiCard`, `UiBadge`, `UiAlert`, `UiTabs`, `UiTable`, `UiEmptyState`, `UiSkeleton`, `UiPageHeader`, `UiBreadcrumbs`); o CSS é `resources/css/ui.css` (classes `ui-*`, só tokens). Tela nova usa esses componentes ou as classes, não utilitários soltos para botão, campo, cartão, tabela ou status.
- **Regras:** status sempre com cor **e** ícone/texto; movimento de 150–250 ms e `prefers-reduced-motion`; sem efeito pesado em tela de trabalho; contraste AA; sem rolagem horizontal da página em 390px (tabela larga rola no próprio quadro).
- **Escopo:** o `<html>` leva `data-ui` em todas as telas, menos landing e login (`app.blade.php` e `utils/uiScope.js`). Com ele, `slate`/`gray`, raios (`lg`…`3xl`) e sombras (`sm`/`md`/`lg`) do Tailwind viram os do design system (variáveis em `tokens.css`, padrões do Tailwind como reserva) e o cabeçalho (`#header`) vira a faixa roxa. Landing e login seguem com a identidade própria.
- **Vitrine:** `/_vitrine` e `/passeg/_vitrine`, só em `local`/`testing` (404 fora).
- **Cor e contraste:** texto secundário nunca abaixo de AA (`slate-400`/`gray-400` já são AA no escopo `data-ui`; não usar `text-*-100/200/300` sobre claro). Sobre a faixa roxa/azul (`ui-banner`, `ui-header-auto`) só variantes claras (`ui-btn--secondary`, `ui-backlink`, `Nr1Button` secundário); não usar `hover:bg-*` como único marcador de fundo (as regras da faixa tratam `bg-` apenas como classe própria). Semânticas (`emerald`, `green`, `sky`, `amber`, `red`, `rose`…) 500/600 escurecem um passo em `data-ui` (tokens.css). Cores de dados (calendário estratégico) já garantem 4,5:1 contra o próprio fundo.
- **Verificação local de contraste (não roda no CI):** Playwright + axe-core (regra `color-contrast`) percorrendo as rotas GET em 1440 e 390 px, Talents e PASSEG, mais a checagem do texto sobre a faixa; as ferramentas ficam fora do projeto (pasta temporária, sem dependência nova). O que roda sempre: `tests/JavaScript/uiColors.test.mjs` (contraste dos tokens, regras on-dark e base de classes de cor proibidas em `.vue`, em `tests/JavaScript/fixtures/forbidden-colors-baseline.json`: só pode diminuir).

# 7. Domínios e invariantes

## 7.1 NR-1 (PRD cap. 8) — o domínio mais sensível

- **Painel `/nr1` é a única interface do NR-1.** Telas antigas foram removidas; `LegacyUrlRedirectController` só redireciona URLs antigas. Perfis e seções em `App\Support\Nr1Shell\Nr1Shell` (`MATRIX`, `allows()`); contexto em `Nr1ShellContext`; página única `Pages/Nr1/Section.vue`, dentro do `AdminLayout` (Talents, Comercial) ou `ClientLayout` (Empresa), com a sub-navegação à esquerda do conteúdo (`Nr1Frame`/`Nr1SubNav`). Entrada: Talents pelo item «NR-1» do Admin (empresa lembrada ou escolha em `/nr1/empresas`) ou pela empresa («Pesquisas e parecer» → «Abrir painel NR-1»), Empresa pelo menu «Pesquisas NR1», Comercial por «Oportunidades NR-1».
- **Dois métodos:** `production_v1` (modelo anterior, COPSOQ, Laudo; padrão de toda campanha nova) e `talents39_v1` (V11: 39 itens, 7 dimensões, fluxo de revisão). `Survey::usesReviewFlow()` separa os dois. Não há campo na criação para escolher V11 (pendência).
- **Cálculo:** escore direto ou `6 − resposta` pela polaridade; índice V11 = soma dos escores ÷ respostas válidas, arredondado meio para cima, faixa decidida depois (`Nr1PooledItemScore`); cortes 2,33 / 3,66. Telas e documentos **leem** `survey_results`; nunca recalculam nem gravam índice/faixa fora de `SurveyResultCalculator`.
- **Rótulos de faixa** só por `Nr1BandLabels` (V11: Menor sinalização / Atenção / Maior sinalização; legado: Leve / Moderado / Grave). O banco guarda `green|yellow|red`.
- **Anonimato e grupos pequenos:** toda saída por setor (painel, PDF, exportação, IA) passa por `Nr1GroupPrivacy`: mínimo `max(5, min_group_size)`, setores pequenos em «Outros Setores» recalculado com respostas originais, supressão em cascata, composição nunca no payload da empresa. Não guardar identificador junto da resposta; `completed_at` só com o mês; V11 não coleta idade nem tempo de casa. Comercial só vê agregados liberados (`Nr1CommercialSerializer`). Dado bruto só no admin, com `nr1_dados_brutos` e log.
- **Gate de publicação:** campanha com `requires_publication` não mostra resultado, plano, exportação nem documento à empresa antes de `published_at` (`SurveyPublicationGate`, middleware `survey.published`). Campanhas antigas sem gate seguem visíveis (D9). A empresa nunca recebe props da Talents (Mia, URLs de geração, campanha não publicada).
- **Documentos:** liberar congela snapshot (JSON canônico + hash) numa versão; o PDF é impressão do snapshot; validar cria versão-filha com o mesmo hash; recalcular não muda documento emitido; lacuna fica nula, nada é inferido; checklist de publicação olha o snapshot (sem «CNPJ não informado» nem elegíveis fictícios). V11: rodada `draft → published` (`ReviewRoundService`), no Parecer (`/nr1/parecer`, bloco «Revisão e publicação», `ParecerView`): Iniciar revisão → Gerar documentos → Publicar. Publicar não lê `requires_passeg_review` nem aprovação externa. Rodadas paradas em `in_review`, `changes_requested` ou `approved` (fluxo antigo) podem ser publicadas ou voltar para edição (`reopen`, ou ao gerar novas versões).
- **Plano de ação V11:** `psychosocial_measures`, ciclo `to_approve → pending → in_progress → implemented` (+ `replanned`), sugerido × confirmado, evidências, eficácia e histórico. Não mexe em `action_plan_items` (plano do legado).
- **Comercial do NR-1:** oportunidade só por pedido explícito (nunca por visualização), sem duplicar pedido aberto da mesma modalidade/público; Soluções só após publicação e com regra revisada.
- **Instrumento versionado:** depois que a campanha coleta, texto/dimensão/polaridade/escala/peso/ordem não mudam no lugar (`SurveyTemplateLock`): vira nova versão. Polaridade V11 pendente até `nr1:accept-polarity`.
- **Revisão externa da PASSEG removida em 04/12/2026** (sem `/revisao`, sem `/admin/revisores-externos`, sem envio, exigência ou convite de revisor). Estruturas **obsoletas, mantidas no banco e sem leitura nem escrita do código**: tabelas `approver_organizations`, `document_shares`, `document_share_reviews` e `psychosocial_passeg_option_changes`; colunas `surveys.requires_passeg_review`, `user_workspaces.approver_organization_id` e `psychosocial_review_rounds.sent_at`/`sent_by`/`approved_at`/`approved_by`; estados de rodada `in_review`/`changes_requested`/`approved` e eventos `sent`/`change_requested`/`approved` (só no histórico); papel `external_reviewer` e workspace `external_review` (enums mantidos para ler as contas). Única escrita restante: `app:wipe-company-data` apaga `document_shares`/`document_share_reviews` da empresa que está limpando (FK para as versões). Não apagar nem reaproveitar sem decisão.
- Comandos `nr1:*` para recalcular, auditar, importar instrumento, gerar convites e diagnósticos (PRD 8.4.5). Requisitos da V11 em `docs/nr1-v11/CADERNO_NR1_V11.md`; protótipo aprovado em `docs/nr1-v11/Talents_NR1_V11_Aprovacao_Final.html`.

## 7.2 Comercial e Financeiro (PRD 7.2 e 7.10)

- Proposta (`commercial_proposals`, `list_status`: `open`/`closed`/`ended`) → contrato por modelo com placeholders (`ContractPlaceholderService`) → ZapSign → venda (`ProposalSaleConversionService`) com parcelas e comissões. Fechar proposta cria Acompanhamento quando o CNPJ bate com uma empresa (`CreateHiringProcessFromClosedProposal`).
- Preço só pelo catálogo (`CommercialPricingService`, `CommercialProductPricingType`); totais `svc_*` são legado.
- **Comissão:** fonte única `CommissionPayoutCalculator` (teto = % × parcelas não canceladas; liberável = % × recebido − pago). Pagamento exige conta bancária ativa e gera conta a pagar baixada e travada; só o último pagamento pode ser desfeito; perda assumida quando o teto cai abaixo do pago. Pagamento de comissão não entra em `FinanceCashflowMetrics`.
- Parcelas canceladas fora do total e do status da venda; venda com pagamento de comissão não pode ser excluída.
- Contas a receber = ledger em SQL (`FinanceReceivableLedger`); data de pagamento corrigida só por `ChangeFinancePaymentDate` (auditada em `finance_audit_logs`); saldo bancário por `FinanceBankAccountBalance` (só movimentos pagos).
- Saneamento de dados antigos: `commercial:recalculate-sale-statuses` (dry-run; `--apply`).
- **DRE gerencial (PRD 7.10.8):** `/admin/dre` (item próprio no menu; página única nos modos «Ver DRE» e «Lançar valores», com destaque, quatro gráficos de `DreChartData` e o demonstrativo), permissão `financeiro_dre`, só Talents, já incluída no perfil «Administrador Talents» (todo membro da Equipe tem acesso total sem concessão: `AdminPermissionModule::includedInTeamProfile()`). Lançamento manual por competência, sem ligação com o restante do Financeiro. `DreCalculator` é a fonte única dos subtotais; tela, gráficos, PDF e Excel leem o mesmo `DreReportBuilder`; gravação só por `DreEntryWriter` (mês fechado recusa, auditado em `finance_audit_logs`). Importação por planilha (`Services/Dre/Import`): prévia sem gravar e confirmação que só grava pelo `DreEntryWriter`; nunca cria conta nem reabre mês. Plano de contas padrão só por ação explícita, nunca por migration.

## 7.3 Demais domínios

- **RHID/Ponto (PRD 7.12 e 9.15):** `Services/Rhid` (`RhidClient`, `RhidAuthService`), credenciais por empresa criptografadas, toda chamada em `rhid_audit_logs`; espelhos em PDF com parser Python (`tools/rhid-espelho-parser`) na fila.
- **IA (Mia):** provedor OpenAI/Anthropic e chave Whisper em `/admin/settings`, criptografados com `APP_KEY` (`app:check-encryption`). Entrevistas e reuniões dependem de `ffmpeg` e da fila; Mapa de Propósito cai para frequência de palavras sem IA.
- **SMTP:** habilitado no painel, sobrescreve `MAIL_*` após o boot (`MailSetting::applyToRuntimeConfig`).
- **Denúncias e sugestões:** conteúdo criptografado (`SafelyDecryptsAttributes` mostra placeholder se a chave mudar); protocolo `DEN-AAAA-NNNNN`; avisos nunca incluem a descrição; auditoria em `complaint_audit_logs`.
- **Tarefas:** visibilidade cartão × lista (`TaskCardVisibility`); empresa só move para lista `company` com `allow_company_drop_in`; recorrência cria o próximo cartão ao concluir.
- **Avisos:** sempre por uma Action `Publish*Notice`; visibilidade dos avisos NR-1 por `NoticeVisibility`.
- **URLs externas** chamadas pelo servidor passam por `SafeExternalUrl` (anti-SSRF).

# 8. Testes

- PHPUnit em `tests/Feature` e `tests/Unit`, SQLite em memória, `QUEUE_CONNECTION=sync`: testes que disparam jobs de IA precisam de `Queue::fake()`. Chaves de IA/ZapSign/Sólides são falsas em `phpunit.xml`.
- Suíte completa: `docker compose exec app sh -c 'php artisan test $(find tests/Unit tests/Feature -name "*Test.php" | sort)'`. Sem argumentos, `php artisan test` pula pastas sem avisar na montagem 9p do WSL2 (seção 4); confira o total de testes informado.
- JS: só lógica pura em `tests/JavaScript/*.test.mjs` (`node --test`); não há E2E nem Vitest.
- Coberturas que não podem regredir: isolamento entre inquilinos (`TenantRecordIsolationTest`, `TenantDataRulesTest`, varreduras `Passeg*Test`), isolamento entre empresas (IDOR), gate de publicação, privacidade de grupos pequenos (inclusive varredura do payload do painel NR-1), cálculo V11, comissões.
- Checklist manual de go-live: `SMOKE_CHECKLIST.md`.
- Pronto = testes verdes + build do frontend + textos em PT-BR correto + nenhuma regra do PRD contrariada.

# 9. Documentação

- `PRD.md` é o documento de produto. Quando uma entrega mudar comportamento, tela, rota, permissão ou regra, atualize a seção correspondente do PRD na mesma tarefa (e os apêndices quando a mudança afetar rotas, tabelas ou enums).
- Não criar novos arquivos de documentação ou relatório em `docs/` sem pedido; o contexto de trabalho fica no próprio PRD e nesta conversa.
- Documentos com afirmações desatualizadas (corrigir quando a tarefa for de documentação): `README.md` e `.cursor/rules/Talents-Structure.mdc` dizem que a matriz de permissões do admin foi removida (ela está em uso); `Talents-Structure.mdc` lista contas bancárias/a receber como «em breve» (estão implementadas).
- Cópias do `PRD.md` e do `CLAUDE.md` no projeto do Claude Web são espelhos; a fonte de verdade é este repositório. Após o merge de um PR na `main` que altere um dos dois, avise o usuário para sincronizar o espelho.
