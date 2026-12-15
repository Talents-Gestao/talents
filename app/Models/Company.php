<?php

namespace App\Models;

use App\Enums\PermissionModule;
use App\Enums\StrategicCalendarViewPeriod;
use App\Enums\UserRole;
use App\Enums\WorkspaceType;
use App\Support\Companies\CompanyModuleAccess;
use App\Support\PortugueseLabels;
use App\Support\StrategicCalendarPeriod;
use App\Tenancy\Concerns\BelongsToTenant;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Company extends Model
{
    use BelongsToTenant;

    private ?Subscription $memoizedActiveSubscription = null;

    private bool $activeSubscriptionResolved = false;

    /** @var list<string>|null */
    private ?array $memoizedPlanModuleKeys = null;

    protected $fillable = [
        'name',
        'contact_email',
        'instagram',
        'legal_name',
        'cnpj',
        'segment',
        'activity_branch',
        'collective_bargaining_month',
        'address_street',
        'address_neighborhood',
        'address_city',
        'address_state',
        'address_zip',
        'tax_regime',
        'employee_count_estimate',
        'is_active',
        'is_passeg_client',
        'complaints_public_token',
        'rhid_base_url',
        'rhid_email',
        'rhid_password',
        'rhid_domain',
        'strategic_calendar_access',
        'tasks_access',
        'rhid_access',
        'denuncias_access',
        'feedbacks_access',
        'feedback_ai_monthly_limit_cents',
        'ferias_access',
        'desligamento_access',
        'acompanhamento_access',
        'nr1_access',
        'sugestoes_access',
        'metodologia_access',
        'portal_slug',
        'portal_enabled',
        'brand_name',
        'brand_primary_color',
        'brand_secondary_color',
    ];

    // logo_path e logo_disk: colunas sem uso (o logo da empresa foi removido); ficam no banco e fora do payload.
    // is_passeg_client: marcação visual interna da Talents; fora do payload e só entra pelas telas do admin da Talents.
    protected $hidden = [
        'is_passeg_client',
        'rhid_password',
        'logo_path',
        'logo_disk',
        'module_access_backup',
    ];

    protected function casts(): array
    {
        return [
            'collective_bargaining_month' => 'integer',
            'is_active' => 'boolean',
            'is_passeg_client' => 'boolean',
            'rhid_password' => 'encrypted',
            'strategic_calendar_access' => 'boolean',
            'tasks_access' => 'boolean',
            'rhid_access' => 'boolean',
            'denuncias_access' => 'boolean',
            'feedbacks_access' => 'boolean',
            'feedback_ai_monthly_limit_cents' => 'integer',
            'ferias_access' => 'boolean',
            'desligamento_access' => 'boolean',
            'acompanhamento_access' => 'boolean',
            'nr1_access' => 'boolean',
            'sugestoes_access' => 'boolean',
            'metodologia_access' => 'boolean',
            'module_access_backup' => 'array',
            'portal_enabled' => 'boolean',
        ];
    }

    protected function segment(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value): ?string => PortugueseLabels::segment($value),
            set: fn (?string $value): ?string => PortugueseLabels::segment($value),
        );
    }

    public function hasActivePortal(): bool
    {
        return $this->portal_enabled
            && $this->is_active
            && is_string($this->portal_slug)
            && $this->portal_slug !== '';
    }

    public function portalBrandName(): string
    {
        $brand = is_string($this->brand_name) ? trim($this->brand_name) : '';

        return $brand !== '' ? $brand : $this->name;
    }

    /** Contatos da empresa para comunicações da Talents (aba «Contatos» do admin). */
    public function contacts(): HasMany
    {
        return $this->hasMany(CompanyContact::class);
    }

    public function hiringProcesses(): HasMany
    {
        return $this->hasMany(HiringProcess::class);
    }

    public function taskBoards(): HasMany
    {
        return $this->hasMany(TaskBoard::class);
    }

    public function rhidAuditLogs(): HasMany
    {
        return $this->hasMany(RhidAuditLog::class);
    }

    public function rhidEspelhoImports(): HasMany
    {
        return $this->hasMany(RhidEspelhoImport::class);
    }

    public function rhidScheduleSetting(): HasOne
    {
        return $this->hasOne(CompanyRhidScheduleSetting::class);
    }

    public function rhidConfigured(): bool
    {
        return filled($this->rhid_email) && filled($this->rhid_password);
    }

    public function usesLocalPontoFixture(): bool
    {
        $email = (string) config('rhid.visual_qa_email', '');

        return $email !== '' && $this->rhid_email === $email;
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * Contas com acesso à empresa, pelo vínculo (workspace): `users.company_id` aponta só uma das empresas de quem tem
     * várias. Conta antiga sem vínculo nenhum ainda é achada por essa coluna.
     *
     * @return Builder<User>
     */
    public function members(?UserRole $role = null): Builder
    {
        return User::query()->where(fn ($q) => $q
            ->whereHas('workspaces', fn ($w) => $w
                ->where('workspace_type', WorkspaceType::Company)
                ->where('company_id', $this->id)
                ->when($role, fn ($w) => $w->where('role', $role)))
            ->orWhere(fn ($legacy) => $legacy
                ->where('users.company_id', $this->id)
                ->when($role, fn ($u) => $u->where('users.role', $role))
                ->whereDoesntHave('workspaces')));
    }

    public function registrationAdmin(): ?User
    {
        if (filled($this->contact_email)) {
            $byEmail = $this->members()->where('email', $this->contact_email)->first();
            if ($byEmail !== null) {
                return $byEmail;
            }
        }

        return $this->members(UserRole::CompanyAdmin)->orderBy('id')->first();
    }

    public function hasPendingRegistration(): bool
    {
        $admin = $this->registrationAdmin();

        return $admin !== null && ! $admin->hasCompletedRegistration();
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    public function departments(): HasMany
    {
        return $this->hasMany(Department::class);
    }

    public function positions(): HasMany
    {
        return $this->hasMany(Position::class);
    }

    public function employees(): HasMany
    {
        return $this->hasMany(CompanyEmployee::class);
    }

    public function feedbackSessions(): HasMany
    {
        return $this->hasMany(FeedbackSession::class);
    }

    public function surveys(): HasMany
    {
        return $this->hasMany(Survey::class);
    }

    public function purposeMapCampaigns(): HasMany
    {
        return $this->hasMany(PurposeMapCampaign::class);
    }

    public function complaints(): HasMany
    {
        return $this->hasMany(Complaint::class);
    }

    public function surveyTemplates(): BelongsToMany
    {
        return $this->belongsToMany(SurveyTemplate::class, 'company_survey_template')
            ->withTimestamps();
    }

    public function methodology(): HasOne
    {
        return $this->hasOne(CompanyMethodology::class);
    }

    public function methodologyFormTemplates(): BelongsToMany
    {
        return $this->belongsToMany(MethodologyFormTemplate::class, 'company_methodology_form_template')
            ->withTimestamps();
    }

    public function methodologySurveys(): HasMany
    {
        return $this->hasMany(MethodologySurvey::class);
    }

    public function clientEvaluations(): HasMany
    {
        return $this->hasMany(ClientEvaluation::class);
    }

    /** Módulos da empresa: ver {@see CompanyModuleAccess}. */
    public function hasNr1Enabled(): bool
    {
        return CompanyModuleAccess::enabled($this, Module::KEY_NR1);
    }

    public function hasMethodologyEnabled(): bool
    {
        return CompanyModuleAccess::enabled($this, Module::KEY_METODOLOGIA);
    }

    public function hasStrategicCalendarEnabled(): bool
    {
        return CompanyModuleAccess::enabled($this, Module::KEY_CALENDARIO_ESTRATEGICO);
    }

    /**
     * Janela de visualização do calendário estratégico conforme o plano (null = sem limite).
     *
     * @return array{start: Carbon, end: Carbon, label: string, period: StrategicCalendarViewPeriod}|null
     */
    public function strategicCalendarVisibleRange(?Carbon $now = null): ?array
    {
        return StrategicCalendarPeriod::forCompany($this, $now);
    }

    public function hasTasksEnabled(): bool
    {
        return CompanyModuleAccess::enabled($this, Module::KEY_TAREFAS);
    }

    public function hasRhidEnabled(): bool
    {
        return CompanyModuleAccess::enabled($this, Module::KEY_RHID);
    }

    public function hasComplaintsEnabled(): bool
    {
        return CompanyModuleAccess::enabled($this, Module::KEY_DENUNCIAS);
    }

    public function hasSuggestionsEnabled(): bool
    {
        return CompanyModuleAccess::enabled($this, Module::KEY_SUGESTOES);
    }

    public function hasFeedbacksEnabled(): bool
    {
        return CompanyModuleAccess::enabled($this, Module::KEY_FEEDBACKS);
    }

    public function hasFeriasEnabled(): bool
    {
        return CompanyModuleAccess::enabled($this, Module::KEY_FERIAS);
    }

    public function hasDesligamentoEnabled(): bool
    {
        return CompanyModuleAccess::enabled($this, Module::KEY_DESLIGAMENTO);
    }

    public function hasAcompanhamentoEnabled(): bool
    {
        return CompanyModuleAccess::enabled($this, Module::KEY_ACOMPANHAMENTO);
    }

    public function activeSubscription(): ?Subscription
    {
        if ($this->activeSubscriptionResolved) {
            return $this->memoizedActiveSubscription;
        }

        $this->activeSubscriptionResolved = true;
        $this->memoizedActiveSubscription = $this->subscriptions()
            ->where('status', 'active')
            ->with('plan.modules')
            ->latest()
            ->first();

        return $this->memoizedActiveSubscription;
    }

    /**
     * Chaves de módulos do plano da assinatura ativa (uma query por empresa/request).
     *
     * @return list<string>
     */
    public function activePlanModuleKeys(): array
    {
        if ($this->memoizedPlanModuleKeys !== null) {
            return $this->memoizedPlanModuleKeys;
        }

        $subscription = $this->activeSubscription();

        if (! $subscription?->plan) {
            $this->memoizedPlanModuleKeys = [];

            return $this->memoizedPlanModuleKeys;
        }

        $this->memoizedPlanModuleKeys = $subscription->plan->modules
            ->pluck('key')
            ->all();

        return $this->memoizedPlanModuleKeys;
    }

    public function subscriptionHasModuleKey(string $key): bool
    {
        return in_array($key, $this->activePlanModuleKeys(), true);
    }

    public function hasModuleEnabled(PermissionModule $module): bool
    {
        return match ($module) {
            PermissionModule::Pesquisas,
            PermissionModule::PlanosAcao,
            PermissionModule::DepartamentosCargos,
            PermissionModule::Relatorios,
            PermissionModule::ConfiguracoesEmpresa,
            PermissionModule::Usuarios => $this->hasNr1Enabled(),
            PermissionModule::Capacitacao => false,
            PermissionModule::Metodologia => $this->hasMethodologyEnabled(),
            PermissionModule::CalendarioEstrategico => $this->hasStrategicCalendarEnabled(),
            PermissionModule::Rhid => $this->hasRhidEnabled(),
            PermissionModule::Tarefas => $this->hasTasksEnabled(),
            PermissionModule::Denuncias => $this->hasComplaintsEnabled(),
            PermissionModule::Sugestoes => $this->hasSuggestionsEnabled(),
            PermissionModule::Feedbacks => $this->hasFeedbacksEnabled(),
            PermissionModule::Ferias => $this->hasFeriasEnabled(),
            PermissionModule::Desligamento => $this->hasDesligamentoEnabled(),
            PermissionModule::Acompanhamento => $this->hasAcompanhamentoEnabled(),
        };
    }

    /**
     * Valores de PermissionModule ativos para esta empresa (plano / configuração).
     *
     * @return list<string>
     */
    public function activePermissionModuleValues(): array
    {
        $out = [];
        foreach (PermissionModule::all() as $m) {
            if ($this->hasModuleEnabled($m)) {
                $out[] = $m->value;
            }
        }

        return $out;
    }
}
