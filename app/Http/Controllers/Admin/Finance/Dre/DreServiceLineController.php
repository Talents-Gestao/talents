<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Finance\Dre;

use App\Http\Controllers\Controller;
use App\Models\DreAccount;
use App\Models\DreServiceLine;
use App\Services\Dre\DreChartService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Linhas de serviço do DRE: criar (com a conta de receita), renomear, desativar e reativar. Nunca apagar. */
class DreServiceLineController extends Controller
{
    public function store(Request $request, DreChartService $chart): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('dre_service_lines', 'name')],
        ], $this->messages());

        $name = trim($data['name']);
        if (DreAccount::query()->where('group', 'revenue')->where('name', $name)->exists()) {
            return back()->withErrors(['name' => 'Já existe uma conta de receita com este nome.']);
        }

        $chart->createServiceLine($name, $request->user());

        return back()->with('success', 'Linha de serviço criada, com a conta de receita dela.');
    }

    public function update(Request $request, DreServiceLine $line, DreChartService $chart): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('dre_service_lines', 'name')->ignore($line->id)],
        ], $this->messages());

        $chart->renameServiceLine($line, trim($data['name']), $request->user());

        return back()->with('success', 'Linha de serviço renomeada.');
    }

    public function toggle(Request $request, DreServiceLine $line, DreChartService $chart): RedirectResponse
    {
        $data = $request->validate(['active' => ['required', 'boolean']]);
        $chart->setServiceLineActive($line, (bool) $data['active'], $request->user());

        return back()->with('success', $data['active']
            ? 'Linha de serviço reativada.'
            : 'Linha de serviço desativada, com as contas de receita dela. O histórico continua no DRE.');
    }

    /** @return array<string, string> */
    private function messages(): array
    {
        return [
            'name.required' => 'Informe o nome da linha de serviço.',
            'name.max' => 'O nome pode ter no máximo 80 caracteres.',
            'name.unique' => 'Já existe uma linha de serviço com este nome.',
        ];
    }
}
