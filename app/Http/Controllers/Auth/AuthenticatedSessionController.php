<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use App\Services\Mfa\MfaService;
use App\Support\CompanyPortal;
use App\Support\WorkspaceManager;
use App\Tenancy\TenantManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AuthenticatedSessionController extends Controller
{
    public function __construct(
        private WorkspaceManager $workspaceManager,
    ) {}

    /**
     * Display the login view.
     */
    public function create(Request $request): Response
    {
        return Inertia::render('Auth/Login', [
            'canResetPassword' => Route::has('password.request'),
            'status' => session('status'),
            'sessionExpired' => $request->boolean('session_expired'),
        ]);
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $this->refuseExternalReviewer($request);

        $request->authenticate();

        $request->session()->regenerate();

        // Cada login começa sem a marca de MFA (o step-up das ações sensíveis pede o código de novo).
        app(MfaService::class)->clearVerified($request);

        $user = $request->user();

        return $this->workspaceManager->redirectAfterLogin($user, $request);
    }

    /**
     * Revisor externo: o fluxo de revisão foi removido em 04/12/2026. Com a senha certa, o login é recusado com mensagem
     * clara ANTES de autenticar: nada é gravado na conta (o logout trocaria o remember_token) e a sessão não muda. Senha
     * errada segue o caminho normal (mensagem genérica), e as duas passam pelo limite de tentativas.
     */
    private function refuseExternalReviewer(LoginRequest $request): void
    {
        $request->ensureIsNotRateLimited();

        $provider = Auth::guard('web')->getProvider();
        $user = $provider->retrieveByCredentials($request->only('email'));

        if (! $user instanceof User || ! $this->workspaceManager->isExternalReviewerOnly($user)) {
            return;
        }

        if (! $provider->validateCredentials($user, ['password' => (string) $request->input('password')])) {
            return;
        }

        RateLimiter::hit($request->throttleKey());

        throw ValidationException::withMessages(['email' => WorkspaceManager::EXTERNAL_REVIEW_UNAVAILABLE]);
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $portalSlug = $request->session()->get(CompanyPortal::SESSION_KEY);

        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        if (is_string($portalSlug) && $portalSlug !== '') {
            return redirect()->route('portal.login', ['slug' => $portalSlug]);
        }

        // Inquilino com prefixo (/passeg): direto ao login dele (route() já leva o prefixo); a Talents segue na raiz.
        if (! app(TenantManager::class)->current()->isDefault) {
            return redirect()->route('login');
        }

        return redirect('/');
    }
}
