<?php

declare(strict_types=1);

namespace App\Support\Mail;

use App\Tenancy\TenantBrand;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Lang;

/**
 * E-mail de «Esqueci minha senha» no layout único. Herda do framework o link, o assunto e os textos; só troca o
 * template. A notificação enviada continua sendo a ResetPassword (registrada por `ResetPassword::toMailUsing`).
 */
final class PasswordResetMessage extends ResetPassword
{
    public function message(object $notifiable): MailMessage
    {
        // Saudação e assinatura são as que o template padrão do Laravel escrevia, assinadas com a marca do inquilino.
        return $this->buildMailMessage($this->resetUrl($notifiable))
            ->greeting(Lang::get('Hello!'))
            ->salutation(Lang::get('Regards,')."\n".TenantBrand::name())
            ->view(['mail.notification', 'mail.notification-text']);
    }
}
