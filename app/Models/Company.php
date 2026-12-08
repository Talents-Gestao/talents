<?php

namespace App\Models;

use App\Enums\PermissionModule;
use App\Enums\StrategicCalendarViewPeriod;
use App\Enums\UserRole;
use App\Support\PortugueseLabels;
use App\Support\StrategicCalendarPeriod;
use App\Tenancy\Concerns\BelongsToTenant;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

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
        'logo_path',
        'logo_disk',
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
        'portal_slug',
        'portal_enabled',
        'brand_name',
        'brand_primary_color',
        'brand_secondary_color',
    ];

    protected $appends = [
        'logo_url',
    ];

    protected $hidden = [
        'rhid_password',
    ];

    protected function casts(): array
    {
        return [
            'collective_bargaining_month' => 'integer',
            'is_active' => 'boolean',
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

    /**
     * URL pública do logo (disco public), ou null.
     */
    protected function logoUrl(): Attribute
    {
        return Attribute::get(function (): ?string {
            if ($this->logo_path === null || $this->logo_path === '') {
                return null;
            }

            return Storage::disk($this->logo_disk ?: 'public')->url($this->logo_path);
        });
    }

    public function storeLogo(UploadedFile $file): void
    {
        $this->deleteLogo();

        $extension = strtolower($file->getClientOriginalExtension() ?: 'webp');
        if (! in_array($extension, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            $extension = 'webp';
        }

        $filename = $this->id.'-'.Str::lower(Str::random(8)).'.'.$extension;
        $path = $file->storeAs('companies/logos', $filename, 'public');

        $this->forceFill([
            'logo_path' => $path,
            'logo_disk' => 'public',
        ])->save();
    }

    public function deleteLogo(): void
    {
        if ($this->logo_path === null || $this->logo_path === '') {
            return;
        }

        $disk = $this->logo_disk ?: 'public';
        if (Storage::disk($disk)->exists($this->logo_path)) {
            Storage::disk($disk)->delete($this->logo_path);
        }

        $this->forceFill([
            'logo_path' => null,
            'logo_disk' => null,
        ])->save();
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

    public function registrationAdmin(): ?User
    {
        if (filled($this->contact_email)) {
            $byEmail = $this->users()->where('email', $this->contact_email)->first();
            if ($byEmail !== null) {
                return $byEmail;
            }
        }

        return $this->users()
            ->where('role', UserRole::CompanyAdmin)
            ->orderBy('id')
            ->first();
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

    /**
     * Direcionamento Estratégico disponível quando a assinatura ativa inclui o módulo "metodologia" no plano.
     */
    public function hasMethodologyEnabled(): bool
    {
        return in_array(Module::KEY_METODOLOGIA, $this->activePlanModuleKeys(), true);
    }

    /**
     * Calendário estratégico: override na empresa ou módulo no plano da assinatura ativa.
     */
    public function hasStrategicCalendarEnabled(): bool
    {
        if ($this->strategic_calendar_access === false) {
            return false;
        }

        if ($this->strategic_calendar_access === true) {
            return true;
        }

        return in_array(Module::KEY_CALENDARIO_ESTRATEGICO, $this->activePlanModuleKeys(), true);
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

    /**
     * Módulo Tarefas: override na empresa ou chave no plano da assinatura ativa.
     */
    public function hasTasksEnabled(): bool
    {
        if ($this->tasks_access === false) {
            return false;
        }

        if ($this->tasks_access === true) {
            return true;
        }

        return $this->subscriptionHasModuleKey(Module::KEY_TAREFAS);
    }

    /**
     * Módulo RHID: override na empresa ou chave no plano da assinatura ativa.
     */
    public function hasRhidEnabled(): bool
    {
        if ($this->rhid_access === false) {
            return false;
        }

        if ($this->rhid_access === true) {
            return true;
        }

        return $this->subscriptionHasModuleKey(Module::KEY_RHID);
    }

    /**
     * Canal de denúncias: override na empresa ou chave no plano da assinatura ativa.
     */
    public function hasComplaintsEnabled(): bool
    {
        if ($this->denuncias_access === false) {
            return false;
        }

        if ($this->denuncias_access === true) {
            return true;
        }

        return $this->subscriptionHasModuleKey(Module::KEY_DENUNCIAS);
    }

    /**
     * Canal de sugestões e dúvidas: chave «sugestoes» no plano da assinatura ativa.
     */
    public function hasSuggestionsEnabled(): bool
    {
        return $this->subscriptionHasModuleKey(Module::KEY_SUGESTOES);
    }

    /**
     * Feedbacks internos: liberado para toda empresa, sem depender de assinatura ou plano.
     * Só fica desligado quando a Talents força o bloqueio (`feedbacks_access = false`);
     * `null` (padrão) e `true` habilitam. O status ativo da empresa é filtrado por quem consulta.
     */
    public function hasFeedbacksEnabled(): bool
    {
        return $this->feedbacks_access !== false;
    }

    public function hasFeriasEnabled(): bool
    {
        if ($this->ferias_access === false) {
            return false;
        }

        if ($this->ferias_access === true) {
            return true;
        }

        return $this->subscriptionHasModuleKey(Module::KEY_FERIAS);
    }

    public function hasDesligamentoEnabled(): bool
    {
        if ($this->desligamento_access === false) {
            return false;
        }

        if ($this->desligamento_access === true) {
            return true;
        }

        return $this->subscriptionHasModuleKey(Module::KEY_DESLIGAMENTO);
    }

    public function hasAcompanhamentoEnabled(): bool
    {
        if ($this->acompanhamento_access === false) {
            return false;
        }

        if ($this->acompanhamento_access === true) {
            return true;
        }

        return $this->subscriptionHasModuleKey(Module::KEY_ACOMPANHAMENTO);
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
            PermissionModule::Usuarios => $this->subscriptionHasModuleKey(Module::KEY_NR1),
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
