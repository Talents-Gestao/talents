<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Finance\Dre;

use App\Enums\DreGroup;
use App\Http\Controllers\Admin\Finance\Dre\Concerns\DrePermissions;
use App\Http\Controllers\Controller;
use App\Models\DreAccount;
use App\Models\DreServiceLine;
use App\Services\Dre\DreChartService;
use App\Services\Dre\DreException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Plano de contas do DRE: contas dentro dos grupos fixos e linhas de serviço; plano padrão por ação explícita. */
class DreAccountController extends Controller
{
    use DrePermissions;

    public function index(Request $request): Response
    {
        $accounts = DreAccount::query()->with('serviceLine:id,name')->withCount('entries')->ordered()->get()
            ->groupBy(fn (DreAccount $a) => $a->group->value);

        $groups = array_map(fn (DreGroup $group) => [
            'key' => $group->value,
            'label' => $group->label(),
            'sign' => $group->sign(),
            'by_service_line' => $group->classifiedByServiceLine(),
            'accounts' => $accounts->get($group->value, collect())->map(fn (DreAccount $a) => [
                'id' => $a->id,
                'name' => $a->name,
                'is_active' => $a->is_active,
                'service_line' => $a->serviceLine?->name,
                'has_entries' => $a->entries_count > 0,
            ])->values()->all(),
        ], DreGroup::cases());

        return Inertia::render('Admin/Finance/Dre/Accounts', [
            'groups' => $groups,
            'serviceLines' => DreServiceLine::query()->withCount('accounts')->ordered()->get()->map(fn (DreServiceLine $l) => [
                'id' => $l->id,
                'name' => $l->name,
                'is_active' => $l->is_active,
            ])->all(),
            'hasChart' => DreAccount::query()->exists(),
            'can' => $this->drePermissions($request),
        ]);
    }

    public function createDefault(Request $request, DreChartService $chart): RedirectResponse
    {
        $created = $chart->createDefaultChart($request->user());

        return back()->with('success', $created === 0
            ? 'O plano de contas padrão já estava completo.'
            : "Plano de contas padrão criado ({$created} contas).");
    }

    public function store(Request $request, DreChartService $chart): RedirectResponse
    {
        $data = $request->validate([
            'group' => ['required', Rule::enum(DreGroup::class)],
            'name' => [
                'required', 'string', 'max:120',
                Rule::unique('dre_accounts', 'name')->where('group', (string) $request->input('group')),
            ],
            'service_line_id' => ['nullable', 'integer', Rule::exists('dre_service_lines', 'id')->where('is_active', true)],
        ], $this->messages());

        $chart->createAccount(DreGroup::from($data['group']), trim($data['name']), $data['service_line_id'] ?? null, $request->user());

        return back()->with('success', 'Conta criada.');
    }

    public function update(Request $request, DreAccount $account, DreChartService $chart): RedirectResponse
    {
        $data = $request->validate([
            'name' => [
                'required', 'string', 'max:120',
                Rule::unique('dre_accounts', 'name')->where('group', $account->group->value)->ignore($account->id),
            ],
        ], $this->messages());

        $chart->renameAccount($account, trim($data['name']), $request->user());

        return back()->with('success', 'Conta renomeada.');
    }

    public function toggle(Request $request, DreAccount $account, DreChartService $chart): RedirectResponse
    {
        $data = $request->validate(['active' => ['required', 'boolean']]);

        try {
            $chart->setAccountActive($account, (bool) $data['active'], $request->user());
        } catch (DreException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $data['active'] ? 'Conta reativada.' : 'Conta desativada. O histórico continua no DRE.');
    }

    public function destroy(Request $request, DreAccount $account, DreChartService $chart): RedirectResponse
    {
        try {
            $chart->deleteAccount($account, $request->user());
        } catch (DreException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Conta apagada.');
    }

    /** @return array<string, string> */
    private function messages(): array
    {
        return [
            'group.*' => 'Grupo inválido.',
            'name.required' => 'Informe o nome da conta.',
            'name.max' => 'O nome pode ter no máximo 120 caracteres.',
            'name.unique' => 'Já existe uma conta com este nome neste grupo.',
            'service_line_id.*' => 'Linha de serviço inválida.',
        ];
    }
}
