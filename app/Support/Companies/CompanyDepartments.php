<?php

declare(strict_types=1);

namespace App\Support\Companies;

use App\Models\CompanyEmployee;
use App\Models\Complaint;
use App\Models\Department;
use App\Models\MethodologySurveyResponse;
use App\Models\SurveyResponse;
use App\Models\SurveyResult;
use Illuminate\Validation\Rule;

/**
 * Regras únicas dos setores da empresa (portal, admin e NR-1): nome obrigatório e sem repetir na mesma empresa;
 * remover só quando nada aponta para o setor (senão desativa, para não perder o vínculo das respostas); a campanha
 * NR-1 exige ao menos um setor ativo.
 */
final class CompanyDepartments
{
    public const REQUIRED_FOR_SURVEY = 'Não é possível criar uma pesquisa sem ao menos um setor cadastrado. Cadastre os setores da empresa e tente novamente.';

    public const SHORT_NOTICE = 'Cadastre ao menos um setor';

    /** @return array<string, list<mixed>> */
    public static function rules(int $companyId, ?int $ignoreId = null): array
    {
        return [
            'name' => [
                'required', 'string', 'max:255',
                Rule::unique('departments', 'name')->where('company_id', $companyId)->ignore($ignoreId),
            ],
        ];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return ['name.unique' => 'Já existe um setor com esse nome nesta empresa.'];
    }

    public static function hasActive(int $companyId): bool
    {
        return Department::query()->where('company_id', $companyId)->active()->exists();
    }

    public static function isReferenced(Department $department): bool
    {
        foreach ([SurveyResponse::class, SurveyResult::class, MethodologySurveyResponse::class, Complaint::class, CompanyEmployee::class] as $model) {
            if ($model::query()->where('department_id', $department->id)->exists()) {
                return true;
            }
        }

        return false;
    }

    /** Remove o setor sem vínculo; com vínculo, só desativa. Devolve 'removed' ou 'deactivated'. */
    public static function remove(Department $department): string
    {
        if (self::isReferenced($department)) {
            $department->update(['is_active' => false]);

            return 'deactivated';
        }

        $department->delete();

        return 'removed';
    }

    /** @return list<array{id: int, name: string, is_active: bool}> */
    public static function listFor(int $companyId): array
    {
        return Department::query()
            ->where('company_id', $companyId)
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get(['id', 'name', 'is_active'])
            ->map(fn (Department $d) => ['id' => (int) $d->id, 'name' => (string) $d->name, 'is_active' => (bool) $d->is_active])
            ->all();
    }
}
