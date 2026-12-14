<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Dre;

use App\Support\Dre\DreAmountParser;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use InvalidArgumentException;

/**
 * Lançamentos do DRE de um ano: lista de {conta, mês, valor em texto pt-BR}. Vazio vale zero; negativo, texto e
 * formato inválido são recusados com a mensagem no próprio campo. Tudo ou nada: com um erro, nada é gravado.
 */
class UpsertDreEntriesRequest extends FormRequest
{
    /** @var array<int, int> índice => centavos */
    private array $parsed = [];

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'year' => ['required', 'integer', 'between:2000,2100'],
            'entries' => ['required', 'array', 'min:1', 'max:1000'],
            'entries.*.account_id' => ['required', 'integer', 'exists:dre_accounts,id'],
            'entries.*.month' => ['required', 'integer', 'between:1,12'],
            'entries.*.value' => ['nullable', 'string', 'max:30'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'year.*' => 'Ano inválido.',
            'entries.required' => 'Nenhum valor para salvar.',
            'entries.max' => 'Muitos valores de uma vez. Salve por partes.',
            'entries.*.account_id.*' => 'Conta não encontrada.',
            'entries.*.month.*' => 'Mês inválido.',
            'entries.*.value.string' => DreAmountParser::INVALID_MESSAGE,
            'entries.*.value.max' => DreAmountParser::INVALID_MESSAGE,
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                foreach ((array) $this->input('entries', []) as $index => $entry) {
                    $raw = is_array($entry) ? ($entry['value'] ?? null) : null;
                    if ($raw !== null && ! is_string($raw)) {
                        continue;
                    }
                    try {
                        $this->parsed[(int) $index] = DreAmountParser::parse($raw);
                    } catch (InvalidArgumentException $e) {
                        $validator->errors()->add("entries.{$index}.value", $e->getMessage());
                    }
                }
            },
        ];
    }

    /** @return list<array{account_id: int, month: int, cents: int}> */
    public function values(): array
    {
        $values = [];
        foreach ($this->validated('entries') as $index => $entry) {
            $values[] = [
                'account_id' => (int) $entry['account_id'],
                'month' => (int) $entry['month'],
                'cents' => $this->parsed[(int) $index] ?? 0,
            ];
        }

        return $values;
    }
}
