<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Department;
use App\Support\Companies\CompanyDepartments;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Setores da empresa no admin (modal «Gerenciar setores» em Editar empresa, Talents e /passeg). Mesmas regras do portal
 * (CompanyDepartments); a rota usa scopeBindings: setor de outra empresa dá 404. Pedido em JSON (modal do NR-1
 * «Criar nova pesquisa», fora da tela da empresa) recebe a lista atualizada em vez do redirecionamento.
 */
class CompanyDepartmentController extends Controller
{
    public function index(Company $company): JsonResponse
    {
        return response()->json(['departments' => CompanyDepartments::listFor($company->id)]);
    }

    public function store(Request $request, Company $company): RedirectResponse|JsonResponse
    {
        $request->merge(['name' => trim((string) $request->input('name'))]);
        $data = $request->validate(CompanyDepartments::rules($company->id), CompanyDepartments::messages());

        $company->departments()->create(['name' => $data['name']]);

        return $this->respond($request, $company, 'Setor cadastrado.');
    }

    public function update(Request $request, Company $company, Department $department): RedirectResponse|JsonResponse
    {
        $request->merge(['name' => trim((string) $request->input('name', $department->name))]);
        $data = $request->validate(
            CompanyDepartments::rules($company->id, $department->id) + ['is_active' => ['sometimes', 'boolean']],
            CompanyDepartments::messages(),
        );

        $department->update($data);

        return $this->respond($request, $company, 'Setor atualizado.');
    }

    public function destroy(Request $request, Company $company, Department $department): RedirectResponse|JsonResponse
    {
        return $this->respond($request, $company, CompanyDepartments::remove($department) === 'removed'
            ? 'Setor removido.'
            : 'O setor tem respostas ou registros vinculados: foi desativado e continua no histórico.');
    }

    private function respond(Request $request, Company $company, string $message): RedirectResponse|JsonResponse
    {
        if ($request->wantsJson()) {
            return response()->json(['message' => $message, 'departments' => CompanyDepartments::listFor($company->id)]);
        }

        return back()->with('success', $message);
    }
}
