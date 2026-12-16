<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Company\CreateCompanyWithAdmin;
use App\Actions\Company\DeleteCompany;
use App\Actions\ResendCompanyInvitation;
use App\Exceptions\InvitationNotSentException;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\CompanyEmployee;
use App\Models\CompanyInternalRegulation;
use App\Models\MethodologyFormTemplate;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SurveyTemplate;
use App\Models\User;
use App\Models\UserWorkspace;
use App\Services\Nr1\Nr1QuestionnairePdf;
use App\Services\ReceitaWsService;
use App\Support\Admin\CompanyShowDashboardBuilder;
use App\Support\Companies\CompanyAdminAccount;
use App\Support\Companies\CompanyDepartments;
use App\Support\Companies\CompanyModuleAccess;
use App\Support\Companies\PassegMark;
use App\Support\EmailAddress;
use App\Support\Hiring\CompanyContactsPayload;
use App\Support\WorkspaceManager;
use App\Tenancy\CrossTenantReader;
use App\Tenancy\TenantAccessProvisioner;
use App\Tenancy\TenantBrand;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use RuntimeException;

class CompanyController extends Controller
{
    public function __construct(
        private ResendCompanyInvitation $resendCompanyInvitation,
        private TenantAccessProvisioner $tenantAccess,
        private WorkspaceManager $workspaceManager,
    ) {}

    public function index(Request $request, CrossTenantReader $reader): Response
    {
        // A Talents também lista os clientes da PASSEG (somente leitura). Filtro «Origem»: todas, Talents ou PASSEG; a cor
        // vem só da marcação «Cliente PASSEG» (empresa marcada ou lida da PASSEG = PASSEG; as demais = Talents).
        $readsForeign = $reader->allowedFor($request->user());
        $origin = $readsForeign ? (string) $request->query('origem', 'all') : 'own';
        $q = ($readsForeign ? $reader->companiesQuery('all') : Company::query())->orderBy('name');
        if ($readsForeign) {
            $reader->filterByOrigin($q, $origin);
        }

        if ($request->filled('search')) {
            $s = $request->string('search');
            $q->where(function ($query) use ($s) {
                $query->where('name', 'like', '%'.$s.'%')
                    ->orWhere('cnpj', 'like', '%'.$s.'%');
            });
        }

        $companies = $q->paginate(15)->withQueryString();
        $companies->getCollection()->each(function (Company $company) use ($reader, $readsForeign) {
            $origin = $reader->originOf($company);
            $marked = $origin !== 'own' || (bool) $company->getAttribute('is_passeg_client');
            if ($origin !== 'own') {
                // Cliente de outro inquilino: só a identificação da linha (sem contatos, endereço nem credenciais).
                $company->setRawAttributes(Arr::only($company->getAttributes(), ['id', 'name', 'cnpj', 'segment', 'is_active']));
            }
            $company->setAttribute('origin', $origin === 'own' ? null : [
                'key' => $origin,
                'label' => $reader->label($origin),
                'url' => route('admin.companies.foreign.show', $company->id),
            ]);
            // Só para a equipe da Talents: a cor e o selo «PASSEG» da linha.
            if ($readsForeign) {
                $company->setAttribute('passeg_client', $marked);
            }
        });

        // Mesma regra da ficha e do «Reenviar convite»: o cadastro do administrador desta empresa (só os próprios).
        $admins = $companies->getCollection()
            ->filter(fn (Company $company) => $company->getAttribute('origin') === null)
            ->mapWithKeys(fn (Company $company) => [$company->id => $company->registrationAdmin()]);

        return Inertia::render('Admin/Companies/Index', [
            'companies' => $companies,
            'filters' => $request->only(['search', 'origem']),
            'origins' => $readsForeign ? [
                ['key' => 'talents', 'label' => TenantBrand::name()],
                ...array_map(fn (string $key) => ['key' => $key, 'label' => $reader->label($key)], $reader->sources()),
            ] : [],
            'managedByLabel' => CrossTenantReader::MANAGED_BY,
            'pendingRegistrationIds' => $admins
                ->filter(fn (?User $admin) => $admin !== null && ! $admin->hasCompletedRegistration())
                ->keys()
                ->all(),
            'registrationAdminEmails' => $admins->map(fn (?User $admin) => $admin?->email),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Admin/Companies/Create', [
            'plans' => Plan::query()->where('is_active', true)->get(['id', 'name', 'slug']),
            'moduleOptions' => CompanyModuleAccess::options(),
            'modules' => CompanyModuleAccess::newCompanyDefaults(),
            'planModules' => $this->planModules(),
        ]);
    }

