<?php

declare(strict_types=1);

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\PerceptionEmployeeLink;
use App\Support\Perception\PerceptionEmployeeLinks;
use App\Support\Perception\PerceptionWelcome;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Card «Convide sua equipe» do portal (PRD 7.14), só para company_admin. A empresa vem sempre do workspace ativo,
 * nunca da requisição.
 */
class TeamInviteController extends Controller
{
    public function __construct(
        private readonly PerceptionEmployeeLinks $links,
        private readonly PerceptionWelcome $welcome,
    ) {}

    public function qr(Request $request): Response
    {
        $link = $this->activeLink($request);

        return response($this->links->qrSvg($link), 200, [
            'Content-Type' => 'image/svg+xml',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** Libera o link quando o company_admin já respondeu o questionário (ex.: respondeu em outro workspace). */
    public function release(Request $request): RedirectResponse
    {
        $company = $this->company($request);
        abort_unless($this->welcome->completed($request->user()), 403);

        $this->links->release($company, $request->user());

        return back()->with('success', 'Link dos colaboradores liberado.');
    }

    public function deactivate(Request $request): RedirectResponse
    {
        $link = $this->links->forCompany($this->company($request));
        abort_if($link === null, 404);
        $this->links->deactivate($link);

        return back()->with('success', 'Link desativado: ninguém mais responde por ele.');
    }

    public function regenerate(Request $request): RedirectResponse
    {
        $link = $this->links->forCompany($this->company($request));
        abort_if($link === null, 404);
        $this->links->regenerate($link);

        return back()->with('success', 'Novo link gerado. O anterior deixou de funcionar.');
    }

    private function company(Request $request): Company
    {
        $company = $request->user()->contextCompany();
        abort_if($company === null, 403);

        return $company;
    }

    private function activeLink(Request $request): PerceptionEmployeeLink
    {
        $link = $this->links->forCompany($this->company($request));
        abort_if($link === null || ! $link->active, 404);

        return $link;
    }
}
