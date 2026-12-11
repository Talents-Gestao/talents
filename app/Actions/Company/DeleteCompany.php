<?php

namespace App\Actions\Company;

use App\Enums\WorkspaceType;
use App\Models\Company;
use App\Models\User;
use App\Models\UserWorkspace;
use App\Support\WorkspaceManager;
use App\Tenancy\TenantAccessProvisioner;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Exclui a empresa e só o que é dela, tudo ou nada: quem não tem outro acesso perde a conta; quem tem acesso a outra
 * empresa ou à equipe perde só o vínculo com esta, e o workspace principal (colunas legadas) passa para o que sobrou.
 * Na empresa vinculada a um inquilino (PASSEG), os logins que os Acessos dela criaram lá são desativados na mesma
 * transação (o banco é único): se a desativação falhar, nada é excluído.
 */
class DeleteCompany
{
    public function __construct(
        private readonly WorkspaceManager $workspaces,
        private readonly TenantAccessProvisioner $tenantAccess,
    ) {}

    public function execute(Company $company, ?User $actor = null): void
    {
        DB::transaction(function () use ($company, $actor): void {
            foreach ($this->usersOf($company) as $user) {
                $this->tenantAccess->deactivateForDeletedCompany($user, $company, $actor);

                UserWorkspace::query()
                    ->where('user_id', $user->id)
                    ->where('workspace_type', WorkspaceType::Company)
                    ->where('company_id', $company->id)
                    ->get()
                    ->each(function (UserWorkspace $workspace): void {
                        $workspace->permissions()->delete();
                        $workspace->delete();
                    });

                if ($user->workspaces()->doesntExist()) {
                    $user->delete();
                } else {
                    $this->workspaces->syncLegacyUserColumns($user);
                }
            }

            $company->delete();
        });
    }

    /**
     * Quem tem vínculo com a empresa, pelo workspace ou pela coluna legada.
     *
     * @return Collection<int, User>
     */
    private function usersOf(Company $company)
    {
        return User::query()
            ->where(fn ($q) => $q
                ->where('company_id', $company->id)
                ->orWhereHas('workspaces', fn ($w) => $w
                    ->where('workspace_type', WorkspaceType::Company)
                    ->where('company_id', $company->id)))
            ->orderBy('id')
            ->get();
    }
}