    public function lookupCnpj(Request $request, ReceitaWsService $receitaWs): JsonResponse
    {
        $request->validate([
            'cnpj' => ['required', 'string'],
        ]);

        try {
            $data = $receitaWs->lookupCnpj($request->string('cnpj')->toString());

            return response()->json($data);
        } catch (InvalidArgumentException|RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function store(Request $request, CreateCompanyWithAdmin $createCompany): RedirectResponse
    {
        $request->merge($this->normalizeCompanyActivityFields($request->all()));
        if ($request->filled('contact_email')) {
            $request->merge(['contact_email' => EmailAddress::normalize($request->input('contact_email'))]);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            // O mesmo e-mail pode administrar várias empresas; só o da equipe interna é recusado.
            'contact_email' => ['required', 'string', 'max:255', 'email', function (string $attribute, mixed $value, \Closure $fail): void {
                if (CompanyAdminAccount::isReserved($value)) {
                    $fail(CompanyAdminAccount::RESERVED_MESSAGE);
                }
            }],
            'instagram' => ['nullable', 'string', 'max:255'],
            'legal_name' => ['nullable', 'string', 'max:255'],
            'cnpj' => ['nullable', 'string', 'max:18'],
            'segment' => ['nullable', 'string', 'max:120'],
            'activity_branch' => ['nullable', 'string', 'max:120'],
            'collective_bargaining_month' => ['nullable', 'integer', 'between:1,12'],
            'address_street' => ['nullable', 'string', 'max:255'],
            'address_neighborhood' => ['nullable', 'string', 'max:120'],
            'address_city' => ['nullable', 'string', 'max:120'],
            'address_state' => ['nullable', 'string', 'max:2'],
            'address_zip' => ['nullable', 'string', 'max:12'],
            'tax_regime' => ['nullable', 'string', 'max:255'],
            'employee_count_estimate' => ['nullable', 'integer', 'min:0'],
            'plan_id' => ['nullable', 'exists:plans,id'],
            'is_active' => ['boolean'],
            'modules' => ['sometimes', 'array'],
            'modules.*' => ['boolean'],
            // Setores digitados no modal «Gerenciar setores»: salvos junto com a empresa.
            'departments' => ['sometimes', 'array', 'max:200'],
            'departments.*' => ['required', 'string', 'max:255', 'distinct:ignore_case'],
        ], ['departments.*.distinct' => 'Há setores repetidos na lista.', 'departments.*.required' => 'Informe o nome do setor.']);

        $result = $createCompany->execute($data);
        $company = $result['company'];

        // Sem o texto da exceção na tela (pode trazer host e porta do SMTP): o detalhe já foi para o log.
        $failed = $result['invitation_failed'];
        $mailMessage = match (true) {
            $result['linked'] && $result['admin']->hasCompletedRegistration() => ' Conta existente vinculada; o administrador já pode acessar pelo login atual.'
                .($failed ? ' O e-mail de aviso não pôde ser enviado. Verifique o SMTP em Configurações.' : ''),
            $result['linked'] => $failed
                ? ' Conta existente vinculada, mas o e-mail de convite não pôde ser enviado. Verifique o SMTP em Configurações e use «Reenviar convite».'
                : ' Conta existente vinculada. O cadastro dela ainda não foi concluído: o convite foi reenviado.',
            $failed => ' Empresa e administrador criados, mas o e-mail de convite não pôde ser enviado. Verifique o SMTP em Configurações e use «Reenviar convite».',
            default => ' Empresa criada. O primeiro administrador da empresa receberá um e-mail com o link para definir a senha e acessar o portal.',
        };

        return redirect()->route('admin.companies.show', $company)->with('success', 'Empresa criada.'.$mailMessage);
    }

    public function show(Request $request, Company $company): Response
    {
        $company->load([
            'subscriptions.plan.modules',
            'surveyTemplates',
            'methodologyFormTemplates',
            'surveys' => fn ($q) => $q->orderByDesc('id'),
            'purposeMapCampaigns' => fn ($q) => $q->withCount('responses')->orderByDesc('id'),
        ]);

        // Pelo vínculo, não pela coluna legada: quem tem várias empresas aparece em todas.
        $company->setRelation('users', $company->members()->get());

        $tab = $request->string('tab')->toString();
        $validTabs = ['empresa', 'ponto', 'colaboradores', 'regulamento', 'contatos'];
        if (! in_array($tab, $validTabs, true)) {
            $tab = 'empresa';
        }

        $payload = [
            'company' => $company,
            // Cor e selo «PASSEG» do cabeçalho; nulo fora do admin da Talents (nada muda lá).
            'passegClient' => PassegMark::visibleTo($request->user()) ? (bool) $company->is_passeg_client : null,
            'tab' => $tab,
            'rhidConfigured' => $company->rhidConfigured(),
            'rhidEnabled' => $company->hasRhidEnabled(),
            'rhidSettings' => [
                'rhid_base_url' => $company->rhid_base_url,
                'rhid_email' => $company->rhid_email,
                'rhid_domain' => $company->rhid_domain,
                'has_password' => filled($company->rhid_password),
            ],
            'planIncludesMetodologia' => $company->hasMethodologyEnabled(),
            'pendingRegistration' => $company->hasPendingRegistration(),
            'registrationAdminEmail' => $company->registrationAdmin()?->email,
            'complaintsPublicUrl' => $company->complaints_public_token
                ? url('/denuncia/'.$company->complaints_public_token)
                : null,
            // «Abrir painel NR-1» de TODA campanha (V11 e modelo anterior): abre o shell já na empresa e na campanha.
            'nr1ShellUrls' => $company->surveys
                ->mapWithKeys(fn ($survey) => [$survey->id => route('nr1.visao-geral', ['empresa' => $company->id, 'campanha' => $survey->id], false)])
                ->all(),
            'plans' => Plan::query()->where('is_active', true)->get(),
            // Template do instrumento V11 (39 itens): leva o link «Baixar questionário».
            'templates' => SurveyTemplate::query()->where('is_active', true)->get(['id', 'title'])
                ->map(fn (SurveyTemplate $template) => [
                    'id' => $template->id,
                    'title' => $template->title,
                    'questionnaire_url' => app(Nr1QuestionnairePdf::class)->versionForTemplate($template) !== null
                        ? route('admin.survey-templates.questionnaire', $template->id)
                        : null,
                ]),
            'methodologyTemplates' => MethodologyFormTemplate::query()->where('is_active', true)->orderBy('title')->get(['id', 'title']),
            'employees' => [],
            'regulations' => [],
            'contacts' => [],
            'contactOptions' => null,
        ];

        $payload['dashboard'] = app(CompanyShowDashboardBuilder::class)->build(
            $company,
            $payload['nr1ShellUrls']
        );

        if ($tab === 'colaboradores') {
            $payload['employees'] = CompanyEmployee::query()
                ->where('company_id', $company->id)
                ->with([
                    'department:id,name',
                    'position:id,name',
                ])
                ->orderBy('name')
                ->limit(100)
                ->get()
                ->map(static fn (CompanyEmployee $e) => [
                    'id' => $e->id,
                    'name' => $e->name,
                    'email' => $e->email,
                    'is_active' => $e->is_active,
                    'department' => $e->department?->name,
                    'position' => $e->position?->name,
                ])
                ->values()
                ->all();
        }

        if ($tab === 'regulamento') {
            $payload['regulations'] = CompanyInternalRegulation::query()
                ->where('company_id', $company->id)
                ->orderByDesc('updated_at')
                ->limit(50)
                ->get(['id', 'title', 'updated_at', 'file_name', 'file_path'])
                ->map(static fn (CompanyInternalRegulation $row) => [
                    'id' => $row->id,
                    'title' => $row->title,
                    'updated_at' => $row->updated_at?->toIso8601String(),
                    'file_name' => $row->file_name,
                    'has_file' => $row->hasFile(),
                ])
                ->values()
                ->all();
        }

        if ($tab === 'contatos') {
            $payload['contacts'] = app(CompanyContactsPayload::class)->contacts($company);
            $payload['contactOptions'] = app(CompanyContactsPayload::class)->options();
        }

        return Inertia::render('Admin/Companies/Show', $payload);
    }

    public function edit(Company $company): Response
    {
        $activePlanId = $company->activeSubscription()?->plan_id;

        $plans = Plan::query()
            ->where(function ($q) use ($activePlanId) {
                $q->where('is_active', true);
                if ($activePlanId) {
                    $q->orWhere('id', $activePlanId);
                }
            })
            ->orderBy('name')
            ->get(['id', 'name', 'slug']);

        return Inertia::render('Admin/Companies/Edit', [
            'company' => $company,
            // Marcação visual interna: só a equipe da Talents vê e altera.
            'canMarkPasseg' => PassegMark::visibleTo(request()->user()),
            'departments' => CompanyDepartments::listFor($company->id),
            // ?setores=1 (atalho «Cadastrar setores» da criação de pesquisa) abre o modal.
            'openDepartments' => request()->boolean('setores'),
            'passegClient' => (bool) $company->is_passeg_client,
            'activePlanId' => $activePlanId,
            'plans' => $plans,
            'moduleOptions' => CompanyModuleAccess::options(),
            'modules' => CompanyModuleAccess::state($company),
            'planModules' => $this->planModules(),
        ]);
    }

    /**
     * Módulos de cada plano, para o formulário pré-preencher as marcações.
     *
     * @return array<int, list<string>>
     */
    private function planModules(): array
    {
        return Plan::query()->with('modules')->get()
            ->mapWithKeys(fn (Plan $plan) => [$plan->id => $plan->modules->pluck('key')->all()])
            ->all();
    }

    public function update(Request $request, Company $company): RedirectResponse
    {
        $request->merge($this->normalizeCompanyActivityFields($request->all()));
        $request->merge($this->normalizeCompanyPortalFields($request->all()));
        if ($request->filled('contact_email')) {
            $request->merge(['contact_email' => EmailAddress::normalize($request->input('contact_email'))]);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'contact_email' => ['nullable', 'string', 'max:255', 'email'],
            'instagram' => ['nullable', 'string', 'max:255'],
            'legal_name' => ['nullable', 'string', 'max:255'],
            'cnpj' => ['nullable', 'string', 'max:18'],
            'segment' => ['nullable', 'string', 'max:120'],
            'activity_branch' => ['nullable', 'string', 'max:120'],
            'collective_bargaining_month' => ['nullable', 'integer', 'between:1,12'],
            'address_street' => ['nullable', 'string', 'max:255'],
            'address_neighborhood' => ['nullable', 'string', 'max:120'],
            'address_city' => ['nullable', 'string', 'max:120'],
            'address_state' => ['nullable', 'string', 'max:2'],
            'address_zip' => ['nullable', 'string', 'max:12'],
            'tax_regime' => ['nullable', 'string', 'max:255'],
            'employee_count_estimate' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['boolean'],
            // Onde há módulo obrigatório (PASSEG), o campo pode faltar: o servidor grava o obrigatório de todo jeito.
            'modules' => [Rule::requiredIf(CompanyModuleAccess::requiredKeys() === []), 'array'],
            'modules.*' => ['boolean'],
            'plan_id' => ['nullable', 'exists:plans,id'],
            'portal_slug' => [
                'nullable',
                'string',
                'max:40',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('companies', 'portal_slug')->ignore($company->id),
                Rule::requiredIf($request->boolean('portal_enabled')),
            ],
            'portal_enabled' => ['sometimes', 'boolean'],
            'brand_name' => ['nullable', 'string', 'max:255'],
            'brand_primary_color' => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'brand_secondary_color' => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'is_passeg_client' => ['sometimes', 'boolean'],
        ], [
            'portal_slug.unique' => 'Este identificador de portal já está em uso.',
            'portal_slug.regex' => 'Use apenas letras minúsculas, números e hífens.',
            'portal_slug.required' => 'Informe o identificador para ativar o portal.',
            'brand_primary_color.regex' => 'A cor deve estar no formato #RRGGBB.',
            'brand_secondary_color.regex' => 'A cor deve estar no formato #RRGGBB.',
        ]);

        $planId = $data['plan_id'] ?? null;
        unset($data['plan_id']);

        // «Cliente PASSEG» é organização visual interna: só a equipe da Talents grava; para os demais o campo é ignorado.
        if (! PassegMark::visibleTo($request->user())) {
            unset($data['is_passeg_client']);
        }

        if (isset($data['address_state'])) {
            $data['address_state'] = strtoupper($data['address_state']);
        }

        $data = array_merge(Arr::except($data, 'modules'), CompanyModuleAccess::columnsForUpdate($data['modules'] ?? []));

        $admin = $company->registrationAdmin();
        [$followsEmail, $keptLoginReason] = $this->adminLoginChange($company, $admin, $data['contact_email'] ?? null);

        DB::transaction(function () use ($company, $data, $admin, $followsEmail) {
            $company->update($data);

            if ($followsEmail) {
                // O convite do e-mail antigo é apagado pelo modelo User; o novo só sai em «Reenviar convite».
                $admin->forceFill(['email' => $data['contact_email'], 'invitation_sent_at' => null])->save();
            }
        });

        if ($followsEmail) {
            $this->tenantAccess->reconcile($admin->fresh(), $company, $request->user());
        }

        DB::transaction(function () use ($company, $planId) {
            if (empty($planId)) {
                $company->subscriptions()->where('status', 'active')->update(['status' => 'cancelled']);

                return;
            }

            $active = $company->subscriptions()->where('status', 'active')->orderByDesc('id')->first();

            if ($active && (int) $active->plan_id === (int) $planId) {
                return;
            }

            $company->subscriptions()->where('status', 'active')->update(['status' => 'cancelled']);

            Subscription::create([
                'company_id' => $company->id,
                'plan_id' => $planId,
                'starts_at' => now(),
                'ends_at' => now()->addYear(),
                'status' => 'active',
            ]);
        });

        $redirect = redirect()->route('admin.companies.show', $company);

        if ($keptLoginReason !== null) {
            return $redirect->with('warning', "Empresa atualizada. O e-mail de login do administrador ({$admin->email}) não foi alterado: {$keptLoginReason}");
        }

        return $redirect->with('success', $followsEmail
            ? "Empresa atualizada. O login do administrador passou a ser {$admin->email}. Use «Reenviar convite» para enviar o cadastro."
            : 'Empresa atualizada.');
    }

