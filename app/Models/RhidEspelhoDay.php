<?php

namespace App\Models;

use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RhidEspelhoDay extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'import_id',
        'ref_date',
        'row_json',
    ];

    protected function casts(): array
    {
        return [
            'ref_date' => 'date',
            'row_json' => 'array',
        ];
    }

    public function import(): BelongsTo
    {
        return $this->belongsTo(RhidEspelhoImport::class, 'import_id');
    }
}
