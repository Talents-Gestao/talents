<?php

declare(strict_types=1);

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\PerceptionOwnerLink;
use App\Support\Perception\PerceptionOwnerLinks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Card «Link do empresário» do portal (PRD 7.14), só para company_admin. A empresa vem sempre do workspace ativo,
 * nunca da requisição.
 */
class OwnerInviteController extends Controller
{
    public function __construct(private readonly PerceptionOwnerLinks $links) {}

    public function qr(Request $request): Response
    {
        $link = $this->activeLink($request);

        return response($this->links->qrSvg($link), 200, [
            'Content-Type' => 'image/svg+xml',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function release(Request $request): RedirectResponse
    {
        $this->links->release($this->company($request), $request->user());

        return back()->with('success', 'Link do empresário gerado.');
    }

    public function deactivate(Request $request): RedirectResponse
    {
        $link = $this->links->forCompany($this->company($request));
        abort_if($link === null, 404);
        $this->links->deactivate($link);

        return back()->with('success', 'Link do empresário desativado.');
    }

    public function regenerate(Request $request): RedirectResponse
    {
        $link = $this->links->forCompany($this->company($request));
        abort_if($link === null, 404);
        $this->links->regenerate($link);

        return back()->with('success', 'Novo link do empresário gerado. O anterior deixou de funcionar.');
    }

    private function company(Request $request): Company
    {
        $company = $request->user()->contextCompany();
        abort_if($company === null, 403);

        return $company;
    }

    private function activeLink(Request $request): PerceptionOwnerLink
    {
        $link = $this->links->forCompany($this->company($request));
        abort_if($link === null || ! $link->active, 404);

        return $link;
    }
}
