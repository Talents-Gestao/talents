<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\User;
use App\Support\WorkspaceManager;
use App\Tenancy\TenantAccessProvisioner;
use App\Tenancy\TenantAccessProvisioningException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Ações da tela Clientes › empresa vinculada a um inquilino (PASSEG) › Acessos: sincronizar os Acessos que ainda
 * não têm login no inquilino, definir o Owner e reenviar o convite. Tudo passa por {@see TenantAccessProvisioner}.
 * Empresa que não é a vinculada: 404. Rotas com `admin.can:companies,edit`.
 */
class CompanyTenantAccessController extends Controller
{
    public function __construct(
        private readonly TenantAccessProvisioner $tenantAccess,
        private readonly WorkspaceManager $workspaces,
    ) {}

    public function sync(Request $request, Company $company): RedirectResponse
    {
        $tenant = $this->tenantFor($company);
        $report = $this->tenantAccess->syncAll($company, $request->user());

        $parts = [];
        $invited = 0;
        $failed = [];
        foreach ($report['created'] as $provisioned) {
            try {
                $this->tenantAccess->sendInvitation($provisioned);
                $invited++;
            } catch (\Throwable $e) {
                report($e);
                $failed[] = $provisioned['user']->email;
            }
        }

        $created = count($report['created']);
        $parts[] = $created === 0
            ? "Nenhum acesso novo para sincronizar com o sistema {$tenant->name()}."
            : "{$created} acesso(s) sincronizado(s) com o sistema {$tenant->name()}; {$invited} convite(s) enviado(s).";
        if ($failed !== []) {
            $parts[] = 'Convite não enviado para: '.implode(', ', $failed).' (use «Reenviar convite»).';
        }

        $redirect = redirect()->route('admin.companies.users.index', $company);
        if ($report['conflicts'] !== []) {
            $parts[] = 'Não sincronizados: '.implode('; ', array_map(fn ($c) => $c['email'].' ('.$c['message'].')', $report['conflicts']));

            return $redirect->with('error', implode(' ', $parts));
        }

        return $redirect->with('success', implode(' ', $parts));
    }

    public function owner(Request $request, Company $company, User $user): RedirectResponse
    {
        $tenant = $this->tenantFor($company);
        $this->assertAccess($company, $user);

        try {
            $this->tenantAccess->setOwner($user, $company, $request->user());
        } catch (TenantAccessProvisioningException $e) {
            return redirect()->route('admin.companies.users.index', $company)->with('error', $e->getMessage());
        }

        return redirect()->route('admin.companies.users.index', $company)
            ->with('success', "{$user->name} é o Owner do sistema {$tenant->name()}.");
    }

    public function invitation(Request $request, Company $company, User $user): RedirectResponse
    {
        $tenant = $this->tenantFor($company);
        $this->assertAccess($company, $user);

        try {
            $this->tenantAccess->resendInvitation($user, $company, $request->user());
        } catch (TenantAccessProvisioningException $e) {
            return redirect()->route('admin.companies.users.index', $company)->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            report($e);

            return redirect()->route('admin.companies.users.index', $company)
                ->with('warning', "Não foi possível enviar o convite do sistema {$tenant->name()} para {$user->email}. Tente novamente em instantes.");
        }

        return redirect()->route('admin.companies.users.index', $company)
            ->with('success', "Convite do sistema {$tenant->name()} reenviado para {$user->email}.");
    }

    private function tenantFor(Company $company)
    {
        $tenant = $this->tenantAccess->linkedTenantFor($company);
        abort_if($tenant === null, 404);

        return $tenant;
    }

    private function assertAccess(Company $company, User $user): void
    {
        abort_unless($this->workspaces->companyWorkspaceFor($user, $company->id), 404);
    }
}
