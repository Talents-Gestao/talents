<?php

declare(strict_types=1);

namespace App\Actions\Notices;

use App\Enums\CompanyNoticeAudience;
use App\Enums\CompanyNoticeEventKind;
use App\Enums\UserRole;
use App\Enums\WorkspaceType;
use App\Mail\Nr1NoticeMail;
use App\Models\Company;
use App\Models\MailSetting;
use App\Models\Nr1Opportunity;
use App\Models\Nr1Training;
use App\Models\PsychosocialReviewRound;
use App\Models\Survey;
use App\Models\User;
use App\Support\Notices\NoticeVisibility;
use App\Support\Nr1Shell\Nr1Shell;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;

/**
 * Avisos do NR-1 no sistema de Avisos existente: «nova oportunidade» (Comercial), «nova solicitação de proposta ou
 * conversa» (Talents) e «relatório publicado» (empresa). Vão para o sino e, havendo SMTP configurado no painel, por
 * e-mail; sempre só a quem pode ver o aviso (NoticeVisibility). O aviso nunca interrompe o fluxo que o gerou.
 */
class PublishNr1Notice
{
    private const DEDUPE_MINUTES = 5;

    public function __construct(private readonly PublishCompanyNotice $publish) {}

    /** Oportunidade nova na fila (por pedido da empresa ou por sugestão automática). */
    public function opportunityCreated(Nr1Opportunity $opportunity): void
    {
        $opportunity->loadMissing(['company:id,name', 'survey:id,title']);
        $what = $this->describe($opportunity);

        $origin = Nr1Opportunity::ORIGIN_LABELS[$opportunity->origin] ?? $opportunity->origin;

        $this->talents(
            CompanyNoticeEventKind::Nr1OpportunityCreated,
            'Nova oportunidade NR-1',
            "{$opportunity->company?->name}: {$what} (campanha «{$opportunity->survey?->title}»). Origem: {$origin}.",
            $opportunity,
            [
                'lead' => [['text' => 'Há uma nova oportunidade NR-1 de '], ['text' => (string) $opportunity->company?->name, 'strong' => true], ['text' => '.']],
                'section' => 'Dados da oportunidade',
                'rows' => [
                    ['label' => 'Empresa', 'value' => $opportunity->company?->name],
                    ['label' => 'Oportunidade', 'value' => $what],
                    ['label' => 'Campanha', 'value' => $opportunity->survey?->title],
                    ['label' => 'Origem', 'value' => $origin],
                ],
                'action_url' => route('nr1.oportunidades'),
                'action_label' => 'Ver oportunidades',
            ],
        );
    }

    /**
     * Publicação gerou sugestões automáticas: UM aviso para o Comercial, não um por oportunidade.
     */
    public function opportunitiesSuggested(Survey $survey, int $count): void
    {
        $survey->loadMissing('company:id,name');
        $kind = CompanyNoticeEventKind::Nr1OpportunityCreated;
        $title = $count === 1 ? 'Nova oportunidade NR-1' : "{$count} novas oportunidades NR-1";
        $body = ($count === 1 ? '1 nova oportunidade' : "{$count} novas oportunidades")." da campanha «{$survey->title}» ({$survey->company?->name}), sugeridas a partir da publicação. Estão em «A qualificar».";

        $notice = $this->safely(fn () => $this->publish->handle(
            companyId: null,
            title: $title,
            body: $body,
            audience: CompanyNoticeAudience::Talents,
            actor: null,
            sourceType: 'nr1_survey',
            sourceId: (int) $survey->id,
            eventKind: $kind,
            dedupeWithinMinutes: self::DEDUPE_MINUTES,
        ));

        if ($notice !== null) {
            $this->email($this->talentsRecipients($kind), $title, $body, [
                'lead' => [['text' => $body]],
                'section' => 'Dados da campanha',
                'rows' => [
                    ['label' => 'Empresa', 'value' => $survey->company?->name],
                    ['label' => 'Campanha', 'value' => $survey->title],
                    ['label' => 'Oportunidades', 'value' => (string) $count],
                ],
                'action_url' => route('nr1.oportunidades'),
                'action_label' => 'Ver oportunidades',
            ]);
        }
    }

