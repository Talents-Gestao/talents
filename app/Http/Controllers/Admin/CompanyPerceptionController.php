<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\PerceptionOnboardingResponse;
use App\Support\Perception\PerceptionEmployeeLinks;
use App\Support\Perception\PerceptionEmployeeResults;
use App\Support\Perception\PerceptionOwnerLinks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** Boas-vindas da empresa no admin (PRD 7.14): link dos colaboradores, respostas e resultado agregado. */
class CompanyPerceptionController extends Controller
{
    public function __construct(
        private readonly PerceptionEmployeeLinks $links,
        private readonly PerceptionOwnerLinks $ownerLinks,
    ) {}

    public function show(Company $company, PerceptionEmployeeResults $results): Response
    {
        $ownerLink = $this->ownerLinks->summary($company);

        return Inertia::render('Admin/Companies/Perception', [
            'company' => $company->only('id', 'name'),
            'link' => $this->links->summary($company),
            'ownerLink' => $ownerLink + ['qr_url' => $ownerLink['active'] ? route('admin.companies.perception.owner.qr', $company) : null],
            'ownerResponsesCount' => PerceptionOnboardingResponse::query()->where('company_id', $company->id)->count(),
            'results' => $results->forCompany($company),
        ]);
    }

    public function ownerQr(Company $company): HttpResponse
    {
        $link = $this->ownerLinks->forCompany($company);
        abort_if($link === null || ! $link->active, 404);

        return response($this->ownerLinks->qrSvg($link), 200, [
            'Content-Type' => 'image/svg+xml',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function ownerRelease(Request $request, Company $company): RedirectResponse
    {
        $this->ownerLinks->release($company, $request->user());

        return back()->with('success', 'Link do empresário gerado.');
    }

    public function ownerDeactivate(Company $company): RedirectResponse
    {
        $link = $this->ownerLinks->forCompany($company);
        abort_if($link === null, 404);
        $this->ownerLinks->deactivate($link);

        return back()->with('success', 'Link do empresário desativado.');
    }

    public function ownerRegenerate(Company $company): RedirectResponse
    {
        $link = $this->ownerLinks->forCompany($company);
        abort_if($link === null, 404);
        $this->ownerLinks->regenerate($link);

        return back()->with('success', 'Novo link do empresário gerado. O anterior deixou de funcionar.');
    }

    public function qr(Company $company): HttpResponse
    {
        $link = $this->links->forCompany($company);
        abort_if($link === null || ! $link->active, 404);

        return response($this->links->qrSvg($link), 200, [
            'Content-Type' => 'image/svg+xml',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function deactivate(Company $company): RedirectResponse
    {
        $link = $this->links->forCompany($company);
        abort_if($link === null, 404);
        $this->links->deactivate($link);

        return back()->with('success', 'Link desativado: ninguém mais responde por ele.');
    }

    public function regenerate(Company $company): RedirectResponse
    {
        $link = $this->links->forCompany($company);
        abort_if($link === null, 404);
        $this->links->regenerate($link);

        return back()->with('success', 'Novo link gerado. O anterior deixou de funcionar.');
    }
}
