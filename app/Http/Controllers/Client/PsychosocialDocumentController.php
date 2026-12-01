<?php

declare(strict_types=1);

namespace App\Http\Controllers\Client;

use App\Exceptions\PsychosocialDocumentException;
use App\Http\Controllers\Controller;
use App\Models\Survey;
use App\Services\Psychosocial\PsychosocialDocumentService;
use App\Services\Psychosocial\ReviewRoundService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class PsychosocialDocumentController extends Controller
{
    public function __construct(private readonly PsychosocialDocumentService $documents) {}

    public function download(Request $request, Survey $survey, string $type): SymfonyResponse
    {
        $this->authorizeSurvey($request, $survey);

        // Campanha V11: só os dois documentos finais, e só a versão PUBLICADA (subsídio fica oculto).
        $version = $survey->usesReviewFlow()
            ? app(ReviewRoundService::class)->publishedVersion($survey, $type)
            : $this->documents->currentVersion($survey, $type);
        abort_if($version === null, 404);

        try {
            return $this->documents->download($version, $request->user(), $request->ip());
        } catch (PsychosocialDocumentException $exception) {
            return response($exception->getMessage(), SymfonyResponse::HTTP_CONFLICT, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }
    }

    private function authorizeSurvey(Request $request, Survey $survey): void
    {
        abort_unless((int) $survey->company_id === (int) $request->user()->company_id, 404);
    }
}
