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

- **Branch/PR:** `feat/passeg-inquilino-a`, PR #196, **mergeado na `main` em 08/12/2026**.
- **Entrou:** `config/tenants.php`; `App\Tenancy\{Tenant, TenantManager, TenantBrand}`; middlewares `IdentifyTenant` (global, primeiro), `EnsureUserBelongsToTenant` (web) e `tenant.landing`; fila com o inquilino no payload; scheduler por inquilino (`tenants:run`); comandos `tenants:list`, `tenants:run`, `tenants:migrate`, `tenants:create-database`, `tenants:create-owner`; prop Inertia `tenant`; marca padrão do inquilino no `<head>` (tema, título); `entrypoint.sh` migra os inquilinos.
- **Migrations:** nenhuma nova. O banco `talents_passeg` recebe as existentes.
- **Testes:** `tests/Feature/Tenancy/TenantIsolationTest.php` (18 testes): contas e senhas separadas com o mesmo e-mail, sessão de um lado recusada no outro, dados só no próprio banco, admin da PASSEG só com clientes da PASSEG, troca de banco/cache/disco/cookie/chave, cache e criptografia isolados, URLs com `/passeg`, job no inquilino de quem despachou, landing só na Talents, `/entrar/passeg` continua da Talents, `tenants:create-owner` só no banco da PASSEG e convite com `/passeg`.
- **Pendente:** caminhos fixos no front (`/admin/`, `/client/`, `/nr1`) e rótulos «Talents» (fase B); e-mails e PDFs ainda com a marca da Talents (fase E).

## Fases B a D — PR #198, mergeado na `main` em 08/12/2026

As três fases entraram num PR só, em dois commits (B+C e D), depois do #196.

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

## Estado atual e regra de branch (08/12/2026)

A partir de 08/12/2026 todo o trabalho vai na branch única **`develop`**, com um único PR aberto `develop` → `main` (regra no `CLAUDE.md`, seção 1). As branches por fase deixaram de ser usadas.

| PR | Conteúdo | Estado |
|----|----------|--------|
| #195 | Marca por cliente desativada (portal com a identidade da Talents) | mergeado na `main` |
| #196 | Fase A: base do inquilino | mergeado na `main` |
| #197 | Regras de segurança do Claude Code | mergeado na `main` |
| #198 | Fases B, C e D | mergeado na `main` (sem o commit do rótulo «Carta P de T», que entrou depois do merge e foi para a `develop`) |
| #199 | Teste do `brandTheme` | fechado; commit levado para a `develop` |
| `develop` → `main` | Hotfixes: teste do `brandTheme`, rótulo «Carta P de T», `/passeg` (raiz e inquilino não provisionado), badges de status do NR-1 | em preparação |

**Ordem de merge:** #196 → #198 (feitos) → PR `develop` → `main` dos hotfixes → PR `develop` → `main` da fase E.

**Hotfix `/passeg` (na `develop`):** com `route:cache` (produção), `GET /passeg` dava 405 na página genérica do Symfony: o cache de rotas tira a barra final e a raiz do prefixo não casava com «/»; e o Laravel não tem view para o 405. Agora a raiz é resolvida no `IdentifyTenant` (vai ao painel, que leva ao login), o inquilino sem banco pronto responde 404 em todo `/passeg/*` antes de sessão ou usuário (sem tocar no banco da Talents), e as views `errors/4xx` e `errors/5xx` cobrem os códigos sem view do Laravel.

**Fase E:** iniciada (e-mails, PDFs, remetente e `tenant_brand_settings`), guardada no commit local `wip: fase E, não publicar` da branch local `feat/passeg-inquilino-e` (sem push). Entra na `develop` depois do merge dos hotfixes, com a tela de marca, os testes e a documentação; aí a branch local é apagada.

**Limpeza (depois do merge da `develop`):** apagar, locais e remotas, `chore/claude-guardrails`, `feat/passeg-inquilino-a`, `feat/passeg-inquilino-base`, `feat/passeg-inquilino-b-d`, `wip/passeg-fases-b-d` e `fix/teste-brand-theme`.

## Fase E — marca em e-mails e documentos (na `develop`, PR `develop` → `main`)

- **Feito:** e-mails (layout, componentes e os 11 e-mails, inclusive assinatura da contratação), PDFs (`TalentsLogoDataUri` e `TalentsButterflyDataUri` pela marca do inquilino, questionário, laudo e documentos NR-1, panorama, resumo executivo, plano de ação, proposta, contrato, dossiê, desligamento, feedback, encaminhamento), remetente (`TenantManager::applyMailSettings`: nome e e-mail de resposta) e a tela de marca do Owner (Configuração · Geral → «Marca»).
- **Banco:** `tenant_brand_settings` é criada pelas migrations em **todos** os bancos (Talents pelo `migrate`, PASSEG pelo `tenants:migrate`), mas só é lida fora do inquilino padrão. Migration aditiva (só `CREATE TABLE`).
- **Talents sem mudança:** conferido renderizando, antes e depois da fase E, 9 e-mails e 96 HTMLs de PDF de 10 suítes de teste (questionário, laudo/documentos NR-1, plano de ação, proposta, dossiê), com relógio e aleatórios fixos: idênticos (só espaços em branco diferem).
- **Pendente da gestão:** logo da PASSEG em alta (o Owner envia pela tela) e SMTP da PASSEG (aba E-mail). Até lá, e-mails e PDFs saem com o nome «PASSEG» em texto e pelo SMTP do `.env`.

