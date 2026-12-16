<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Department;
use App\Support\Companies\CompanyDepartments;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Setores da empresa no admin (modal «Gerenciar setores» em Editar empresa, Talents e /passeg). Mesmas regras do portal
 * (CompanyDepartments); a rota usa scopeBindings: setor de outra empresa dá 404.
 */
class CompanyDepartmentController extends Controller
{
    public function store(Request $request, Company $company): RedirectResponse
    {
        $request->merge(['name' => trim((string) $request->input('name'))]);
        $data = $request->validate(CompanyDepartments::rules($company->id), CompanyDepartments::messages());

        $company->departments()->create(['name' => $data['name']]);

        return back()->with('success', 'Setor cadastrado.');
    }

    public function update(Request $request, Company $company, Department $department): RedirectResponse
    {
        $request->merge(['name' => trim((string) $request->input('name', $department->name))]);
        $data = $request->validate(
            CompanyDepartments::rules($company->id, $department->id) + ['is_active' => ['sometimes', 'boolean']],
            CompanyDepartments::messages(),
        );

        $department->update($data);

        return back()->with('success', 'Setor atualizado.');
    }

    public function destroy(Company $company, Department $department): RedirectResponse
    {
        return back()->with('success', CompanyDepartments::remove($department) === 'removed'
            ? 'Setor removido.'
            : 'O setor tem respostas ou registros vinculados: foi desativado e continua no histórico.');
    }
}
