<?php

namespace App\Support;

use App\Tenancy\TenantBrand;

class TalentsLogoDataUri
{
    /**
     * Logo do inquilino corrente como data URI para DomPDF (na Talents, o logo da Talents; no inquilino sem logo, null
     * e o documento mostra o nome).
     */
    public static function get(): ?string
    {
        return TenantBrand::logoDataUri();
    }
}
