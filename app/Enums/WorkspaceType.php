<?php

namespace App\Enums;

enum WorkspaceType: string
{
    case Talents = 'talents';
    case Company = 'company';
    // Revisão externa: fluxo removido em 04/12/2026. Os vínculos ficam no banco, sem dar acesso.
    case ExternalReview = 'external_review';

    public function label(): string
    {
        return match ($this) {
            self::Talents => 'Equipe Talents',
            self::Company => 'Empresa',
            self::ExternalReview => 'Revisão externa',
        };
    }
}
