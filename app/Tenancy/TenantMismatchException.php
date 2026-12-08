<?php

namespace App\Tenancy;

use Illuminate\Database\Eloquent\Model;
use RuntimeException;

/** Tentativa de gravar um registro em outro inquilino (ou de trocar o inquilino de um registro). */
class TenantMismatchException extends RuntimeException
{
    public static function forModel(Model $model, string $given, string $current): self
    {
        return new self(sprintf(
            'Registro %s com inquilino «%s» fora do inquilino corrente «%s».',
            $model::class,
            $given,
            $current,
        ));
    }
}
