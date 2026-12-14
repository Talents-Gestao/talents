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

    /** Frase curta do tópico: o que entra nele. */
    public function description(): string
    {
        return match ($this) {
            self::Revenue => 'Tudo o que foi faturado no mês, por linha de serviço.',
            self::Returns => 'Cancelamentos, estornos e descontos devolvidos ao cliente.',
            self::Taxes => 'Impostos sobre o faturamento (Simples Nacional).',
            self::Costs => 'Gastos diretos para entregar o serviço.',
            self::AdministrativeExpenses => 'Gastos para manter a operação, inclusive tarifas e juros.',
            self::Investments => 'Compras e capacitação que geram retorno no futuro.',
            self::DirectorExpenses => 'Pró-labore e demais retiradas da diretoria.',
        };
    }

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
