<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Rótulos das escalas de resposta (1 a 5) do questionário NR-1: os mesmos no formulário público e no questionário em PDF.
 */
final class Nr1ResponseScale
{
    public const FREQUENCY = [
        1 => 'Nunca',
        2 => 'Raramente',
        3 => 'Às vezes',
        4 => 'Frequentemente',
        5 => 'Sempre',
    ];

    public const AGREEMENT = [
        1 => 'Discordo totalmente',
        2 => 'Discordo',
        3 => 'Neutro',
        4 => 'Concordo',
        5 => 'Concordo totalmente',
    ];

    /**
     * @return array<int, string>
     */
    public static function labels(?string $scale): array
    {
        return $scale === 'agreement' ? self::AGREEMENT : self::FREQUENCY;
    }
}
