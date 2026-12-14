<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Os 7 grupos fixos do DRE gerencial (PRD 7.10.8), na ordem do demonstrativo. Não são editáveis: as contas
 * vivem dentro deles. Valores sempre positivos nas contas; o grupo diz se soma (receitas) ou subtrai (os demais).
 */
enum DreGroup: string
{
    case Revenue = 'revenue';
    case Returns = 'returns';
    case Taxes = 'taxes';
    case Costs = 'costs';
    case AdministrativeExpenses = 'administrative_expenses';
    case Investments = 'investments';
    case DirectorExpenses = 'director_expenses';

    public function label(): string
    {
        return match ($this) {
            self::Revenue => 'Receitas',
            self::Returns => 'Devoluções',
            self::Taxes => 'Impostos',
            self::Costs => 'Custos',
            self::AdministrativeExpenses => 'Despesas administrativas',
            self::Investments => 'Investimentos',
            self::DirectorExpenses => 'Despesas da diretoria',
        };
    }

    /** +1 soma no resultado, −1 subtrai. */
    public function sign(): int
    {
        return $this === self::Revenue ? 1 : -1;
    }

    /** Só a receita é classificada por linha de serviço nesta versão. */
    public function classifiedByServiceLine(): bool
    {
        return $this === self::Revenue;
    }

    public function order(): int
    {
        return (int) array_search($this, self::cases(), true);
    }
}
