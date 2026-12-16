<?php

declare(strict_types=1);

namespace App\Tenancy;

use App\Enums\UserRole;
use App\Models\TenantCrossAction;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Autoria dos registros da PASSEG gravados pela equipe da Talents ({@see RecordTenantContext}). O usuário da Talents
 * não existe no inquilino da PASSEG; gravar o id dele deixaria autor vazio (ou quebrado) nas telas do /passeg. Durante a
 * ação, toda coluna de usuário (FK para `users` ou coluna `user_id` / `*_by`) com o id do usuário da Talents recebe o
 * id do usuário-sistema «Equipe Talents» do inquilino dos dados: um registro real, inativo, sem vínculo nem senha
 * utilizável, que não entra na equipe nem faz login. Quem fez de fato fica em {@see TenantCrossAction}.
 */
final class TenantAuthorship
{
    public const NAME = 'Equipe Talents';

    /** E-mail reservado (domínio .invalid, RFC 2606): nunca recebe e-mail nem colide com cadastro real. */
    public const EMAIL = 'equipe-talents@sistema.invalid';

    /** @var array<string, list<string>> tabela → colunas de usuário */
    private static array $columns = [];

    private ?User $actor = null;

    /** @var array<string, int> inquilino → id do usuário-sistema */
    private array $systemIds = [];

    public function __construct(private readonly TenantManager $tenants) {}

    /** Usuário da Talents que age sobre os dados durante a ação (null fora dela). */
    public function actingAs(?User $actor): void
    {
        $this->actor = $actor;
    }

    public function actor(): ?User
    {
        return $this->actor;
    }

    /** «Equipe Talents» do inquilino corrente (criado na primeira gravação). */
    public function systemUser(): User
    {
        $key = $this->tenants->current()->key;
        if (isset($this->systemIds[$key]) && ($user = User::query()->find($this->systemIds[$key])) !== null) {
            return $user;
        }

        $user = User::query()->where('email', self::EMAIL)->first() ?? User::query()->create([
            'name' => self::NAME,
            'email' => self::EMAIL,
            'password' => Str::random(64),
            'role' => UserRole::SuperAdmin,
            'is_active' => false,
            'is_owner' => false,
        ]);
        $this->systemIds[$key] = (int) $user->id;

        return $user;
    }

    /** Evento eloquent.saving: troca o id do usuário da Talents pelo da «Equipe Talents» nas colunas de usuário. */
    public function saving(Model $model): void
    {
        if ($this->actor === null || ! $this->tenants->inDataContext() || $model instanceof TenantCrossAction) {
            return;
        }
        if ($model instanceof User && $model->getAttribute('email') === self::EMAIL) {
            return;
        }

        $actorId = (int) $this->actor->getKey();
        $columns = null;
        foreach ($model->getDirty() as $column => $value) {
            if (! is_numeric($value) || (int) $value !== $actorId || $column === $model->getKeyName()) {
                continue;
            }
            $columns ??= $this->userColumns($model->getTable());
            if (in_array($column, $columns, true) || $column === 'user_id' || str_ends_with($column, '_by')) {
                $model->setAttribute($column, $this->systemUser()->getKey());
            }
        }
    }

    /** @return list<string> colunas da tabela com FK para `users` */
    private function userColumns(string $table): array
    {
        if (! array_key_exists($table, self::$columns)) {
            self::$columns[$table] = [];
            foreach (Schema::getForeignKeys($table) as $foreign) {
                if (($foreign['foreign_table'] ?? null) === 'users') {
                    array_push(self::$columns[$table], ...$foreign['columns']);
                }
            }
        }

        return self::$columns[$table];
    }
}
