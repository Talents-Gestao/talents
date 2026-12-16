<?php

namespace App\Http\Controllers\Survey;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Nr1OrientationVideo;
use App\Models\Nr1Training;
use App\Models\SurveyAnswer;
use App\Models\SurveyAudienceLink;
use App\Models\SurveyResponse;
use App\Services\Nr1\Nr1JourneyBuilder;
use App\Services\Nr1\Nr1OrientationVideoService;
use App\Services\Nr1\Nr1TrainingService;
use App\Services\SurveyDuplicateGuard;
use App\Services\SurveyPublicEntry;
use App\Services\SurveyResultCalculator;
use App\Support\Nr1ResponseScale;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class PublicSurveyController extends Controller
{
    public function thanks(string $token): InertiaResponse
    {
        $entry = SurveyPublicEntry::resolve($token);
        abort_if($entry === null, 404);

        return Inertia::render('Survey/ThankYou', [
            'surveyTitle' => $entry['survey']->title,
        ]);
    }

    public function show(Request $request, string $token, Nr1JourneyBuilder $journey): InertiaResponse|RedirectResponse
    {
        // Só setores ativos na escolha do respondente (desativados ficam no histórico).
        $entry = SurveyPublicEntry::resolve($token, ['template.sections.questions', 'company.departments' => fn ($query) => $query->where('is_active', true)->orderBy('name')]);
        abort_if($entry === null, 404);

        $survey = $entry['survey'];
        $link = $entry['link'];

        $closedReason = SurveyPublicEntry::closureReason($survey, $link);
        if ($closedReason !== null) {
            return Inertia::render('Survey/Closed', [
                'message' => match ($closedReason) {
                    'inactive' => 'Esta pesquisa não está ativa no momento.',
                    'not_started' => 'Esta pesquisa ainda não iniciou.',
                    'ended' => 'Esta pesquisa já foi encerrada.',
                    default => 'Esta pesquisa não está ativa no momento.',
                },
            ]);
        }

        $invitation = $request->query('convite');
        $blocked = SurveyDuplicateGuard::blockReasonForView($request, $survey, $link, is_string($invitation) ? $invitation : null);
        if ($blocked !== null) {
            return Inertia::render('Survey/Closed', ['message' => SurveyDuplicateGuard::message($blocked)]);
        }

        $journeyPayload = $journey->build(
            $survey,
            $link,
            fn (Nr1Training $training) => route('survey.public.training-material', [$token, $training->id]),
            $token,
        );

        return Inertia::render('Survey/Take', [
            'survey' => $survey,
            'entryToken' => $token,
            // Campanha V11: «Minha jornada» (orientação + só o treinamento contratado e liberado a este público).
            'journey' => $journeyPayload,
            'videos' => $journeyPayload['videos'] ?? app(Nr1OrientationVideoService::class)->publicVideosForSurvey($survey, $token),
            'audience' => $link?->audience,
            'audienceLabel' => $link?->label(),
            'invitation' => is_string($invitation) ? $invitation : null,
            'collectDemographics' => $survey->collectsDemographics(),
            'clientDraft' => (bool) config('nr1.collection.client_draft', false),
            'likertLabels' => Nr1ResponseScale::FREQUENCY,
            'agreementLabels' => Nr1ResponseScale::AGREEMENT,
            'ageRanges' => [
                '18-24' => '18 a 24',
                '25-34' => '25 a 34',
                '35-44' => '35 a 44',
                '45-54' => '45 a 54',
                '55+' => '55+',
            ],
            'tenureRanges' => [
                '0-1' => 'Menos de 1 ano',
                '1-3' => '1 a 3 anos',
                '3-5' => '3 a 5 anos',
                '5+' => 'Mais de 5 anos',
            ],
        ]);
    }

    /**
     * Arquivo de um treinamento, só para o público a que ele foi contratado e liberado, com a campanha aberta.
     */
    public function trainingMaterial(string $token, int $training)
    {
        $entry = SurveyPublicEntry::resolve($token);
        abort_if($entry === null || $entry['link'] === null, 404);
        abort_if(SurveyPublicEntry::closureReason($entry['survey'], $entry['link']) !== null, 404);
        abort_unless($entry['survey']->usesReviewFlow(), 404);

        $row = Nr1Training::query()
            ->whereKey($training)
            ->where('survey_id', $entry['survey']->id)
            ->where('audience', $entry['link']->audience)
            ->whereNotNull('contracted_at')
            ->whereNotNull('released_at')
            ->whereNotNull('material_path')
            ->first();
        abort_if($row === null || ! Storage::disk(Nr1TrainingService::DISK)->exists($row->material_path), 404);

        return Storage::disk(Nr1TrainingService::DISK)->download($row->material_path, $row->material_name ?? 'material', ['Cache-Control' => 'private, no-store']);
    }

    /**
     * Stream do vídeo de abertura/encerramento exigido pela campanha (token da pesquisa válido e aberto).
     */
    public function orientationVideo(string $token, Nr1OrientationVideo $video)
    {
        $entry = SurveyPublicEntry::resolve($token);
        abort_if($entry === null, 404);

        $survey = $entry['survey'];
        abort_if(SurveyPublicEntry::closureReason($survey, $entry['link']) !== null, 404);
        abort_unless($survey->usesReviewFlow(), 404);
        abort_unless($video->is_active, 404);

        $allowed = ($survey->intro_video_required && (int) $survey->intro_video_id === (int) $video->id && $video->role === Nr1OrientationVideo::ROLE_INTRO)
            || ($survey->closing_video_required && (int) $survey->closing_video_id === (int) $video->id && $video->role === Nr1OrientationVideo::ROLE_CLOSING);
        abort_unless($allowed, 404);

        return $video->toHttpResponse();
    }

    public function submit(Request $request, string $token, SurveyResultCalculator $calculator): RedirectResponse
    {
        $entry = SurveyPublicEntry::resolve($token, ['template.sections.questions']);
        abort_if($entry === null, 404);

        $survey = $entry['survey'];
        /** @var SurveyAudienceLink|null $link */
        $link = $entry['link'];

        if (SurveyPublicEntry::closureReason($survey, $link) !== null) {
            abort(403);
        }

        $questionIds = $survey->template->sections->flatMap->questions->pluck('id')->all();
        // Empresário pelo link da empresa (público «Gestão»): sem setor, para ficar fora das médias por setor.
        $isManagement = $link?->audience === SurveyAudienceLink::AUDIENCE_MANAGEMENT;
        $hasDepartments = ! $isManagement && Department::query()->where('company_id', $survey->company_id)->active()->exists();

        $rules = [
            'answers' => ['required', 'array'],
            'department_id' => [
                Rule::requiredIf($hasDepartments),
                'nullable',
                'exists:departments,id',
            ],
            'age_range' => ['nullable', 'string', 'max:32'],
            'tenure_range' => ['nullable', 'string', 'max:32'],
            'invitation' => ['nullable', 'string', 'max:128'],
            'submission_key' => ['nullable', 'string', 'max:64'],
        ];

        foreach ($questionIds as $qid) {
            $rules['answers.'.$qid] = ['required', 'integer', 'min:1', 'max:5'];
        }

        $data = $request->validate($rules);

        if ($isManagement) {
            $data['department_id'] = null;
        }

        if (! empty($data['department_id'])) {
            abort_unless(
                Department::query()->where('id', $data['department_id'])->where('company_id', $survey->company_id)->active()->exists(),
                422
            );
        }

        $collectsDemographics = $survey->collectsDemographics();
        $invitation = $data['invitation'] ?? null;
        $submissionKey = $data['submission_key'] ?? null;

        // Duplo clique ou reenvio da mesma tela: a primeira resposta vale e nada é gravado de novo.
        if (! SurveyDuplicateGuard::claimSubmission($survey, $submissionKey)) {
            return redirect()->route('survey.public.thanks', ['token' => $token]);
        }

        // Convite consumido e resposta gravada na mesma transação: se algo falhar, o convite não se perde.
        $blocked = DB::transaction(function () use ($request, $survey, $link, $invitation, $data, $collectsDemographics): ?string {
            $blocked = SurveyDuplicateGuard::consume($request, $survey, $link, $invitation);
            if ($blocked !== null) {
                return $blocked;
            }

            $response = SurveyResponse::create([
                'survey_id' => $survey->id,
                'session_token' => Str::random(40),
                'department_id' => isset($data['department_id']) ? (int) $data['department_id'] : null,
                // Campanhas V11 não coletam faixa etária nem tempo de casa; a conclusão é gravada só com o mês.
                'age_range' => $collectsDemographics ? ($data['age_range'] ?? null) : null,
                'tenure_range' => $collectsDemographics ? ($data['tenure_range'] ?? null) : null,
                'audience' => $link?->audience,
                'completed_at' => now()->startOfMonth(),
            ]);

            foreach ($data['answers'] as $qid => $value) {
                SurveyAnswer::create([
                    'survey_response_id' => $response->id,
                    'survey_template_question_id' => $qid,
                    'value' => (int) $value,
                ]);
            }

            return null;
        });

        if ($blocked !== null) {
            SurveyDuplicateGuard::releaseSubmission($survey, $submissionKey);

            // A página pública mostra o aviso adequado (convite inválido ou dispositivo que já respondeu).
            return redirect()->route('survey.public', array_filter(['token' => $token, 'convite' => $invitation]));
        }

        $calculator->recalculate($survey->fresh());
        SurveyDuplicateGuard::markSent($request, $survey, $link);

        return redirect()->route('survey.public.thanks', ['token' => $token]);
    }
}
