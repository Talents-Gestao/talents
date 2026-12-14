<?php

declare(strict_types=1);

namespace App\Support\Mail;

use App\Mail\ClientEvaluationInvitationMail;
use App\Mail\CompanyAdminAddedMail;
use App\Mail\CompanyAdminInvitationMail;
use App\Mail\ComplaintReporterNotificationMail;
use App\Mail\FeedbackSignatureInvitationMail;
use App\Mail\HiringCommunicationMail;
use App\Mail\HiringFollowupInvitationMail;
use App\Mail\LandingInterestMail;
use App\Mail\MfaResetMail;
use App\Mail\MfaSecurityMail;
use App\Mail\Nr1NoticeMail;
use App\Mail\SmtpTestMail;
use App\Mail\UserInvitationMail;
use App\Models\ClientEvaluation;
use App\Models\Company;
use App\Models\CompanyEmployee;
use App\Models\Complaint;
use App\Models\FeedbackSession;
use App\Models\FeedbackSessionSignature;
use App\Models\TaskBoard;
use App\Models\TaskCard;
use App\Models\TaskComment;
use App\Models\TaskList;
use App\Models\User;
use App\Notifications\TaskCardMemberAssignedNotification;
use App\Notifications\TaskCommentMentionNotification;
use App\Notifications\TaskDueReminderNotification;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Mail\Mailable;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Exemplos fictícios de cada e-mail, para a pré-visualização local (`/dev/mail-preview`) e os testes de renderização.
 * Nada é gravado: os modelos são montados em memória, com dados de demonstração.
 */
class MailPreviewSamples
{
    /**
     * Tudo o que o sistema envia: os Mailables e as mensagens das Notifications (inclusive as do framework).
     *
     * @return array<string, array{label: string, make: callable(): (Mailable|MailMessage)}>
     */
    public static function all(): array
    {
        return self::mailables() + self::notifications();
    }

    /**
     * @return array<string, array{label: string, make: callable(): MailMessage}>
     */
    public static function notifications(): array
    {
        $user = fn (): User => (new User)->forceFill([
            'id' => 1, 'name' => 'Ana Souza', 'email' => 'ana.souza@exemplo.com.br',
        ]);
        $card = function (): TaskCard {
            $card = (new TaskCard)->forceFill(['id' => 1, 'title' => 'Revisar contrato', 'due_date' => '2026-12-15']);
            $list = new TaskList;
            $list->setRelation('board', (new TaskBoard)->forceFill(['id' => 7, 'company_id' => 1]));
            $card->setRelation('list', $list);

            return $card;
        };

        return [
            'task-assigned' => ['label' => 'Tarefas: atribuição a um cartão', 'make' => fn () => (new TaskCardMemberAssignedNotification($card(), $user()))->toMail($user())],
            'task-mention' => ['label' => 'Tarefas: menção em comentário', 'make' => fn () => (new TaskCommentMentionNotification((new TaskComment)->forceFill(['body' => 'Pode conferir a cláusula 4?']), $card(), $user()))->toMail($user())],
            'task-due' => ['label' => 'Tarefas: lembrete de vencimento', 'make' => fn () => (new TaskDueReminderNotification($card()))->toMail($user())],
            'password-reset' => ['label' => 'Esqueci minha senha (ResetPassword)', 'make' => fn () => (new ResetPassword('token-exemplo'))->toMail($user())],
            'verify-email' => ['label' => 'Verificação de e-mail (VerifyEmail)', 'make' => fn () => (new VerifyEmail)->toMail($user())],
        ];
    }

