<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Tenancy\RecordTenantContext;
use Illuminate\Http\RedirectResponse;

/**
 * Endereço antigo da ficha somente leitura de cliente da PASSEG: a Talents opera esses clientes pela ficha normal
 * ({@see RecordTenantContext}); o endereço só redireciona (links salvos).
 */
class ForeignCompanyController extends Controller
{
    public function show(int $foreignCompany): RedirectResponse
    {
        return redirect()->route('admin.companies.show', $foreignCompany);
    }
}