    /** A empresa pediu proposta de treinamento, conversa sobre uma solução ou orçamento do plano de ação. */
    public function proposalRequested(Nr1Opportunity $opportunity): void
    {
        $opportunity->loadMissing(['company:id,name', 'survey:id,title', 'requester:id,name']);
        $title = in_array($opportunity->origin, [Nr1Opportunity::ORIGIN_TRAINING, Nr1Opportunity::ORIGIN_ACTION_PLAN_QUOTE], true) ? 'Nova solicitação de proposta' : 'Nova solicitação de conversa';
        $body = "{$opportunity->company?->name} pediu: {$this->describe($opportunity)} (campanha «{$opportunity->survey?->title}»)"
            .($opportunity->requester ? ', por '.$opportunity->requester->name : '').'.';

        $this->talents(CompanyNoticeEventKind::Nr1ProposalRequested, $title, $body, $opportunity, $this->proposalDetails($opportunity));
    }

    /**
     * Apresentação do e-mail da solicitação. Orçamento do plano de ação: empresa, CNPJ, solicitante, e-mail, campanha e
     * data/hora, com «Ver solicitação» direto no Plano de ação da campanha (onde ficam os «Orçamentos solicitados»).
     *
     * @return array<string, mixed>
     */
    private function proposalDetails(Nr1Opportunity $opportunity): array
    {
        $company = $opportunity->company_id ? Company::query()->find($opportunity->company_id, ['id', 'name', 'cnpj']) : null;
        $requester = $opportunity->requested_by ? User::query()->find($opportunity->requested_by, ['id', 'name', 'email']) : null;
        $requestedAt = $opportunity->created_at?->timezone('America/Sao_Paulo')->format('d/m/Y H:i');

        if ($opportunity->origin === Nr1Opportunity::ORIGIN_ACTION_PLAN_QUOTE) {
            return [
                'heading' => 'Nova solicitação de orçamento',
                'lead' => [['text' => 'A empresa '], ['text' => (string) $company?->name, 'strong' => true], ['text' => ' solicitou orçamento das medidas do plano de ação.']],
                'section' => 'Dados da solicitação',
                'rows' => [
                    ['label' => 'Empresa', 'value' => $company?->name],
                    ['label' => 'CNPJ', 'value' => $company?->cnpj],
                    ['label' => 'Solicitante', 'value' => $requester?->name],
                    ['label' => 'E-mail', 'value' => $requester?->email],
                    ['label' => 'Campanha', 'value' => $opportunity->survey?->title],
                    ['label' => 'Data/hora', 'value' => $requestedAt],
                ],
                // Direto no Plano de ação da campanha (pelos ids da oportunidade: a campanha pode vir carregada sem company_id).
                'action_url' => $opportunity->survey_id
                    ? route('nr1.plano-de-acao', ['empresa' => $opportunity->company_id, 'campanha' => $opportunity->survey_id])
                    : route('nr1.oportunidades'),
                'action_label' => 'Ver solicitação',
            ];
        }

        return [
            'lead' => [['text' => 'A empresa '], ['text' => (string) $company?->name, 'strong' => true], ['text' => ' pediu: '.$this->describe($opportunity).'.']],
            'section' => 'Dados da solicitação',
            'rows' => [
                ['label' => 'Empresa', 'value' => $company?->name],
                ['label' => 'Solicitação', 'value' => $this->describe($opportunity)],
                ['label' => 'Solicitante', 'value' => $requester?->name],
                ['label' => 'Campanha', 'value' => $opportunity->survey?->title],
                ['label' => 'Data/hora', 'value' => $requestedAt],
            ],
            'action_url' => route('nr1.oportunidades'),
            'action_label' => 'Ver solicitação',
        ];
    }

