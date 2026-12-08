# Inquilino PASSEG — passos de infraestrutura (Murilo)

Nada aqui muda a Talents: o banco `talents`, as URLs, os cookies e o disco da Talents continuam iguais. Estes passos só valem **depois do merge da fase A** (PR «feat(inquilino): base do inquilino PASSEG em /passeg»).

## Uma vez, na implantação

1. **Deploy normal** do PR pelo Coolify. O `docker/entrypoint.sh` agora roda, depois do `migrate`, o `php artisan tenants:migrate --force`. Enquanto o banco da PASSEG não existe, ele só avisa («banco talents_passeg inacessível») e o deploy segue.
2. **Criar o banco da PASSEG** no mesmo Postgres do stack (mesmo usuário e senha do `.env`; nenhuma variável nova):
   ```bash
   docker compose exec app php artisan tenants:create-database passeg
   docker compose exec app php artisan tenants:migrate --tenant=passeg --force
   docker compose exec app php artisan tenants:list        # «Banco pronto: sim» nas duas linhas
   ```
   Alternativa sem artisan: `CREATE DATABASE talents_passeg;` no contêiner `postgres` com o mesmo usuário do `DB_USERNAME`.
3. **Criar o primeiro Owner da PASSEG** (nome e e-mail definidos pela gestão):
   ```bash
   docker compose exec app php artisan tenants:create-owner passeg --name="Nome" --email=pessoa@passeg.com.br
   ```
   O convite sai pelo SMTP do `.env` (o da Talents) até a PASSEG configurar o SMTP dela em `/passeg/admin/settings`. Com `--no-mail`, o link aparece no terminal.
4. **Copiar os catálogos da Talents para a PASSEG** (depois do merge da fase D; só lê a Talents):
   ```bash
   docker compose exec app php artisan tenants:copy-catalogs passeg --dry-run   # confere o que será copiado
   docker compose exec app php artisan tenants:copy-catalogs passeg
   ```
   Rodar de novo não duplica nada: tabela que já tem dados na PASSEG é pulada.
5. **Backup:** incluir o banco `talents_passeg` na rotina de backup (hoje provavelmente só `talents` é copiado).

## A cada deploy

Nada manual: o entrypoint migra o banco da Talents (`migrate`) e o da PASSEG (`tenants:migrate`).

**Fase E (marca em e-mails e documentos):** só uma migration aditiva (`tenant_brand_settings`, criada nos dois bancos; a Talents não a lê). Nenhuma variável nova. O logo da PASSEG fica em `storage/app/public/tenants/passeg/brand/` (mesmo volume) e é servido por `/storage/tenants/passeg/...`: o `docker/entrypoint.sh` já roda o `storage:link`, nada a fazer.

## O que não muda

- Proxy/Traefik e nginx: nenhuma regra nova. `/passeg/...` chega ao mesmo app; o Laravel trata o prefixo.
- Variáveis de ambiente: nenhuma nova.
- Fila e scheduler: os mesmos contêineres; cada job leva o inquilino no payload e o scheduler roda os comandos em cada inquilino (`tenants:run`).
- Arquivos da PASSEG ficam no mesmo volume `talents_storage`, em `storage/app/tenants/passeg/` e `storage/app/public/tenants/passeg/`.

## Reversão

Rollback do deploy anterior no Coolify. O banco `talents_passeg` pode ficar (não é lido pela versão anterior) ou ser apagado com `DROP DATABASE talents_passeg;` se a PASSEG ainda não tiver dados.
