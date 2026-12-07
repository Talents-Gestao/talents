<?php

declare(strict_types=1);

namespace App\Http\Controllers\Nr1;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Survey;
use App\Models\SurveyTemplate;
use App\Services\Nr1\Nr1QuestionnairePdf;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * «Baixar questionário» (PDF com as 39 afirmações do instrumento V11). Admin Talents: por campanha (tela Campanha NR-1)
 * e pelo template (Mapeamentos da empresa). Administrador da empresa: só campanhas da própria empresa (rota do portal com
 * `company_admin`). Campanha do modelo anterior ou template sem o instrumento V11: 404.
 */
class QuestionnaireController extends Controller
{
    public function __construct(private readonly Nr1QuestionnairePdf $questionnaire) {}

    public function adminSurvey(Company $company, Survey $survey): Response
    {
        abort_unless((int) $survey->company_id === (int) $company->id, Response::HTTP_NOT_FOUND);

        return $this->forSurvey($survey);
    }

    public function adminTemplate(SurveyTemplate $template): Response
    {
        $version = $this->questionnaire->versionForTemplate($template);
        abort_if($version === null, Response::HTTP_NOT_FOUND);

        return $this->questionnaire->download($version);
    }

    public function client(Request $request, Survey $survey): Response
    {
        abort_unless((int) $survey->company_id === (int) $request->user()->company_id, Response::HTTP_NOT_FOUND);

        return $this->forSurvey($survey);
    }

    private function forSurvey(Survey $survey): Response
    {
        $version = $this->questionnaire->versionForSurvey($survey);
        abort_if($version === null, Response::HTTP_NOT_FOUND);

        return $this->questionnaire->download($version);
    }
}
