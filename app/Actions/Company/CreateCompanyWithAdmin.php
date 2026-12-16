<?php

declare(strict_types=1);

namespace App\Actions\Company;

use App\Actions\Surveys\CreateSurveyCampaign;
use App\Enums\UserRole;
use App\Mail\CompanyAdminAddedMail;
use App\Mail\CompanyAdminInvitationMail;
use App\Models\Company;
use App\Models\Subscription;
use App\Models\User;
use App\Support\Companies\CompanyAdminAccount;
use App\Support\Companies\CompanyModuleAccess;
use App\Support\EmailAddress;
use App\Support\InvitationPassword;
use App\Support\WorkspaceManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Cria a empresa cliente com o primeiro company_admin (e-mail de contato) e envia o convite de acesso. Se o e-mail já
 * é de um usuário de portal, a conta é vinculada à empresa nova (sem conta nova e sem mudar o workspace principal):
 * quem já tem senha só é avisado; quem não definiu recebe o convite de novo (o link anterior deixa de valer).
 * Fluxo único do cadastro de empresa (Admin → Empresas) e da conversão de lead em cliente.
 */
final class CreateCompanyWithAdmin
{
    public function __construct(
        private WorkspaceManager $workspaceManager,
    ) {}

    /**
     * @param  array<string, mixed>  $data  Campos já validados; `name` e `contact_email` obrigatórios.
     *                                      `admin_name` (opcional) é o nome do primeiro administrador.
     * @param  (callable(Company): void)|null  $afterCreate  Roda na mesma transação, depois de criar empresa e administrador.
     * @return array{company: Company, admin: User, linked: bool, invitation_failed: bool} `linked`: a conta já
     *                                                                                     existia; `invitation_failed`:
     *                                                                                     o e-mail não saiu (detalhe só
     *                                                                                     no log; nenhum link fica valendo)
     */
    public function execute(array $data, ?callable $afterCreate = null): array
    {
        $state = $data['address_state'] ?? null;
        $state = is_string($state) && $state !== '' ? strtoupper($state) : null;
        // O e-mail da empresa é o login do primeiro administrador: sempre na forma única.
        $data['contact_email'] = EmailAddress::normalize($data['contact_email']);

        [$company, $admin, $linked] = DB::transaction(function () use ($data, $state, $afterCreate) {
            $company = Company::create([
                'name' => $data['name'],
                'contact_email' => $data['contact_email'],
                'instagram' => $data['instagram'] ?? null,
                'legal_name' => $data['legal_name'] ?? null,
                'cnpj' => $data['cnpj'] ?? null,
                'segment' => $data['segment'] ?? null,
                'activity_branch' => $data['activity_branch'] ?? null,
                'collective_bargaining_month' => $data['collective_bargaining_month'] ?? null,
                'address_street' => $data['address_street'] ?? null,
                'address_neighborhood' => $data['address_neighborhood'] ?? null,
                'address_city' => $data['address_city'] ?? null,
                'address_state' => $state,
                'address_zip' => $data['address_zip'] ?? null,
                'tax_regime' => $data['tax_regime'] ?? null,
                'employee_count_estimate' => $data['employee_count_estimate'] ?? null,
                'is_active' => $data['is_active'] ?? true,
                'complaints_public_token' => (string) Str::uuid(),
            ] + CompanyModuleAccess::columnsForNewCompany(
                empty($data['plan_id']) ? null : (int) $data['plan_id'],
                $data['modules'] ?? null,
            ));

            // Setores informados no cadastro (modal «Gerenciar setores»), sem repetir nem vazio.
            foreach (collect($data['departments'] ?? [])->map(fn ($name) => trim((string) $name))->filter()->unique(fn ($name) => mb_strtolower($name)) as $name) {
                $company->departments()->create(['name' => $name]);
            }

            // Modelo NR-1 de 39 perguntas (V11) já vinculado: é o padrão ao criar a campanha, em qualquer inquilino.
            $company->surveyTemplates()->syncWithoutDetaching(CreateSurveyCampaign::currentInstrumentTemplateIds());

            if (! empty($data['plan_id'])) {
                Subscription::create([
                    'company_id' => $company->id,
                    'plan_id' => $data['plan_id'],
                    'starts_at' => now(),
                    'ends_at' => now()->addYear(),
                    'status' => 'active',
                ]);
            }

            if (CompanyAdminAccount::isReserved($data['contact_email'])) {
                throw ValidationException::withMessages(['contact_email' => CompanyAdminAccount::RESERVED_MESSAGE]);
            }

            $admin = CompanyAdminAccount::find($data['contact_email']);
            $linked = $admin !== null;

            $admin ??= User::create([
                'name' => $data['admin_name'] ?? $data['name'],
                'email' => $data['contact_email'],
                'password' => Hash::make(Str::password(32)),
                'role' => UserRole::CompanyAdmin,
                'company_id' => $company->id,
                'email_verified_at' => now(),
            ]);

            $this->workspaceManager->createCompanyWorkspace($admin, $company->id, UserRole::CompanyAdmin);

            if ($afterCreate !== null) {
                $afterCreate($company);
            }

            return [$company, $admin, $linked];
        });

        $registered = $linked && $admin->hasCompletedRegistration();
        $invitationFailed = false;
        try {
            if ($registered) {
                Mail::to($admin->email)->send(new CompanyAdminAddedMail($admin, $company));
            } else {
                $token = InvitationPassword::createToken($admin);
                $resetUrl = InvitationPassword::setPasswordUrl($admin, $token);

                Mail::to($admin->email)->send(new CompanyAdminInvitationMail($admin, $company, $resetUrl));

                if ($linked) {
                    $admin->forceFill(['invitation_sent_at' => now()])->save();
                }
            }
        } catch (\Throwable $e) {
            report($e);
            $invitationFailed = true;

            // O link não saiu: não fica valendo. «Reenviar convite» cria outro.
            if (! $registered) {
                try {
                    InvitationPassword::deleteToken($admin);
                    $admin->forceFill(['invitation_sent_at' => null])->save();
                } catch (\Throwable $cleanup) {
                    report($cleanup);
                }
            }
        }

        return ['company' => $company, 'admin' => $admin, 'linked' => $linked, 'invitation_failed' => $invitationFailed];
    }
}
