<?php

declare(strict_types=1);

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * E-mail de teste do SMTP (Configurações → E-mail).
 */
class SmtpTestMail extends Mailable
{
    use Queueable, SerializesModels;

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Talents — teste de SMTP');
    }

    public function content(): Content
    {
        return new Content(html: 'mail.smtp-test', text: 'mail.smtp-test-text');
    }
}
