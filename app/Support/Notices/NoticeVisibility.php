<?php

declare(strict_types=1);

namespace App\Support\Notices;

use App\Enums\AdminPermissionModule;
use App\Enums\CompanyNoticeEventKind;
use App\Enums\PermissionAction;
use App\Enums\PermissionModule;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Quem enxerga cada aviso restrito. Vale para a lista, o contador, o sino e o e-mail, para que ninguém receba aviso de
 * uma área que não pode abrir. O Admin Talents (Owner) vê tudo; o Usuário Talents só os avisos dos módulos que tem na
 * matriz (inclusive os avisos das empresas, que a Equipe enxerga de todas):
 *  - proposta criada ou fechada: comercial_propostas; acompanhamento criado de proposta: solides_acompanhamento;
 *  - venda e parcela (paga ou vencida): financeiro_vendas; comissão (paga, perda, devolução): financeiro_comissoes;
 *  - novo lead: landing_interest; feedbacks: feedbacks; denúncias: denuncias;
 *  - «nova oportunidade» NR-1: nr1_oportunidades; «nova solicitação de proposta ou conversa»: companies;
 *  - pós-contratação: contratacao_pos;
 *  - «relatório publicado»: usuários da empresa com acesso a Relatórios.
 * Os avisos de feedback e denúncia continuam para os usuários da própria empresa como antes.
 */
final class NoticeVisibility
{
    /** Tipos de aviso com restrição por permissão. */
    private const RESTRICTED = [
        CompanyNoticeEventKind::ProposalCreated,
        CompanyNoticeEventKind::ProposalWon,
        CompanyNoticeEventKind::HiringFollowUpFromProposal,
        CompanyNoticeEventKind::SaleCreated,
        CompanyNoticeEventKind::InstallmentPaid,
        CompanyNoticeEventKind::InstallmentOverdue,
        CompanyNoticeEventKind::CommissionPaid,
        CompanyNoticeEventKind::CommissionLossAssumed,
        CompanyNoticeEventKind::CommissionRefundDue,
        CompanyNoticeEventKind::LeadReceived,
        CompanyNoticeEventKind::FeedbackAwaitingSignature,
        CompanyNoticeEventKind::FeedbackCompleted,
        CompanyNoticeEventKind::FeedbackAiLimitReached,
        CompanyNoticeEventKind::ComplaintCreated,
        CompanyNoticeEventKind::ComplaintUpdated,
        CompanyNoticeEventKind::Nr1OpportunityCreated,
        CompanyNoticeEventKind::Nr1ProposalRequested,
        CompanyNoticeEventKind::Nr1ReportPublished,
        CompanyNoticeEventKind::HiringFollowupSupportRequested,
    ];

    /** Módulo do /admin (ver) que a Equipe Talents precisa para cada aviso comercial, financeiro ou das empresas. */
    public static function adminModuleFor(CompanyNoticeEventKind $kind): ?AdminPermissionModule
    {
        return match ($kind) {
            CompanyNoticeEventKind::ProposalCreated, CompanyNoticeEventKind::ProposalWon => AdminPermissionModule::ComercialPropostas,
            CompanyNoticeEventKind::HiringFollowUpFromProposal => AdminPermissionModule::SolidesAcompanhamento,
            CompanyNoticeEventKind::SaleCreated, CompanyNoticeEventKind::InstallmentPaid, CompanyNoticeEventKind::InstallmentOverdue => AdminPermissionModule::FinanceiroVendas,
            CompanyNoticeEventKind::CommissionPaid, CompanyNoticeEventKind::CommissionLossAssumed, CompanyNoticeEventKind::CommissionRefundDue => AdminPermissionModule::FinanceiroComissoes,
            CompanyNoticeEventKind::LeadReceived => AdminPermissionModule::LandingInterest,
            CompanyNoticeEventKind::FeedbackAwaitingSignature, CompanyNoticeEventKind::FeedbackCompleted, CompanyNoticeEventKind::FeedbackAiLimitReached => AdminPermissionModule::Feedbacks,
            CompanyNoticeEventKind::ComplaintCreated, CompanyNoticeEventKind::ComplaintUpdated => AdminPermissionModule::Denuncias,
            default => null,
        };
    }

    public static function canSee(User $user, ?CompanyNoticeEventKind $kind): bool
    {
        if ($kind === null || ! in_array($kind, self::RESTRICTED, true)) {
            return true;
        }

        $module = self::adminModuleFor($kind);
        if ($module !== null) {
            // Equipe Talents: pelo módulo. Usuários da empresa: só os avisos da própria empresa, como antes.
            return ! $user->isSuperAdmin() || $user->canAccessAdmin($module, PermissionAction::View);
        }

        return match ($kind) {
            CompanyNoticeEventKind::Nr1OpportunityCreated => $user->isSuperAdmin()
                && $user->canAccessAdmin(AdminPermissionModule::Nr1Oportunidades, PermissionAction::View),
            CompanyNoticeEventKind::Nr1ProposalRequested => $user->isSuperAdmin()
                && $user->canAccessAdmin(AdminPermissionModule::Companies, PermissionAction::View),
            CompanyNoticeEventKind::Nr1ReportPublished => ! $user->isSuperAdmin()
                && $user->canAccess(PermissionModule::Relatorios, PermissionAction::View),
            CompanyNoticeEventKind::HiringFollowupSupportRequested => $user->isSuperAdmin()
                && $user->canAccessAdmin(AdminPermissionModule::ContratacaoPos, PermissionAction::View),
            default => true,
        };
    }

    /**
     * Tira da consulta os tipos restritos que o usuário não pode ver.
     *
     * @template T of Builder
     *
     * @param  T  $query
     * @return T
     */
    public static function restrict(Builder $query, User $user): Builder
    {
        $hidden = array_values(array_map(
            fn (CompanyNoticeEventKind $kind) => $kind->value,
            array_filter(self::RESTRICTED, fn (CompanyNoticeEventKind $kind) => ! self::canSee($user, $kind)),
        ));

        if ($hidden === []) {
            return $query;
        }

        return $query->where(fn (Builder $q) => $q->whereNull('event_kind')->orWhereNotIn('event_kind', $hidden));
    }
}
