<?php

namespace App\Models;

use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * Respostas das 7 perguntas do empresário pelo link da empresa (PRD 7.14): só empresa, respostas e mês. Sem user_id,
 * sem IP e sem chave que ligue à resposta da pesquisa NR-1. Uma por empresa e mês (restrição única).
 */
class PerceptionOwnerResponse extends Model
{
    use BelongsToTenant;

    public $timestamps = false;

    protected $fillable = ['company_id', 'answers', 'video_completed', 'completed_month'];

    protected function casts(): array
    {
        return ['answers' => 'array', 'video_completed' => 'boolean'];
    }
}
