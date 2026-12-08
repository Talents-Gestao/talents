# Inquilino PASSEG — progresso

Diagnóstico e plano: [diagnostico.md](diagnostico.md). Passos de infraestrutura: [instrucoes-murilo.md](instrucoes-murilo.md).

## Decisões tomadas na implementação

- Arquitetura B (banco por inquilino), implementação própria em `app/Tenancy` (sem pacote).
- Identificação pelo primeiro segmento do caminho; o prefixo vira base path da requisição, então rotas, nomes de rota, Ziggy e `url()` não mudam e geram `/passeg/...`.
- Banco do inquilino: mesmo servidor e usuário da conexão padrão, nome `{DB_DATABASE}_passeg`. Nenhuma variável de ambiente nova.
- Chave de criptografia do inquilino derivada da `APP_KEY` (HMAC): cookie e dado cifrado de um lado não decifram no outro.
- Cookie de sessão `{cookie}-passeg` com path `/passeg`; prefixo de cache `{prefixo}-passeg-`.
- Landing e leads não existem no inquilino: `/passeg` leva ao login; `/passeg/nr-1`, `/passeg/interesse` etc. dão 404.
- No inquilino, o identificador interno da equipe continua `talents` (workspace `talents`, `isTalentsAdmin()`): é a equipe interna do inquilino. Só os rótulos visíveis mudam.

## Fase A — base do inquilino, isolamento, login em /passeg, primeiro Owner

- **Branch/PR:** `feat/passeg-inquilino-a`, PR #196 (aberto, sem merge). A branch remota `feat/passeg-inquilino-base` recebeu por engano um commit de outra demanda e não é usada.
- **Entrou:** `config/tenants.php`; `App\Tenancy\{Tenant, TenantManager, TenantBrand}`; middlewares `IdentifyTenant` (global, primeiro), `EnsureUserBelongsToTenant` (web) e `tenant.landing`; fila com o inquilino no payload; scheduler por inquilino (`tenants:run`); comandos `tenants:list`, `tenants:run`, `tenants:migrate`, `tenants:create-database`, `tenants:create-owner`; prop Inertia `tenant`; marca padrão do inquilino no `<head>` (tema, título); `entrypoint.sh` migra os inquilinos.
- **Migrations:** nenhuma nova. O banco `talents_passeg` recebe as existentes.
- **Testes:** `tests/Feature/Tenancy/TenantIsolationTest.php` (18 testes): contas e senhas separadas com o mesmo e-mail, sessão de um lado recusada no outro, dados só no próprio banco, admin da PASSEG só com clientes da PASSEG, troca de banco/cache/disco/cookie/chave, cache e criptografia isolados, URLs com `/passeg`, job no inquilino de quem despachou, landing só na Talents, `/entrar/passeg` continua da Talents, `tenants:create-owner` só no banco da PASSEG e convite com `/passeg`.
- **Pendente:** caminhos fixos no front (`/admin/`, `/client/`, `/nr1`) e rótulos «Talents» (fase B); e-mails e PDFs ainda com a marca da Talents (fase E).

## Fases B a D — branch `feat/passeg-inquilino-b-d`, um PR só para a `main`, empilhado sobre o #196

As três fases vão num PR só, em dois commits (B+C e D). Enquanto o #196 não entra na `main`, o PR também mostra o commit da fase A; o merge deve seguir a ordem #196 → este. A branch `wip/passeg-fases-b-d` foi a de trabalho e não é usada no PR.

### Fase B — módulos do admin

- **Entrou:** rótulos visíveis «Talents» nas telas do admin, do portal, do NR-1 e das públicas trocados pelo nome do inquilino (`$org` nos templates, `orgName()` no script); logos fixas trocadas por `ApplicationLogo`; caminhos fixos com `tenantPath()`. O que sobrou com «Talents» no front é comentário, identificador interno (`isTalents`, `forTalents`) ou página da landing (só existe na Talents). Barra lateral do inquilino sem logo cadastrada mostra a inicial do nome na cor dele, em vez de imagem quebrada.
- **Testes:** `PassegAdminSweepTest`: toda tela GET do admin sem parâmetro aberta pelo Owner da PASSEG responde igual à da Talents, sem dado da Talents, e redirect absoluto fica em `/passeg`.

### Fase C — portal e NR-1 dos clientes da PASSEG

- **Entrou:** sem código próprio além da fase A e dos rótulos da B: portal, NR-1 e públicas por token já funcionam com o prefixo.
- **Testes:** `PassegPortalTest`: varredura das telas GET do portal e do NR-1 para um Administrador de empresa da PASSEG; `/passeg/entrar/{slug}`; token público de um lado dá 404 no outro; página pública da PASSEG com o título e o tema da marca.
- **Pendência herdada da Talents:** `/client/departments/create` e `/client/positions/create` quebram nos dois lados (resource sem o método `create`), por isso saem da varredura.

### Fase D — catálogos próprios

- **Entrou:** `tenants:copy-catalogs {tenant} [--dry-run]` com a lista em `App\Tenancy\TenantCatalogs`. Tabela vazia no destino recebe as linhas com os mesmos ids; tabela semeada pelas migrations (`modules`, `survey_method_versions`, `finance_payment_methods`, `daily_quotes`) é casada pela chave natural e os ids dos filhos são traduzidos (ex.: `module_plan`); tabela com dados no destino é pulada com os filhos. Auto-referências (`forked_from_id`, `parent_id`, `current_version_id`) gravadas depois. Autoria e vínculos com usuário/empresa da Talents ficam nulos; modelos e eventos de empresa não são copiados; arquivos vão para o disco do inquilino. `nr1_trainings` saiu da lista do diagnóstico: é dado de campanha, não catálogo.
- **Frases do dia:** tabela `daily_quotes` (migration aditiva, semeada com as 52 cartas em cada banco), lida por `MetamorfoseDailyQuote` com cache até a próxima edição; tela Configuração → Frases do dia (`/admin/frases-do-dia`), só do Owner.
- **Migrations:** `2026_12_07_160000_create_daily_quotes_table` (aditiva, roda nos dois bancos).
- **Testes:** `TenantCatalogCopyTest` (cópia não altera a Talents, ids traduzidos por chave, auto-referências, modelos de empresa fora, arquivo no disco da PASSEG, segunda execução não duplica, `--dry-run` não grava, a Talents nunca é destino, frase editada de um lado não muda o outro), `DailyQuoteAdminTest`, `MetamorfoseDailyQuoteTest`.

## Próximo: fase E — marca em e-mails e documentos

Inventário de pontos fixos no `diagnostico.md` (seção 4): layout e componentes de e-mail, 11 e-mails, assinatura de contratação, logo dos PDFs (`TalentsLogoDataUri`), questionário e laudo NR-1, proposta e contrato, plano de ação, dossiê. Dependem da gestão: logo da PASSEG em alta e remetente/SMTP dela.
