<?php

declare(strict_types=1);

namespace App\Support\Perception;

use App\Models\Company;
use App\Models\PerceptionEmployeeResponse;
use App\Support\Nr1GroupPrivacy;

/**
 * Resultado agregado dos colaboradores de uma empresa (PRD 7.14). Toda exibição passa por aqui e pelo grupo mínimo
 * (Nr1GroupPrivacy): abaixo de max(5, min_group_size), só a contagem e «respostas insuficientes».
 */
final class PerceptionEmployeeResults
{
    /**
     * @return array{responses: int, minimum: int, sufficient: bool, dimensions: list<array{dimension: string, label: string, average: float}>}
     */
    public function forCompany(Company $company): array
    {
        $minimum = Nr1GroupPrivacy::minimum((int) config('perception.min_group_size', Nr1GroupPrivacy::FLOOR));
        $answers = PerceptionEmployeeResponse::query()->where('company_id', $company->id)->pluck('answers');
        $responses = $answers->count();

        if ($responses < $minimum) {
            return ['responses' => $responses, 'minimum' => $minimum, 'sufficient' => false, 'dimensions' => []];
        }

        $sums = [];
        $counts = [];
        foreach ($answers as $list) {
            foreach ((array) $list as $answer) {
                $dimension = (string) ($answer['dimension'] ?? '');
                $sums[$dimension] = ($sums[$dimension] ?? 0) + (int) ($answer['value'] ?? 0);
                $counts[$dimension] = ($counts[$dimension] ?? 0) + 1;
            }
        }

        $dimensions = [];
        foreach (PerceptionQuestionnaire::dimensions(PerceptionQuestionnaire::EMPLOYEE) as $dimension) {
            // Uma dimensão com menos respostas que o mínimo (pergunta trocada no meio) também fica de fora.
            if (($counts[$dimension] ?? 0) < $minimum) {
                continue;
            }
            $dimensions[] = [
                'dimension' => $dimension,
                'label' => PerceptionQuestionnaire::dimensionLabel($dimension),
                'average' => round($sums[$dimension] / $counts[$dimension], 2),
            ];
        }

        return ['responses' => $responses, 'minimum' => $minimum, 'sufficient' => true, 'dimensions' => $dimensions];
    }
}
