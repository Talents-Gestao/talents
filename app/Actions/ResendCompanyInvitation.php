<?php

namespace App\Actions;

use App\Mail\CompanyAdminInvitationMail;
use App\Models\Company;
use App\Support\InvitationPassword;
use Illuminate\Support\Facades\Mail;
use RuntimeException;

class ResendCompanyInvitation
{
    public function execute(Company $company): void
    {
        $admin = $company->registrationAdmin();

        if ($admin === null) {
            throw new RuntimeException('Não foi encontrado um administrador para esta empresa.');
        }

        // Em produção, driver log/array não entrega nada: não gera token nem finge sucesso (o inquilino sem SMTP próprio cai no MAIL_* do .env).
        if (app()->environment('production') && in_array(config('mail.default'), ['log', 'array'], true)) {
            throw new RuntimeException('O envio de e-mail não está configurado neste ambiente (SMTP). Avise o suporte.');
        }

        $token = InvitationPassword::createToken($admin);
        $resetUrl = InvitationPassword::setPasswordUrl($admin, $token);

        Mail::to($admin->email)->send(new CompanyAdminInvitationMail($admin, $company, $resetUrl));
    }
}
