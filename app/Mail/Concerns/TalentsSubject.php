<?php

declare(strict_types=1);

namespace App\Mail\Concerns;

use App\Tenancy\TenantBrand;

/**
 * Assunto com o sufixo do sistema: «— Talents» vira «— {nome do inquilino}». Quando o remetente já se chama assim
 * (nome configurado no painel ou no MAIL_FROM_NAME), o sufixo sai, para não aparecer duplicado.
 */
trait TalentsSubject
{
    protected function talentsSubject(string $subject): string
    {
        $name = TenantBrand::name();
        $subject = (string) preg_replace('/\s+—\s+Talents$/u', ' — '.$name, $subject);
        $fromName = mb_strtolower((string) config('mail.from.name'));

        return str_contains($fromName, mb_strtolower($name))
            ? (string) preg_replace('/\s+—\s+'.preg_quote($name, '/').'$/u', '', $subject)
            : $subject;
    }
}
