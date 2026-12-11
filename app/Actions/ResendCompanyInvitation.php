<?php

namespace App\Actions;

use App\Exceptions\InvitationNotSentException;
use App\Mail\CompanyAdminInvitationMail;
use App\Models\Company;
use App\Support\InvitationPassword;
use Illuminate\Support\Facades\Mail;

class ResendCompanyInvitation
{
    /**
     * @throws InvitationNotSentException motivo conhecido, com mensagem para a tela
     * @throws \Throwable falha de envio (o link criado é apagado antes de a exceção subir)
     */
    public function execute(Company $company): void
    {
        $admin = $company->registrationAdmin();

        if ($admin === null) {
            throw new InvitationNotSentException('Não foi encontrado um administrador para esta empresa.');
        }

        // Em produção, driver efetivo log/array não entrega nada (nem o SMTP próprio, nem o da Talents, nem o .env):
        // não gera token nem finge sucesso.
        if (app()->environment('production') && in_array(config('mail.default'), ['log', 'array'], true)) {
            throw new InvitationNotSentException('O envio de e-mail não está configurado neste ambiente (SMTP).');
        }

        $token = InvitationPassword::createToken($admin);
        $resetUrl = InvitationPassword::setPasswordUrl($admin, $token);

        try {
            Mail::to($admin->email)->send(new CompanyAdminInvitationMail($admin, $company, $resetUrl));
        } catch (\Throwable $e) {
            // O link novo não saiu: não fica valendo.
            InvitationPassword::deleteToken($admin);

            throw $e;
        }
    }
}