    /**
     * @return array<string, array{label: string, make: callable(): Mailable}>
     */
    public static function mailables(): array
    {
        $company = fn (): Company => (new Company)->forceFill([
            'id' => 1, 'name' => 'Companhia Exemplo', 'legal_name' => 'Companhia Exemplo Ltda',
            'cnpj' => '11.222.333/0001-81', 'complaints_public_token' => 'token-exemplo',
        ]);
        $user = fn (bool $registered = false): User => (new User)->forceFill([
            'id' => 1, 'name' => 'Ana Souza', 'email' => 'ana.souza@exemplo.com.br',
            'password_set_at' => $registered ? now() : null,
        ]);
        $quoteDetails = [
            'heading' => 'Nova solicitação de orçamento',
            'lead' => [['text' => 'A empresa '], ['text' => 'Companhia Exemplo', 'strong' => true], ['text' => ' solicitou orçamento das medidas do plano de ação.']],
            'section' => 'Dados da solicitação',
            'rows' => [
                ['label' => 'Empresa', 'value' => 'Companhia Exemplo'],
                ['label' => 'CNPJ', 'value' => '11.222.333/0001-81'],
                ['label' => 'Solicitante', 'value' => 'Ana Souza'],
                ['label' => 'E-mail', 'value' => 'ana.souza@exemplo.com.br'],
                ['label' => 'Campanha', 'value' => 'Campanha 2026'],
                ['label' => 'Data/hora', 'value' => now()->timezone('America/Sao_Paulo')->format('d/m/Y H:i')],
            ],
            'action_url' => url('/nr1/plano-de-acao?empresa=1&campanha=1'),
            'action_label' => 'Ver solicitação',
        ];

        return [
            'smtp-test' => ['label' => 'Teste de SMTP (SmtpTestMail)', 'make' => fn () => new SmtpTestMail],
            'user-invitation' => ['label' => 'Convite de usuário (UserInvitationMail)', 'make' => fn () => new UserInvitationMail($user(), $company(), url('/reset-password/exemplo'))],
            'user-invitation-reset' => ['label' => 'Redefinição de senha (UserInvitationMail)', 'make' => fn () => new UserInvitationMail($user(true), null, url('/reset-password/exemplo'))],
            'company-admin-invitation' => ['label' => 'Acesso ao portal da empresa (CompanyAdminInvitationMail)', 'make' => fn () => new CompanyAdminInvitationMail($user(), $company(), url('/reset-password/exemplo'))],
            'company-admin-added' => ['label' => 'Novo acesso de administrador (CompanyAdminAddedMail)', 'make' => fn () => new CompanyAdminAddedMail($user(true), $company())],
            'client-evaluation-invitation' => ['label' => 'Avaliação da Talents (ClientEvaluationInvitationMail)', 'make' => function () use ($company) {
                $evaluation = (new ClientEvaluation)->forceFill([
                    'respondent_name' => 'Ana Souza', 'cycle_year' => 2026, 'cycle_quarter' => 4,
                    'public_token' => 'token-exemplo', 'expires_at' => now()->addDays(15),
                ]);
                $evaluation->setRelation('company', $company());

                return new ClientEvaluationInvitationMail($evaluation);
            }],
            'complaint-reporter-notification' => ['label' => 'Atualização de denúncia (ComplaintReporterNotificationMail)', 'make' => function () use ($company) {
                $complaint = (new Complaint)->forceFill(['protocol' => 'DEN-2026-00042']);
                $complaint->setRelation('company', $company());

                return new ComplaintReporterNotificationMail($complaint, 'status', ['status' => 'under_review']);
            }],
            'feedback-signature-invitation' => ['label' => 'Assinatura de feedback (FeedbackSignatureInvitationMail)', 'make' => function () {
                $session = new FeedbackSession;
                $session->setRelation('employee', (new CompanyEmployee)->forceFill(['name' => 'Bruno Lima']));
                $signature = (new FeedbackSessionSignature)->forceFill(['signer_name' => 'Ana Souza', 'token' => 'token-exemplo']);

                return new FeedbackSignatureInvitationMail($session, $signature);
            }],
            'hiring-communication' => ['label' => 'Comunicação de contratação (HiringCommunicationMail)', 'make' => fn () => new HiringCommunicationMail(
                'Atualização do processo de contratação',
                "Olá, Ana.\n\nO processo da vaga de Analista de RH avançou para a etapa de entrevistas.\n\nQualquer dúvida, estamos à disposição.",
            )],
            'hiring-followup-invitation' => ['label' => 'Pesquisa de acompanhamento (HiringFollowupInvitationMail)', 'make' => fn () => new HiringFollowupInvitationMail(
                'Como está a adaptação da nova contratação?',
                "Olá, Ana.\n\nQueremos saber como está a adaptação. Responda em: ".url('/acompanhamento/exemplo')."\n\nObrigado!",
            )],
            'landing-interest' => ['label' => 'Novo interesse pelo site (LandingInterestMail)', 'make' => fn () => new LandingInterestMail(
                'Ana Souza', 'ana.souza@exemplo.com.br', '(11) 99999-0000', 'Companhia Exemplo', "Gostaria de saber mais sobre a pesquisa NR-1.\nSomos 120 colaboradores.", 'Site',
            )],
            'mfa-reset' => ['label' => 'Verificação em duas etapas resetada (MfaResetMail)', 'make' => fn () => new MfaResetMail($user(true), 'Carla Admin')],
            'mfa-security' => ['label' => 'Aviso de segurança (MfaSecurityMail)', 'make' => fn () => new MfaSecurityMail($user(true), 'recovery_used', '200.100.50.25', now()->format('d/m/Y H:i'))],
            'nr1-notice-orcamento' => ['label' => 'NR-1: nova solicitação de orçamento (Nr1NoticeMail)', 'make' => fn () => new Nr1NoticeMail(
                'Nova solicitação de proposta',
                'Companhia Exemplo pediu: orçamento das medidas do plano de ação (campanha «Campanha 2026»), por Ana Souza.',
                $quoteDetails,
            )],
            'nr1-notice-relatorio' => ['label' => 'NR-1: relatório publicado (Nr1NoticeMail)', 'make' => fn () => new Nr1NoticeMail(
                'Relatório publicado',
                'Os relatórios da campanha «Campanha 2026» foram publicados (protocolo NR1-2026-0007). Consulte no Parecer, no painel NR-1.',
                [
                    'lead' => [['text' => 'Os relatórios da campanha '], ['text' => '«Campanha 2026»', 'strong' => true], ['text' => ' foram publicados. Consulte no Parecer, no painel NR-1.']],
                    'section' => 'Dados da publicação',
                    'rows' => [['label' => 'Campanha', 'value' => 'Campanha 2026'], ['label' => 'Protocolo', 'value' => 'NR1-2026-0007']],
                    'action_url' => url('/nr1/parecer?campanha=1'),
                    'action_label' => 'Ver relatórios',
                ],
            )],
            'nr1-notice-oportunidade' => ['label' => 'NR-1: nova oportunidade (Nr1NoticeMail)', 'make' => fn () => new Nr1NoticeMail(
                'Nova oportunidade NR-1',
                'Companhia Exemplo: treinamento online para Líderes (campanha «Campanha 2026»). Origem: Treinamento.',
                [
                    'lead' => [['text' => 'Há uma nova oportunidade NR-1 de '], ['text' => 'Companhia Exemplo', 'strong' => true], ['text' => '.']],
                    'section' => 'Dados da oportunidade',
                    'rows' => [
                        ['label' => 'Empresa', 'value' => 'Companhia Exemplo'],
                        ['label' => 'Oportunidade', 'value' => 'treinamento online para Líderes'],
                        ['label' => 'Campanha', 'value' => 'Campanha 2026'],
                        ['label' => 'Origem', 'value' => 'Treinamento'],
                    ],
                    'action_url' => url('/nr1/oportunidades'),
                    'action_label' => 'Ver oportunidades',
                ],
            )],
        ];
    }

    /** Versão HTML, como o envio a gera. */
    public static function renderHtml(Mailable|MailMessage $mailable): string
    {
        return (string) $mailable->render();
    }

    /** Versão texto do e-mail (a mesma view `text` que o envio usa). */
    public static function renderText(Mailable|MailMessage $mailable): string
    {
        if ($mailable instanceof MailMessage) {
            return view($mailable->view[1], $mailable->data())->render();
        }

        $content = $mailable->content();

        return view($content->text, array_merge($mailable->buildViewData(), $content->with))->render();
    }
}
