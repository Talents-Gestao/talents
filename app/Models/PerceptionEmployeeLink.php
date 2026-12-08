<?php

namespace App\Models;

use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Link público dos colaboradores de uma empresa (PRD 7.14). Busca pelo hash do token; o token fica criptografado
 * só para ser mostrado de novo a quem administra o link.
 */
class PerceptionEmployeeLink extends Model
{
    use BelongsToTenant;

    protected $fillable = ['company_id', 'token_hash', 'token_encrypted', 'active', 'released_at', 'released_by', 'regenerated_at'];

    protected $hidden = ['token_hash', 'token_encrypted'];

    protected function casts(): array
    {
        return [
            'token_encrypted' => 'encrypted',
            'active' => 'boolean',
            'released_at' => 'datetime',
            'regenerated_at' => 'datetime',
        ];
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function releasedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'released_by');
    }
}
