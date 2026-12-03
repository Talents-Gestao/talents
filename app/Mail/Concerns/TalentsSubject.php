<?php

declare(strict_types=1);

namespace App\Mail\Concerns;

/**
 * Assunto sem o «— Talents» duplicado: quando o remetente já se chama Talents (nome configurado no painel ou no
 * MAIL_FROM_NAME), o sufixo sai; com outro remetente, ele fica para identificar o sistema.
 */
trait TalentsSubject
{
    protected function talentsSubject(string $subject): string
    {
        $fromName = mb_strtolower((string) config('mail.from.name'));

        return str_contains($fromName, 'talents')
            ? (string) preg_replace('/\s+—\s+Talents$/u', '', $subject)
            : $subject;
    }
}
