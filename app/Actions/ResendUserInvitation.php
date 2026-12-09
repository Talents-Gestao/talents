<?php

namespace App\Actions;

use App\Mail\CompanyAdminInvitationMail;
use App\Mail\UserInvitationMail;
use App\Models\Company;
use App\Models\User;
use App\Support\InvitationPassword;
use Illuminate\Support\Facades\Mail;

class ResendUserInvitation
{
    public function execute(User $user, ?Company $company = null): void
    {
        $token = InvitationPassword::createToken($user);
        $resetUrl = InvitationPassword::setPasswordUrl($user, $token);

        if ($user->isCompanyAdmin() && $company !== null) {
            Mail::to($user->email)->send(new CompanyAdminInvitationMail($user, $company, $resetUrl));
        } else {
            Mail::to($user->email)->send(new UserInvitationMail($user, $company, $resetUrl));
        }

        // Envio síncrono (os mailables não vão para a fila): só marca se o servidor de e-mail aceitou.
        $user->forceFill(['invitation_sent_at' => now()])->save();
    }

    /** Limite anti-abuso: no máximo 1 envio por minuto por usuário. */
    public static function sentRecently(User $user): bool
    {
        return $user->invitation_sent_at !== null && $user->invitation_sent_at->gt(now()->subMinute());
    }
}
