<?php

namespace App\Models;

use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * Resposta anônima de colaborador (PRD 7.14): só empresa, respostas e mês. Nada que identifique a pessoa (sem IP,
 * user agent, sessão, nome ou data exata); a exibição passa pelo grupo mínimo.
 */
class PerceptionEmployeeResponse extends Model
{
    use BelongsToTenant;

    public $timestamps = false;

    protected $fillable = ['company_id', 'answers', 'completed_month'];

    protected function casts(): array
    {
        return ['answers' => 'array'];
    }
}
