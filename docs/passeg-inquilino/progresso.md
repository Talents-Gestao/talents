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

- **Branch/PR:** `feat/passeg-inquilino-base` (PR registrado abaixo).
- **Entrou:** `config/tenants.php`; `App\Tenancy\{Tenant, TenantManager, TenantBrand}`; middlewares `IdentifyTenant` (global, primeiro), `EnsureUserBelongsToTenant` (web) e `tenant.landing`; fila com o inquilino no payload; scheduler por inquilino (`tenants:run`); comandos `tenants:list`, `tenants:run`, `tenants:migrate`, `tenants:create-database`, `tenants:create-owner`; prop Inertia `tenant`; marca padrão do inquilino no `<head>` (tema, título); `entrypoint.sh` migra os inquilinos.
- **Migrations:** nenhuma nova. O banco `talents_passeg` recebe as existentes.
- **Testes:** `tests/Feature/Tenancy/TenantIsolationTest.php` (16 testes): contas e senhas separadas com o mesmo e-mail, sessão de um lado recusada no outro, dados só no próprio banco, admin da PASSEG só com clientes da PASSEG, troca de banco/cache/disco/cookie/chave, cache e criptografia isolados, URLs com `/passeg`, job no inquilino de quem despachou, landing só na Talents, `/entrar/passeg` continua da Talents, `tenants:create-owner` só no banco da PASSEG e convite com `/passeg`.
- **Pendente:** caminhos fixos no front (`/admin/`, `/client/`, `/nr1`) e rótulos «Talents» (fase B); e-mails e PDFs ainda com a marca da Talents (fase E).