    /** Os dois relatórios foram publicados para a empresa. */
    public function reportPublished(PsychosocialReviewRound $round): void
    {
        $round->loadMissing('survey:id,title');
        $title = 'Relatório publicado';
        $body = "Os relatórios da campanha «{$round->survey?->title}» foram publicados (protocolo {$round->protocol}). Consulte no Parecer, no painel NR-1.";

        $notice = $this->safely(fn () => $this->publish->handle(
            companyId: (int) $round->company_id,
            title: $title,
            body: $body,
            audience: CompanyNoticeAudience::Company,
            actor: null,
            sourceType: 'psychosocial_review_round',
            sourceId: (int) $round->id,
            eventKind: CompanyNoticeEventKind::Nr1ReportPublished,
            dedupeWithinMinutes: self::DEDUPE_MINUTES,
        ));

        if ($notice !== null) {
            $recipients = User::query()
                ->where('is_active', true)
                ->whereHas('workspaces', fn ($q) => $q->where('workspace_type', WorkspaceType::Company)->where('company_id', $round->company_id)->where('is_active', true))
                ->get()
                ->filter(fn (User $user) => $this->canReceiveCompany($user, (int) $round->company_id));

            $this->email($recipients, $title, $body, [
                'lead' => [['text' => 'Os relatórios da campanha '], ['text' => '«'.$round->survey?->title.'»', 'strong' => true], ['text' => ' foram publicados. Consulte no Parecer, no painel NR-1.']],
                'section' => 'Dados da publicação',
                'rows' => [
                    ['label' => 'Campanha', 'value' => $round->survey?->title],
                    ['label' => 'Protocolo', 'value' => $round->protocol],
                ],
                'action_url' => $round->survey ? Nr1Shell::parecerUrl($round->survey) : url('/login'),
                'action_label' => 'Ver relatórios',
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $details
     */
    private function talents(CompanyNoticeEventKind $kind, string $title, string $body, Nr1Opportunity $opportunity, array $details = []): void
    {
        $notice = $this->safely(fn () => $this->publish->handle(
            companyId: null,
            title: $title,
            body: $body,
            audience: CompanyNoticeAudience::Talents,
            actor: null,
            sourceType: 'nr1_opportunity',
            sourceId: (int) $opportunity->id,
            eventKind: $kind,
            dedupeWithinMinutes: self::DEDUPE_MINUTES,
        ));

        if ($notice === null) {
            return;
        }

        $this->email($this->talentsRecipients($kind), $title, $body, $details);
    }

    /**
     * @return Collection<int, User>
     */
    private function talentsRecipients(CompanyNoticeEventKind $kind)
    {
        return User::query()
            ->where('is_active', true)
            ->where('role', UserRole::SuperAdmin)
            ->whereHas('workspaces', fn ($q) => $q->where('workspace_type', WorkspaceType::Talents)->where('is_active', true))
            ->get()
            ->filter(fn (User $user) => NoticeVisibility::canSee($user, $kind));
    }

    private function canReceiveCompany(User $user, int $companyId): bool
    {
        $workspace = $user->workspaces()
            ->where('workspace_type', WorkspaceType::Company)->where('company_id', $companyId)->where('is_active', true)->first();
        if ($workspace === null) {
            return false;
        }

        $user->setActiveWorkspace($workspace);

        return NoticeVisibility::canSee($user, CompanyNoticeEventKind::Nr1ReportPublished);
    }

    /**
     * @param  iterable<User>  $recipients
     * @param  array<string, mixed>  $details  apresentação do e-mail (Nr1NoticeMail); nunca muda quem recebe
     */
    private function email(iterable $recipients, string $subject, string $body, array $details = []): void
    {
        if (! MailSetting::smtpConfigured()) {
            return;
        }

        foreach ($recipients as $user) {
            $this->safely(fn () => Mail::to($user->email)->send(new Nr1NoticeMail($subject, $body, $details)));
        }
    }

    private function describe(Nr1Opportunity $opportunity): string
    {
        if ($opportunity->origin === Nr1Opportunity::ORIGIN_TRAINING) {
            $audience = $opportunity->audience === 'lideres' ? 'Líderes' : 'Time';

            return ($opportunity->modality === Nr1Training::MODALITY_IN_PERSON ? 'treinamento presencial' : 'treinamento online').' para '.$audience;
        }

        if ($opportunity->origin === Nr1Opportunity::ORIGIN_ACTION_PLAN_QUOTE) {
            return 'orçamento das medidas do plano de ação';
        }

        return 'solução «'.$opportunity->service_key.'»';
    }

    /**
     * Aviso e e-mail nunca derrubam o fluxo que os gerou.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T|null
     */
    private function safely(callable $callback): mixed
    {
        try {
            return $callback();
        } catch (\Throwable $exception) {
            report($exception);

            return null;
        }
    }
}
