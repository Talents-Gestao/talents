<?php

namespace App\Mail;

use App\Models\Company;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Aviso a quem já tem senha de que passou a administrar mais uma empresa: só o link do login, sem convite. */
class CompanyAdminAddedMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public User $user,
        public Company $company,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Você foi adicionado como administrador da empresa '.$this->company->name,
        );
    }

    public function content(): Content
    {
        return new Content(
            html: 'mail.company-admin-added',
            text: 'mail.company-admin-added-text',
        );
    }
}
