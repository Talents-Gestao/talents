<?php

declare(strict_types=1);

namespace App\Http\Controllers\Dev;

use App\Http\Controllers\Controller;
use App\Support\Mail\MailPreviewSamples;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Pré-visualização dos e-mails com dados fictícios, só em ambiente local (a rota nem é registrada fora dele, e o
 * controller recusa por garantia). `/dev/mail-preview` lista; `/dev/mail-preview/{mail}` mostra o HTML; `?formato=texto`
 * mostra a versão texto. Sob o prefixo do inquilino (`/passeg/dev/mail-preview`), sai com a marca dele.
 */
class MailPreviewController extends Controller
{
    public function index(): Response
    {
        abort_unless(app()->environment('local'), 404);

        $items = collect(MailPreviewSamples::all())->map(fn (array $sample, string $key) => sprintf(
            '<li style="margin:6px 0"><a href="%1$s">%2$s</a> · <a href="%1$s?formato=texto">texto</a></li>',
            e(route('dev.mail-preview.show', $key)),
            e($sample['label']),
        ))->implode('');

        return response('<!DOCTYPE html><html lang="pt-BR"><head><meta charset="utf-8"><title>Pré-visualização dos e-mails</title></head>'
            .'<body style="font-family:Arial,sans-serif;max-width:720px;margin:32px auto;padding:0 16px;color:#1f2937">'
            .'<h1 style="font-size:20px">Pré-visualização dos e-mails (dados fictícios)</h1><ul>'.$items.'</ul></body></html>');
    }

    public function show(Request $request, string $mail): Response
    {
        abort_unless(app()->environment('local'), 404);

        $sample = MailPreviewSamples::all()[$mail] ?? abort(404);
        $mailable = ($sample['make'])();

        if ($request->query('formato') === 'texto') {
            return response(MailPreviewSamples::renderText($mailable), 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }

        return response(MailPreviewSamples::renderHtml($mailable));
    }
}
