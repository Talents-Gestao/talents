<?php

namespace App\Http\Controllers\Auth;

use App\Enums\WorkspaceType;
use App\Http\Controllers\Controller;
use App\Models\UserWorkspace;
use App\Support\WorkspaceManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class WorkspaceSelectionController extends Controller
{
    public function __construct(
        private WorkspaceManager $workspaceManager,
    ) {}

    public function show(Request $request): Response|RedirectResponse
    {
        $user = $request->user();
        abort_unless($user, 403);

        $workspaces = $this->workspaceManager->activeWorkspacesFor($user);

        if ($workspaces->isEmpty()) {
            return redirect()->route('login')->withErrors([
                'email' => 'Esta conta não possui nenhum ambiente de acesso ativo.',
            ]);
        }

        if ($workspaces->count() === 1) {
            $workspace = $workspaces->first();
            $this->workspaceManager->selectWorkspace($user, $workspace, $request);

            return $this->workspaceManager->redirectForWorkspace($user, $workspace);
        }

        return Inertia::render('Auth/SelectWorkspace', [
            'workspaces' => $workspaces->map(fn (UserWorkspace $w) => $w->toFrontendArray())->values(),
        ]);
    }

    public function store(Request $request): RedirectResponse|SymfonyResponse
    {
        $user = $request->user();
        abort_unless($user, 403);

        $validated = $request->validate([
            'workspace_id' => ['required', 'integer'],
        ]);

        $workspace = $user->workspaces()
            ->where('id', $validated['workspace_id'])
            ->where('is_active', true)
            // Revisão externa (removida em 04/12/2026): o vínculo fica no banco, mas não é escolhido.
            ->where('workspace_type', '!=', WorkspaceType::ExternalReview)
            ->with('company:id,name')
            ->first();

        if (! $workspace) {
            throw ValidationException::withMessages([
                'workspace_id' => 'Ambiente de acesso inválido.',
            ]);
        }

        $this->workspaceManager->selectWorkspace($user, $workspace, $request);

        $redirect = $this->workspaceManager->redirectForWorkspace($user, $workspace);

        // Recarrega o frontend por completo (layout, permissões, menus).
        return Inertia::location($redirect->getTargetUrl());
    }
}
