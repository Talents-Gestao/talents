<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Finance\Dre;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** URLs antigas (/admin/financeiro/dre…): 301 para a página única; a permissão é checada no destino. */
class DreLegacyRedirectController extends Controller
{
    public function __invoke(Request $request, ?string $path = null): RedirectResponse
    {
        $route = match ($path) {
            'exportar/pdf' => 'admin.dre.exportar.pdf',
            'exportar/excel' => 'admin.dre.exportar.excel',
            default => 'admin.dre.index',
        };

        return redirect()->route($route, $request->query(), 301);
    }
}
