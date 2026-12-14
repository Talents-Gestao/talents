<?php

declare(strict_types=1);

namespace App\Support\Dre;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Período do DRE (regime de competência, exercício = ano civil): um mês, um trimestre ou o acumulado de janeiro até
 * o mês escolhido. `month` é o mês de referência (no trimestre, qualquer mês dele).
 */
final class DrePeriod
{
    public const MONTH = 'month';

    public const QUARTER = 'quarter';

    public const YEAR_TO_DATE = 'ytd';

    public const MODES = [self::MONTH, self::QUARTER, self::YEAR_TO_DATE];

    private const MONTH_NAMES = [
        1 => 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho',
        'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro',
    ];

    public function __construct(
        public readonly string $mode,
        public readonly int $year,
        public readonly int $month,
    ) {
        if (! in_array($mode, self::MODES, true)) {
            throw new InvalidArgumentException('Modo de período inválido.');
        }
        if ($month < 1 || $month > 12 || $year < 2000 || $year > 2100) {
            throw new InvalidArgumentException('Período inválido.');
        }
    }

    public static function month(int $year, int $month): self
    {
        return new self(self::MONTH, $year, $month);
    }

    public static function quarter(int $year, int $quarter): self
    {
        return new self(self::QUARTER, $year, $quarter * 3);
    }

    public static function yearToDate(int $year, int $month): self
    {
        return new self(self::YEAR_TO_DATE, $year, $month);
    }

    public static function monthName(int $month): string
    {
        return self::MONTH_NAMES[$month];
    }

    public function quarterNumber(): int
    {
        return intdiv($this->month - 1, 3) + 1;
    }

    /** @return list<int> */
    public function months(): array
    {
        return match ($this->mode) {
            self::MONTH => [$this->month],
            self::QUARTER => range($this->quarterNumber() * 3 - 2, $this->quarterNumber() * 3),
            self::YEAR_TO_DATE => range(1, $this->month),
        };
    }

    public function firstMonth(): int
    {
        return $this->months()[0];
    }

    public function lastMonth(): int
    {
        $months = $this->months();

        return $months[count($months) - 1];
    }

    public function contains(int $year, int $month): bool
    {
        return $year === $this->year && in_array($month, $this->months(), true);
    }

    public function startDate(): CarbonImmutable
    {
        return CarbonImmutable::create($this->year, $this->firstMonth(), 1, 0, 0, 0, 'America/Sao_Paulo');
    }

    public function endDate(): CarbonImmutable
    {
        return CarbonImmutable::create($this->year, $this->lastMonth(), 1, 0, 0, 0, 'America/Sao_Paulo')->endOfMonth();
    }

    /** «01/01/2026 a 31/03/2026». */
    public function rangeLabel(): string
    {
        return $this->startDate()->format('d/m/Y').' a '.$this->endDate()->format('d/m/Y');
    }

    /** «Março de 2026», «1º trimestre de 2026» ou «Acumulado de janeiro a março de 2026». */
    public function title(): string
    {
        return match ($this->mode) {
            self::MONTH => ucfirst(self::monthName($this->month)).' de '.$this->year,
            self::QUARTER => $this->quarterNumber().'º trimestre de '.$this->year,
            self::YEAR_TO_DATE => $this->month === 1
                ? 'Acumulado de janeiro de '.$this->year
                : 'Acumulado de janeiro a '.self::monthName($this->month).' de '.$this->year,
        };
    }

    /** Mês anterior (dezembro do ano anterior quando o mês é janeiro). Só no modo mês. */
    public function previousMonth(): self
    {
        return $this->month === 1 ? self::month($this->year - 1, 12) : self::month($this->year, $this->month - 1);
    }

    public function samePeriodPreviousYear(): self
    {
        return new self($this->mode, $this->year - 1, $this->month);
    }

    /** Base da análise horizontal: mês anterior no modo mês; mesmo período do ano anterior nos demais. */
    public function horizontalBase(): self
    {
        return $this->mode === self::MONTH ? $this->previousMonth() : $this->samePeriodPreviousYear();
    }

    /** Anos que o período e as suas bases de comparação alcançam. @return list<int> */
    public function yearsWithComparisons(): array
    {
        return array_values(array_unique([$this->year, $this->year - 1]));
    }

    /** Trecho seguro para nome de arquivo: «2026-01-a-2026-03». */
    public function fileSlug(): string
    {
        return sprintf('%04d-%02d-a-%04d-%02d', $this->year, $this->firstMonth(), $this->year, $this->lastMonth());
    }

    /** @return array{mode: string, year: int, month: int} */
    public function toArray(): array
    {
        return ['mode' => $this->mode, 'year' => $this->year, 'month' => $this->month];
    }
}