    /**
     * O login do administrador acompanha o e-mail da empresa só quando o campo muda nesta edição e o cadastro dele
     * ainda está pendente.
     *
     * @return array{0: bool, 1: string|null} se o login muda e, quando o campo mudou e o login fica, o motivo
     */
    private function adminLoginChange(Company $company, ?User $admin, ?string $email): array
    {
        $email = Str::lower(trim((string) $email));

        if ($admin === null || $email === '' || $email === Str::lower((string) $company->contact_email) || $email === Str::lower($admin->email)) {
            return [false, null];
        }

        if ($admin->hasCompletedRegistration()) {
            return [false, 'o cadastro dele já foi concluído.'];
        }

        $elsewhere = UserWorkspace::query()
            ->where('user_id', $admin->id)
            ->where(fn ($q) => $q->whereNull('company_id')->orWhere('company_id', '!=', $company->id))
            ->exists();
        if ($elsewhere) {
            return [false, 'ele também tem acesso fora desta empresa. Altere o e-mail em Usuários da empresa.'];
        }

        if (EmailAddress::users($email)->whereKeyNot($admin->id)->exists()) {
            throw ValidationException::withMessages(['contact_email' => 'Este e-mail já está em uso por outro usuário.']);
        }

        return [true, null];
    }

    public function destroy(Request $request, Company $company, DeleteCompany $deleteCompany): RedirectResponse
    {
        // Mensagem na sessão da própria requisição: a desativação na PASSEG passa por outro inquilino.
        try {
            $deleteCompany->execute($company, $request->user());
        } catch (\Throwable $e) {
            report($e);
            $request->session()->flash('error', 'Não foi possível excluir a empresa. Nada foi alterado; tente de novo em instantes.');

            return redirect()->back();
        }

        $request->session()->flash('success', 'Empresa removida.');

        return redirect()->route('admin.companies.index');
    }

