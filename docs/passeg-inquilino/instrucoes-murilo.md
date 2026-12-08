# Inquilino PASSEG — passos de infraestrutura (Murilo)

**Banco único (decisão da gestão de 08/12/2026):** a PASSEG usa o **mesmo banco** da Talents (`talents`), com cada registro marcado por `tenant_key`. **Não criar banco novo**: o `talents_passeg` e os comandos `tenants:create-database` e `tenants:migrate` deixaram de existir. Nada muda na Talents: URLs, cookies, disco e dados continuam iguais (todo dado existente fica com `tenant_key = 'talents'`).

> ## ⚠️ Antes de começar: três regras obrigatórias
>
> 1. **Backup do banco `talents` é OBRIGATÓRIO antes do deploy.** Sem backup conferido, não fazer o deploy.
> 2. **Fazer o deploy FORA DO HORÁRIO DE USO.** A migration altera 157 tabelas (uma coluna nova e um índice em cada).
> 3. **Depois que a PASSEG tiver dados, NÃO fazer rollback do deploy.** A versão anterior não sabe separar os inquilinos e **mistura os dados dos dois lados** (a Talents passaria a ver os dados da PASSEG e vice-versa). Em caso de problema: **tirar o `/passeg` do ar ou corrigir para frente**. Rollback do deploy só é seguro enquanto a PASSEG não tiver nenhum dado.

## Uma vez, na implantação

1. **Backup do banco `talents`** antes do deploy (obrigatório, ver acima).
2. **Deploy normal** pelo Coolify, **fora do horário de uso**. O `docker/entrypoint.sh` roda só o `php artisan migrate --force` de sempre, que aplica:
   - `2026_12_09_100000_add_tenant_key_to_tenant_tables`: coluna `tenant_key` (padrão `talents`) e índice em 157 tabelas; unicidades globais passam a ser por inquilino. Aditiva, com `down`.
   - `2026_12_09_110000_add_tenant_key_to_password_reset_tokens`: recria a tabela de tokens de senha com chave `tenant_key` + e-mail, copiando os tokens existentes (convites pendentes continuam valendo).
   Em produção a primeira leva alguns segundos (um `ALTER TABLE` por tabela, com valor padrão constante: o Postgres não reescreve as linhas).
3. **Conferir:**
   ```bash
   docker compose exec app php artisan tenants:list            # talents (raiz) e passeg (/passeg)
   docker compose exec app php artisan migrate:status | tail -3
   ```
4. **Copiar os catálogos da Talents para a PASSEG** (só lê linhas da Talents; grava linhas novas da PASSEG):
   ```bash
   docker compose exec app php artisan tenants:copy-catalogs passeg --dry-run   # confere
   docker compose exec app php artisan tenants:copy-catalogs passeg
   ```
   Rodar de novo não duplica nada. Os vínculos fator NR-1 → serviço (`nr1_service_matches`) vêm sem revisão: só aparecem em Soluções depois que a PASSEG revisar.
5. **Conferir a consistência** (só lê; precisa terminar com «Consistente»):
   ```bash
   docker compose exec app php artisan tenants:check-consistency
   ```
6. **Criar o primeiro Owner da PASSEG** (nome e e-mail definidos pela gestão; o mesmo e-mail pode já existir na Talents):
   ```bash
   docker compose exec app php artisan tenants:create-owner passeg --name="Nome" --email=pessoa@passeg.com.br
   ```
   O convite sai pelo SMTP do `.env` (o da Talents) até a PASSEG configurar o SMTP dela em `/passeg/admin/settings`. Com `--no-mail`, o link aparece no terminal.
7. **Banco `talents_passeg`:** se chegou a ser criado em algum ambiente, não é mais lido por nada. Pode ser apagado (`DROP DATABASE talents_passeg;`) depois de conferir que está vazio; não há o que migrar dele.

## A cada deploy

Nada manual: o entrypoint roda o `migrate` do banco único.

## O que não muda

- Proxy/Traefik e nginx: nenhuma regra nova. `/passeg/...` chega ao mesmo app; o Laravel trata o prefixo.
- Variáveis de ambiente: nenhuma nova.
- Fila e scheduler: os mesmos contêineres; cada job leva o inquilino no payload (job sem inquilino falha) e o scheduler roda os comandos em cada inquilino (`tenants:run`).
- Arquivos da PASSEG ficam no mesmo volume `talents_storage`, em `storage/app/tenants/passeg/` e `storage/app/public/tenants/passeg/` (logo servido por `/storage/tenants/passeg/...`; o entrypoint já roda o `storage:link`).
- Backup: o mesmo do banco `talents` (agora inclui os dados da PASSEG).

## Reversão

> **⚠️ Depois que a PASSEG tiver dados, rollback do deploy MISTURA os dados dos dois lados.** Em caso de problema, tirar o `/passeg` do ar ou corrigir para frente; não voltar a versão.

- **Enquanto a PASSEG não tiver nenhum dado:** rollback do deploy anterior no Coolify. As colunas `tenant_key` ficam no banco e não atrapalham a versão anterior (têm valor padrão); se quiser removê-las, `php artisan migrate:rollback --step=2` (com o backup em mãos).
- **Depois que a PASSEG tiver dados:** não fazer rollback. Avisar a equipe de desenvolvimento para tirar o `/passeg` do ar ou corrigir para frente.
