<?php

use App\Http\Controllers\Dev\MailPreviewController;
use App\Http\Controllers\LandingInterestController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SitemapController;
use App\Support\Landing\PublicPages;
use App\Support\WorkspaceManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// Landing e leads são só da Talents: no inquilino com prefixo (/passeg) a raiz leva ao login e o resto é 404.
Route::middleware('tenant.landing')->group(function () {

    // Home: página estática (resources/views/landing/home.blade.php), fora do Inertia.
    Route::get('/', fn (Request $request) => PublicPages::home($request))->name('landing.home');

    Route::get('/para-empresas', fn () => PublicPages::render('ParaEmpresas'))->name('landing.empresas');

    Route::get('/para-pessoas', fn () => PublicPages::render('ParaPessoas'))->name('landing.pessoas');

    Route::get('/nossos-clientes', fn () => PublicPages::render('NossosClientes'))->name('landing.clientes');

    Route::get('/sobre', fn () => PublicPages::render('Sobre'))->name('landing.sobre');

    Route::get('/contato', fn () => PublicPages::render('Contato'))->name('landing.contato');

    Route::get('/politica-de-privacidade', fn () => PublicPages::render('PoliticaPrivacidade'))->name('landing.privacidade');

    Route::get('/sitemap.xml', SitemapController::class)->name('landing.sitemap');

    Route::get('/nr-1', fn () => PublicPages::render('Nr1'))->name('landing.nr1');

    Route::get('/diagnostico-comportamental', fn () => PublicPages::render('DiagnosticoComportamental'))->name('landing.diagnostico');

    Route::get('/contratacao-de-talentos', fn () => PublicPages::render('ContratacaoTalentos'))->name('landing.contratacao');

    Route::get('/direcionamento-estrategico', fn () => PublicPages::render('DirecionamentoEstrategico'))->name('landing.direcionamento');

    Route::post('/interesse', [LandingInterestController::class, 'store'])
        ->middleware('throttle:public-landing-interest')
        ->name('landing.interest');

});

Route::get('/dashboard', function () {
    $user = auth()->user();
    if (! $user) {
        return redirect()->route('login');
    }

    $manager = app(WorkspaceManager::class);
    $workspace = $manager->resolveActiveWorkspace($user, request());

    if (! $workspace) {
        return redirect()->route('workspaces.select');
    }

    return $manager->redirectForWorkspace($user, $workspace);
})->middleware(['auth', 'verified'])->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

// Pré-visualização dos e-mails com dados fictícios: só em ambiente local (fora dele a rota nem existe).
if (app()->environment('local')) {
    Route::get('/dev/mail-preview', [MailPreviewController::class, 'index'])->name('dev.mail-preview.index');
    Route::get('/dev/mail-preview/{mail}', [MailPreviewController::class, 'show'])->name('dev.mail-preview.show');
}

require __DIR__.'/auth.php';

// Vitrine do design system: só em local e testing (404 em qualquer outro ambiente, mesmo com rotas em cache).
Route::get('/_vitrine', function () {
    abort_unless(app()->environment(['local', 'testing']), 404);

    return Inertia::render('Dev/Vitrine');
})->name('dev.vitrine');
