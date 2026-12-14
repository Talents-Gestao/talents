<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\DreAccount;
use App\Models\User;
use App\Services\Dre\DreChartService;
use App\Services\Dre\DreEntryWriter;
use App\Support\Dre\DreAmountParser;

/**
 * Exemplo fictício de 3 meses (jan–mar/2026) do DRE, calculado à mão, sobre o plano de contas padrão. Usado pelos
 * testes que conferem tela, PDF e Excel com os mesmos números e para popular o banco local nas capturas.
 *
 * Contas à mão:
 *
 *                          Janeiro       Fevereiro        Março          1º trimestre
 *   Receitas            80.500,00       60.000,00    108.200,75          248.700,75
 *     NR-1              40.000,00       30.000,00     55.000,50          125.000,50
 *     Contratação       25.000,00       20.000,00     30.000,00           75.000,00
 *     Direcionamento    15.000,00       10.000,00     22.000,00           47.000,00
 *     Outras receitas      500,00            0,00      1.200,25            1.700,25
 *   − Devoluções         1.500,00        3.000,00          0,00            4.500,00
 *   − Impostos           4.830,00        3.600,00      6.492,05           14.922,05
 *   = Receita líquida   74.170,00       53.400,00    101.708,70          229.278,70
 *   − Custos            37.200,00       34.200,00     42.900,00          114.300,00
 *   = Lucro bruto       36.970,00       19.200,00     58.808,70          114.978,70
 *   − Desp. adm.         7.500,00       10.000,00      8.500,00           26.000,00
 *   = Lucro 1           29.470,00        9.200,00     50.308,70           88.978,70
 *   − Investimentos      2.500,00       12.000,00      1.800,00           16.300,00
 *   = Lucro 2           26.970,00       -2.800,00     48.508,70           72.678,70
 *   − Diretoria         15.000,00       15.000,00     15.000,00           45.000,00
 *   = Lucro líquido     11.970,00      -17.800,00     33.508,70           27.678,70
 */
final class DreThreeMonthExample
{
    public const YEAR = 2026;

    /** Conta => [mês => valor pt-BR]. */
    public const VALUES = [
        'NR-1' => [1 => '40.000,00', 2 => '30.000,00', 3 => '55.000,50'],
        'Contratação' => [1 => '25.000,00', 2 => '20.000,00', 3 => '30.000,00'],
        'Direcionamento' => [1 => '15.000,00', 2 => '10.000,00', 3 => '22.000,00'],
        'Outras receitas' => [1 => '500,00', 3 => '1.200,25'],
        'Devoluções e cancelamentos' => [1 => '1.500,00', 2 => '3.000,00'],
        'Simples Nacional (DAS)' => [1 => '4.830,00', 2 => '3.600,00', 3 => '6.492,05'],
        'Equipe de entrega' => [1 => '28.000,00', 2 => '28.000,00', 3 => '30.000,00'],
        'Sistemas e softwares' => [1 => '2.200,00', 2 => '2.200,00', 3 => '2.400,00'],
        'Terceiros e consultores parceiros' => [1 => '3.000,00', 2 => '1.000,00', 3 => '5.000,00'],
        'Comissões de vendas' => [1 => '4.000,00', 2 => '3.000,00', 3 => '5.500,00'],
        'Aluguel' => [1 => '3.500,00', 2 => '3.500,00', 3 => '3.500,00'],
        'Contabilidade' => [1 => '1.200,00', 2 => '1.200,00', 3 => '1.200,00'],
        'Marketing' => [1 => '2.000,00', 2 => '4.000,00', 3 => '2.500,00'],
        'Tarifas bancárias e juros' => [1 => '350,00', 2 => '320,00', 3 => '410,30'],
        'Outras despesas administrativas' => [1 => '450,00', 2 => '980,00', 3 => '889,70'],
        'Equipamentos' => [1 => '2.500,00', 2 => '12.000,00'],
        'Cursos e capacitação' => [3 => '1.800,00'],
        'Pró-labore' => [1 => '15.000,00', 2 => '15.000,00', 3 => '15.000,00'],
    ];

    /** Subtotais esperados em centavos: chave => [jan, fev, mar, 1º trimestre]. */
    public const EXPECTED = [
        'gross_revenue' => [8_050_000, 6_000_000, 10_820_075, 24_870_075],
        'net_revenue' => [7_417_000, 5_340_000, 10_170_870, 22_927_870],
        'gross_profit' => [3_697_000, 1_920_000, 5_880_870, 11_497_870],
        'profit_1' => [2_947_000, 920_000, 5_030_870, 8_897_870],
        'profit_2' => [2_697_000, -280_000, 4_850_870, 7_267_870],
        'net_profit' => [1_197_000, -1_780_000, 3_350_870, 2_767_870],
    ];

    public static function seed(User $user): void
    {
        app(DreChartService::class)->createDefaultChart($user);
        $accounts = DreAccount::query()->get()->keyBy('name');

        $values = [];
        foreach (self::VALUES as $name => $months) {
            foreach ($months as $month => $value) {
                $values[] = ['account' => $accounts[$name], 'month' => $month, 'cents' => DreAmountParser::parse($value)];
            }
        }

        app(DreEntryWriter::class)->saveMany(self::YEAR, $values, $user);
    }
}