## Banco único com separação por inquilino (decisão da gestão de 08/12/2026)

A PASSEG passa a usar o **mesmo banco** da Talents, com `tenant_key` em cada registro; a marca continua por inquilino. `/passeg` ficou 404 até o isolamento estar completo e testado (fases 1 a 6) e foi liberado na fase 7. Commits locais na `develop`, um por fase:

| Fase | Commit | Conteúdo |
|------|--------|----------|
| 1 | `feat(inquilino): coluna tenant_key…` | migration `2026_12_09_100000`: `tenant_key` (padrão `talents`) em 157 tabelas; configurações de uma linha com `tenant_key` único; unicidades globais por inquilino |
| 2 | `feat(inquilino): filtro e preenchimento…` | trait `BelongsToTenant` em todos os modelos de dados, `TenantScope`, `TenantMismatchException`, `TenantTables`, `TenantPresenceVerifier` (exists/unique) |
| 3 | `feat(inquilino): consultas sem Eloquent…` | `TenantDb::table()` no lugar de todo `DB::table` (ledger, diagnósticos NR-1, limpeza de empresa, instrumento, tarefas, junção de colaboradores) |
| 4 | `feat(inquilino): login, senha e fila…` | tokens de senha por inquilino (migration `2026_12_09_110000`), `EnsureUserBelongsToTenant` por `tenant_key`, job sem inquilino falha |
| 5 | `feat(inquilino): catálogos, Owner e numerações…` | `tenants:copy-catalogs` grava linhas novas com ids novos; `tenants:create-owner` no banco único |
| 6 | `test(inquilino): suíte de isolamento…` | `TenantRecordIsolationTest`, `TenantDataRulesTest`, testes antigos ajustados |
| 7 | `feat(inquilino): banco único, /passeg liberado…` | sem conexão/banco por inquilino; saem `tenants:create-database`, `tenants:migrate`, `isAvailable`, `eachAvailable` e a linha do entrypoint; `PassegReleasedTest`; PRD 2.7 e `CLAUDE.md` |

### Decisões tomadas na execução (opção mais segura)

- **Chave de criptografia derivada mantida para a PASSEG** (o plano previa voltar à `APP_KEY` única). Com banco único, a chave derivada é uma barreira a mais: um valor cifrado ou cookie de um lado não decifra no outro, mesmo que um registro escape do filtro. Custo: segredo da PASSEG (SMTP, IA, Sólides, denúncias) só decifra no contexto da PASSEG, que é o único lugar onde é lido.
- **Job sem inquilino falha** em vez de rodar na Talents. Os jobs carregam o inquilino desde a fase A (já em produção), então não há job antigo na fila sem o campo.
- **Rotas públicas por token:** o prefixo da URL define o inquilino (não o registro do token); token de um lado no prefixo do outro dá 404.
- **Catálogos semeados por migration só na Talents:** no banco único, as migrations que semeiam dados (formas de pagamento, frases do dia, planos, modelos) gravam com `tenant_key = 'talents'`. A PASSEG fica sem catálogo até rodar `tenants:copy-catalogs passeg` (passo 4 do Murilo). `nr1_service_matches` não está na lista de catálogos: a PASSEG começa sem vínculos de matching NR-1 → produto.
- **Modules e survey_method_versions** ficam globais (definições do sistema, sem `tenant_key`); o plano copiado aponta para os mesmos módulos.
- **Migrations novas que semeiam dados** de tabela de dados gravam na Talents; se o dado também for da PASSEG, a migration precisa gravar a linha da PASSEG explicitamente.

### Correções da verificação final (commit `fix:`)

- **Migrations numa instalação nova:** migrations antigas usam modelos (backfills) antes da coluna existir; durante as migrations o filtro e o preenchimento só valem nas tabelas que já têm `tenant_key` (`TenantManager::appliesTo`, eventos de migration).
- **Validação:** o verificador `TenantPresenceVerifier` era sobrescrito pelo `ValidationServiceProvider` (diferido); agora entra por `extend`.
- **Job despachado dentro de `run()`/`each()`:** `Job::dispatch()` só enfileira ao destruir o `PendingDispatch`; devolvido por arrow function, saía depois de o contexto voltar ao inquilino anterior (o lembrete diário de tarefas ia duas vezes para a Talents e nunca para a PASSEG). `run()` destrói o `PendingDispatch` ainda no contexto, e o agendamento usa closure com instrução.
- **Teste de anonimato NR-1:** a lista de colunas de `survey_invitation_tokens` inclui `tenant_key` (igual para todo o inquilino; não liga convite a resposta).

