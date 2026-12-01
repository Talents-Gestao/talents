<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Exceptions\PsychosocialDocumentException;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\PsychosocialDocumentVersion;
use App\Models\Survey;
use App\Services\ExecutiveBriefService;
use App\Support\Nr1Shell\Nr1Shell;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class ExecutiveBriefAdminController extends Controller
{
    public function __construct(private readonly ExecutiveBriefService $service) {}

    public function release(Company $company, Survey $survey): RedirectResponse
    {
        $this->assertSurveyBelongsToCompany($company, $survey);

        if ($survey->usesReviewFlow()) {
            return redirect(Nr1Shell::parecerUrl($survey))
                ->with('error', 'Nesta campanha os documentos seguem o fluxo de revisão, no Parecer.');
        }

        $version = $this->service->release($survey);

        $redirect = redirect(Nr1Shell::parecerUrl($survey));

        return $version->pdf_status === PsychosocialDocumentVersion::PDF_READY
            ? $redirect->with('success', "Resumo executivo liberado (versão {$version->version_number}).")
            : $redirect->with('error', "A versão {$version->version_number} foi registrada, mas o PDF não foi gerado: {$version->pdf_error}");
    }

    public function download(Request $request, Company $company, Survey $survey): SymfonyResponse
    {
        $this->assertSurveyBelongsToCompany($company, $survey);

        $version = $this->service->currentVersion($survey);
        abort_if($version === null, 404);

        $inline = $request->boolean('inline');

        try {
            return $this->service->download($version, $request->user(), $request->ip(), $inline);
        } catch (PsychosocialDocumentException $exception) {
            if ($inline || $request->expectsJson()) {
                abort(422, $exception->getMessage());
            }

            return redirect(Nr1Shell::parecerUrl($survey))->with('error', $exception->getMessage());
        }
    }

    /**
     * Pré-visualização ao vivo (sem liberar versão) para o modal do parecer.
     */
    public function preview(Company $company, Survey $survey): SymfonyResponse
    {
        $this->assertSurveyBelongsToCompany($company, $survey);

        return $this->service->preview($survey);
    }

    private function assertSurveyBelongsToCompany(Company $company, Survey $survey): void
    {
        abort_unless((int) $survey->company_id === (int) $company->id, 404);
    }
}
