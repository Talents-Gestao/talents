<?php

declare(strict_types=1);

namespace App\Mail;

use App\Mail\Concerns\TalentsSubject;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Aviso do NR-1 por e-mail (HTML no layout Talents + texto). O título e o corpo são os do aviso do sino; `details`
 * acrescenta a apresentação de cada tipo de aviso, sem dado novo além do que o aviso já tem:
 * - heading: título do corpo (padrão: o título do aviso);
 * - lead: frase de abertura em partes [['text' => ..., 'strong' => bool]] (padrão: o corpo do aviso);
 * - section e rows: bloco de dados [['label' => ..., 'value' => ...]];
 * - action_url e action_label: botão com link direto para a tela (o login volta para ela).
 */
class Nr1NoticeMail extends Mailable
{
    use Queueable, SerializesModels, TalentsSubject;

    /**
     * @param  array{heading?: string, lead?: list<array{text: string, strong?: bool}>, section?: string, rows?: list<array{label: string, value: ?string}>, action_url?: string, action_label?: string}  $details
     */
    public function __construct(
        public string $noticeTitle,
        public string $noticeBody,
        public array $details = [],
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->talentsSubject($this->noticeTitle.' — Talents'));
    }

    public function content(): Content
    {
        return new Content(
            html: 'mail.nr1-notice',
            text: 'mail.nr1-notice-text',
            with: [
                'heading' => $this->details['heading'] ?? $this->noticeTitle,
                'lead' => $this->details['lead'] ?? [['text' => $this->noticeBody]],
                'section' => $this->details['section'] ?? null,
                'rows' => $this->details['rows'] ?? [],
                'actionUrl' => $this->details['action_url'] ?? url('/login'),
                'actionLabel' => $this->details['action_label'] ?? 'Acessar o sistema',
            ],
        );
    }

    /**
     * @return array<int, mixed>
     */
    public function attachments(): array
    {
        return [];
    }
}
