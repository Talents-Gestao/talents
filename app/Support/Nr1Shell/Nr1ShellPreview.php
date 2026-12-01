<?php

declare(strict_types=1);

namespace App\Support\Nr1Shell;

use App\Enums\UserRole;
use App\Enums\WorkspaceType;
use App\Models\Company;
use App\Models\User;
use App\Models\UserWorkspace;
use Illuminate\Http\Request;

/**
 * «Ver como o cliente» (só Talents): o painel é montado pelo MESMO caminho da empresa (perfil Empresa, mesmos
 * presenters, gate e regras de privacidade), com um gestor da empresa em memória. Nada é gravado: o usuário e o
 * workspace simulados nunca são salvos, e a prévia não registra acesso nem mexe na sessão do painel.
 */
final class Nr1ShellPreview
{
    /** Seções da prévia: o menu do gestor da empresa, na ordem da sidebar («Campanha NR-1» fica fora do menu). */
    public static function sections(): array
    {
        return array_values(array_filter(
            Nr1Shell::MATRIX[Nr1Shell::PROFILE_EMPRESA],
            fn (string $section) => $section !== 'campanha',
        ));
    }

    /**
     * Gestor (company_admin) da empresa, em memória: tem as permissões de todos os módulos habilitados na empresa,
     * como o administrador do cliente. Não tem id nem registro no banco.
     */
    public static function viewerFor(Company $company): User
    {
        $workspace = new UserWorkspace;
        $workspace->forceFill([
            'workspace_type' => WorkspaceType::Company,
            'company_id' => $company->id,
            'role' => UserRole::CompanyAdmin,
            'is_owner' => false,
            'is_active' => true,
        ]);
        $workspace->setRelation('company', $company);
        $workspace->setRelation('permissions', collect());

        $viewer = new User;
        $viewer->forceFill([
            'name' => 'Pré-visualização',
            'role' => UserRole::CompanyAdmin,
            'company_id' => $company->id,
            'is_active' => true,
            'is_owner' => false,
        ]);
        $viewer->setRelation('company', $company);
        $viewer->setActiveWorkspace($workspace);

        return $viewer;
    }

    /** Cópia da requisição em que `$request->user()` é o gestor simulado (a sessão continua a mesma, só leitura). */
    public static function requestAs(Request $request, User $viewer): Request
    {
        $copy = $request->duplicate();
        $copy->setUserResolver(fn () => $viewer);
        if ($request->hasSession()) {
            $copy->setLaravelSession($request->session());
        }

        return $copy;
    }
}
