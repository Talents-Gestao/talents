<?php

declare(strict_types=1);

namespace App\Support\Mail;

use App\Tenancy\TenantBrand;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Lang;

/**
 * E-mail de verificação de endereço no layout único: assunto e textos do framework, só o template muda
 * (registrado por `VerifyEmail::toMailUsing`).
 */
final class VerifyEmailMessage extends VerifyEmail
{
    public function message(string $url): MailMessage
    {
        return $this->buildMailMessage($url)
            ->greeting(Lang::get('Hello!'))
            ->salutation(Lang::get('Regards,')."\n".TenantBrand::name())
            ->view(['mail.notification', 'mail.notification-text']);
    }
}
