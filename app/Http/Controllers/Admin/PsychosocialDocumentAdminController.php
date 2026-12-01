<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Exceptions\PsychosocialDocumentException;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\PsychosocialDocument;
use App\Models\PsychosocialDocumentVersion;
use App\Models\Survey;
use App\Services\Psychosocial\PsychosocialDocumentService;
use App\Support\Nr1Shell\Nr1Shell;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Admin Talents: libera o subsídio AEP/PGR e o relatório técnico (parecer legado) e baixa os documentos.
 * Fluxo: liberar versão → publicar. Não há etapa de validação nem dossiê de evidências.
 */
class PsychosocialDocumentAdminController extends Controller
{
    public function __construct(private readonly PsychosocialDocumentService $documents) {}

    public function releaseSubsidy(Company $company, Survey $survey): RedirectResponse
    {
        $this->assertSurveyBelongsToCompany($company, $survey);

        if ($survey->usesReviewFlow()) {
            return $this->backToPlan($company, $survey)->with('error', 'Nesta campanha os documentos seguem o fluxo de revisão, no Parecer.');
        }

        try {
            $version = $this->documents->release($survey, PsychosocialDocument::TYPE_PGR_SUBSIDY);
        } catch (PsychosocialDocumentException $exception) {
            return $this->backToPlan($company, $survey)->with('error', $exception->getMessage());
        }

        return $version->pdf_status === PsychosocialDocumentVersion::PDF_READY
            ? $this->backToPlan($company, $survey)->with('success', "Inventário de Riscos PGR publicado no painel da empresa (versão {$version->version_number}).")
            : $this->backToPlan($company, $survey)->with('error', "A versão {$version->version_number} foi registrada, mas o PDF não foi gerado: {$version->pdf_error}");
    }

    /**
     * Liberação do relatório técnico + plano de ação no parecer legado (substitui o resumo executivo na UI).
     */
    public function releaseTechnicalReport(Company $company, Survey $survey): RedirectResponse
    {
        $this->assertSurveyBelongsToCompany($company, $survey);

        if ($survey->usesReviewFlow()) {
            return $this->backToPlan($company, $survey)->with('error', 'Nesta campanha os documentos seguem o fluxo de revisão, no Parecer.');
        }

        try {
            $version = $this->documents->release($survey, PsychosocialDocument::TYPE_TECHNICAL_REPORT);
        } catch (PsychosocialDocumentException $exception) {
            return $this->backToPlan($company, $survey)->with('error', $exception->getMessage());
        }

        return $version->pdf_status === PsychosocialDocumentVersion::PDF_READY
            ? $this->backToPlan($company, $survey)->with('success', "Inventário de Riscos Psicossocial publicado no painel da empresa (versão {$version->version_number}).")
            : $this->backToPlan($company, $survey)->with('error', "A versão {$version->version_number} foi registrada, mas o PDF não foi gerado: {$version->pdf_error}");
    }

    /**
     * Nova versão só do inventário psicossocial já publicado no painel da empresa.
     * A Mia não dispara isto: a Talents pede depois de revisar o parecer.
     */
    public function replacePublished(Company $company, Survey $survey): RedirectResponse
    {
        $this->assertSurveyBelongsToCompany($company, $survey);

        if ($survey->usesReviewFlow()) {
            return $this->backToPlan($company, $survey)->with('error', 'Nesta campanha os documentos seguem o fluxo de revisão, no Parecer.');
        }

        $updated = [];
        $errors = [];

        foreach ([PsychosocialDocument::TYPE_TECHNICAL_REPORT] as $type) {
            $current = $this->documents->currentVersion($survey, $type);
            if ($current === null || $current->pdf_status !== PsychosocialDocumentVersion::PDF_READY) {
                continue;
            }

            try {
                $version = $this->documents->release($survey, $type);
            } catch (PsychosocialDocumentException $exception) {
                $errors[] = $exception->getMessage();

                continue;
            }

            if ($version->pdf_status === PsychosocialDocumentVersion::PDF_READY) {
                $updated[] = PsychosocialDocumentService::label($type).' (versão '.$version->version_number.')';
            } else {
                $errors[] = PsychosocialDocumentService::label($type).': '.$version->pdf_error;
            }
        }

        if ($updated === [] && $errors === []) {
            return $this->backToPlan($company, $survey)->with('error', 'Nenhum arquivo publicado para atualizar.');
        }

        if ($updated === []) {
            return $this->backToPlan($company, $survey)->with('error', implode(' ', $errors));
        }

        $message = 'Arquivos atualizados no painel da empresa: '.implode(', ', $updated).'.';
        if ($errors !== []) {
            $message .= ' '.implode(' ', $errors);
        }

        return $this->backToPlan($company, $survey)->with('success', $message);
    }

    public function download(Request $request, Company $company, Survey $survey, string $type): SymfonyResponse
    {
        $this->assertSurveyBelongsToCompany($company, $survey);

        $version = $this->documents->currentVersion($survey, $type);
        abort_if($version === null, 404);

        $inline = $request->boolean('inline');

        try {
            return $this->documents->download($version, $request->user(), $request->ip(), $inline);
        } catch (PsychosocialDocumentException $exception) {
            if ($inline || $request->expectsJson()) {
                abort(422, $exception->getMessage());
            }

            return $this->backToPlan($company, $survey)->with('error', $exception->getMessage());
        }
    }

    public function preview(Company $company, Survey $survey, string $type): SymfonyResponse
    {
        $this->assertSurveyBelongsToCompany($company, $survey);

        return $this->documents->preview($survey, $type);
    }

    private function backToPlan(Company $company, Survey $survey): RedirectResponse
    {
        return redirect(Nr1Shell::parecerUrl($survey));
    }

    private function assertSurveyBelongsToCompany(Company $company, Survey $survey): void
    {
        abort_unless((int) $survey->company_id === (int) $company->id, 404);
    }
}