### Antes do push (pedido de 08/12/2026)

- **Consistência filho → pai:** `App\Tenancy\TenantConsistency` confere, em toda tabela de dados, que o `tenant_key` do registro é igual ao do pai (cada chave estrangeira para outra tabela de dados e `company_id`). Comando `tenants:check-consistency` (só leitura, falha se achar inconsistência). Teste em `TenantDataRulesTest` (dois lados com dados encadeados e um caso forçado). Banco local conferido: 342 vínculos, consistente, também depois de copiar os catálogos para a PASSEG.
- **`nr1_service_matches` em `tenants:copy-catalogs`:** casado pelo `factor_label` (não há ids de fator ou produto na tabela; os serviços são texto); dono comercial e revisão (`commercial_owner_id`, `reviewed_by`, `reviewed_at`) ficam nulos, então a regra só aparece em Soluções depois que a PASSEG revisar. Rodar de novo não duplica (conferido no banco local).

### Acesso da empresa PASSEG vira login no /passeg (pedido de 08/12/2026, não commitado até autorização)

- **Serviço único:** `App\Tenancy\TenantAccessProvisioner`, chamado pelo `Admin\CompanyUserController` (criar, editar, excluir), dentro da transação do Acesso. Vínculo `users.provisioned_from_user_id` (sem chave estrangeira; único por inquilino). Auditoria `tenant_access_audit_logs` no lado da Talents (origem guardada sem chave estrangeira, para a trilha sobreviver à exclusão da conta).
- **Empresa vinculada:** pelo CNPJ em `config/tenants.php` (`passeg.client_company_cnpj`, padrão `14.281.966/0001-59`, a empresa id 6 em produção; `PASSEG_COMPANY_CNPJ` só sobrescreve), comparado só pelos dígitos com o cadastrado na empresa. A PASSEG do banco local (`12.345.678/0001-90`, do `CommercialDemoSeeder`) não fica vinculada. Fluxo invisível desde 09/12/2026: a tela de Acessos da PASSEG é igual à das outras empresas; o login é criado logo após salvar o Acesso e pela rotina `tenants:provision-accesses` (a cada 10 min); Administrador da empresa = Owner, Usuário = sem permissões; falhas só no log e na auditoria (`failed`).
- **Decisões (opção mais segura):**
  - e-mail já usado por conta criada direto no `/passeg`: o Acesso é salvo, o login não é criado e a falha fica na auditoria (nunca assume a conta de lá);
  - excluir ou desativar o Acesso desativa o login mesmo que seja o último Owner ativo da PASSEG (remover acesso prevalece; o Owner pode ser reposto por outro Acesso ou pelo `tenants:create-owner`);
  - reativar o Acesso reativa a conta e o vínculo da PASSEG, mesmo que o Owner da PASSEG a tenha desativado pela Equipe de lá;
  - só o `/admin` provisiona: usuário criado pelo Administrador da empresa PASSEG no portal (`/client/users`) não vira login no `/passeg`;
  - Acesso anterior à funcionalidade ganha o login na próxima rodada da rotina ou na próxima edição.
- **Testes:** `TenantAccessProvisioningTest` (Owner no primeiro e membro sem permissões nos demais, convite com a marca e o link `/passeg`, outra empresa não cria nada, CNPJ não configurado não cria nada, desativar/reativar/editar/excluir sincronizam com auditoria, senha da Talents recusada no `/passeg` antes e depois do convite, conta criada direto no `/passeg` intocada e Acesso recusado, aviso nas telas); `TenantDataRulesTest` garante que só o provisionador troca de inquilino fora dos pontos de sistema.

### Pendente da gestão

- **SMTP da PASSEG — pendente de decisão da gestão:** por enquanto, sem SMTP próprio configurado em `/passeg/admin/settings` (aba E-mail), os e-mails da PASSEG saem pelo SMTP do `.env` (o da Talents), com o nome «PASSEG» como remetente. Comportamento isolado num único ponto, `TenantManager::useEnvSmtpForTenant()`, chamado por `applyMailSettings()` quando o inquilino não tem SMTP: a decisão da gestão (SMTP próprio obrigatório, bloquear envio etc.) muda só ali.
- **IA (Mia) e Whisper da PASSEG:** sem chave cadastrada do lado dela, recursos de IA ficam indisponíveis na PASSEG (não usam a chave da Talents). Decidir se a PASSEG terá conta própria ou se a Talents fornece.
- **Sólides:** idem, sem integração até configurar.
- **Logo da PASSEG** em alta (o Owner envia pela aba «Marca»).
