<?php

declare(strict_types=1);

namespace App\Http\Controllers\Perception;

use App\Http\Controllers\Controller;
use App\Support\Perception\PerceptionQuestionnaire;
use App\Support\Perception\PerceptionWelcome;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Respostas do questionário de boas-vindas do empresário (PRD 7.14). */
class WelcomeResponseController extends Controller
{
    public function store(Request $request, PerceptionWelcome $welcome): RedirectResponse
    {
        $user = $request->user();
        abort_unless($welcome->eligible($user), 403);

        if ($welcome->completed($user)) {
            return back();
        }

        $data = $request->validate(
            PerceptionQuestionnaire::rules(PerceptionQuestionnaire::OWNER) + ['video_completed' => ['sometimes', 'boolean']],
            PerceptionQuestionnaire::messages(),
        );

        $response = $welcome->complete($user, $data['answers'], (bool) ($data['video_completed'] ?? false));

        return back()->with('success', $response->company_id !== null
            ? 'Obrigado! O link para convidar a sua equipe já está liberado no painel.'
            : 'Obrigado pelas respostas!');
    }
}