    public function resendInvitation(Company $company): RedirectResponse
    {
        $admin = $company->registrationAdmin();

        if ($admin === null) {
            return redirect()
                ->back()
                ->with('error', 'Não foi encontrado um administrador para esta empresa.');
        }

        try {
            $this->resendCompanyInvitation->execute($company);
        } catch (InvitationNotSentException $e) {
            // Motivo conhecido, com mensagem escrita para a tela (ex.: SMTP não configurado em produção).
            return redirect()
                ->back()
                ->with('error', 'Não foi possível reenviar o convite. '.$e->getMessage());
        } catch (\Throwable $e) {
            // Falha de envio: o detalhe (host, porta, resposta do servidor) fica só no log.
            report($e);

            return redirect()
                ->back()
                ->with('error', 'Não foi possível reenviar o convite agora. Verifique o SMTP em Configurações e tente de novo.');
        }

        $message = $admin->hasCompletedRegistration()
            ? 'Link para redefinir a senha enviado para '.$admin->email.'.'
            : 'Convite de cadastro reenviado para '.$admin->email.'.';

        return redirect()
            ->back()
            ->with('success', $message);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalizeCompanyActivityFields(array $data): array
    {
        if (array_key_exists('collective_bargaining_month', $data)
            && ($data['collective_bargaining_month'] === '' || $data['collective_bargaining_month'] === null)) {
            $data['collective_bargaining_month'] = null;
        }

        if (array_key_exists('activity_branch', $data)) {
            $branch = is_string($data['activity_branch']) ? trim($data['activity_branch']) : $data['activity_branch'];
            $data['activity_branch'] = $branch === '' ? null : $branch;
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalizeCompanyPortalFields(array $data): array
    {
        if (array_key_exists('portal_slug', $data)) {
            $slug = is_string($data['portal_slug']) ? strtolower(trim($data['portal_slug'])) : $data['portal_slug'];
            $data['portal_slug'] = $slug === '' ? null : $slug;
        }

        if (array_key_exists('brand_name', $data)) {
            $name = is_string($data['brand_name']) ? trim($data['brand_name']) : $data['brand_name'];
            $data['brand_name'] = $name === '' ? null : $name;
        }

        foreach (['brand_primary_color', 'brand_secondary_color'] as $key) {
            if (array_key_exists($key, $data)) {
                $color = is_string($data[$key]) ? trim($data[$key]) : $data[$key];
                $data[$key] = $color === '' ? null : $color;
            }
        }

        return $data;
    }

    public function attachTemplate(Company $company, SurveyTemplate $template): RedirectResponse
    {
        $company->surveyTemplates()->syncWithoutDetaching([$template->id]);

        return back()->with('success', 'Mapeamento vinculado à empresa.');
    }

    public function detachTemplate(Company $company, SurveyTemplate $template): RedirectResponse
    {
        $company->surveyTemplates()->detach($template->id);

        return back()->with('success', 'Mapeamento desvinculado da empresa.');
    }
}
