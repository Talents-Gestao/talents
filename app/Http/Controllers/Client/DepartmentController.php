<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Support\Companies\CompanyDepartments;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DepartmentController extends Controller
{
    public function index(Request $request): Response
    {
        $departments = Department::query()
            ->where('company_id', $request->user()->company_id)
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->paginate(30);

        return Inertia::render('Client/Departments/Index', [
            'departments' => $departments,
            'editingId' => $request->integer('editar') ?: null,
        ]);
    }

    /** O cadastro é feito na própria listagem: o endereço /create leva até ela. */
    public function create(): RedirectResponse
    {
        return redirect()->route('client.departments.index');
    }

    /** A edição é feita na própria listagem: o endereço /edit abre a renomeação do item. */
    public function edit(Request $request, Department $department): RedirectResponse
    {
        $this->authorizeCompany($request, $department);

        return redirect()->route('client.departments.index', ['editar' => $department->id]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['name' => trim((string) $request->input('name'))]);
        $data = $request->validate(CompanyDepartments::rules((int) $request->user()->company_id), CompanyDepartments::messages());

        Department::create([
            'company_id' => $request->user()->company_id,
            'name' => $data['name'],
        ]);

        return back()->with('success', 'Setor cadastrado.');
    }

    public function update(Request $request, Department $department): RedirectResponse
    {
        $this->authorizeCompany($request, $department);

        $request->merge(['name' => trim((string) $request->input('name'))]);
        $data = $request->validate(CompanyDepartments::rules((int) $department->company_id, (int) $department->id), CompanyDepartments::messages());

        $department->update($data);

        return back()->with('success', 'Setor atualizado.');
    }

    public function destroy(Request $request, Department $department): RedirectResponse
    {
        $this->authorizeCompany($request, $department);

        // Com respostas ou registros vinculados, só desativa (mesma regra do admin).
        return back()->with('success', CompanyDepartments::remove($department) === 'removed'
            ? 'Setor removido.'
            : 'O setor tem respostas ou registros vinculados: foi desativado e continua no histórico.');
    }

    private function authorizeCompany(Request $request, Department $department): void
    {
        abort_unless($department->company_id === $request->user()->company_id, 403);
    }
}
