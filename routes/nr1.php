<?php

use App\Http\Controllers\Nr1\LegacyUrlRedirectController;
use App\Http\Controllers\Nr1\ShellController;
use App\Support\Nr1Shell\Nr1Shell;
use App\Support\Nr1Shell\Nr1ShellPreview;
use Illuminate\Support\Facades\Route;

// Shell NR-1: navegação própria, única interface do NR-1.
Route::middleware(['web'])->prefix('nr1')->name('nr1.')->group(function () {
    // Colaborador: link da campanha, sem login.
    Route::get('jornada/{token}/{section?}', [ShellController::class, 'jornada'])
        ->whereIn('section', ['campanha', 'minha-jornada'])
        ->middleware('throttle:public-token-page')
        ->name('jornada');

    Route::middleware(['auth', 'verified'])->group(function () {
        Route::get('/', [ShellController::class, 'index'])->name('index');
        // Talents: escolha de empresa quando não há uma em foco (só nome e quantidade de campanhas).
        Route::get('empresas', [ShellController::class, 'companies'])->name('empresas');
        // «Criar nova pesquisa»: empresas elegíveis para uma campanha nova (JSON; mesma permissão da criação).
        Route::get('empresas/campanha-nova', [ShellController::class, 'campaignCompanies'])->name('campaign-companies');
        // A seção «Documentos» foi incorporada ao «Parecer»: a URL antiga só redireciona (mantém empresa/campanha).
        Route::get('documentos', [LegacyUrlRedirectController::class, 'shellDocuments'])->name('documentos');
        // A URL antiga leva a «Soluções Talents» na Visão geral (Talents, #solucoes-talents) ou aos serviços do Plano de ação (#servicos-contrataveis).
        Route::get('solucoes', [LegacyUrlRedirectController::class, 'shellSolutions'])->name('solucoes');
        // «Ver como o cliente» (só Talents): a seção montada como para o gestor da empresa. Somente leitura (GET, JSON).
        Route::get('previa-cliente/{section}', [ShellController::class, 'preview'])
            ->whereIn('section', Nr1ShellPreview::sections())
            ->name('preview');
        // Clientes de outro inquilino (a Talents vendo a PASSEG): o que o inquilino dono já publicou, somente leitura.
        Route::get('clientes-externos/{empresa}', [ShellController::class, 'foreign'])
            ->whereNumber('empresa')
            ->name('foreign.show');
        Route::get('clientes-externos/{empresa}/{section}', [ShellController::class, 'foreignSection'])
            ->whereNumber('empresa')
            ->whereIn('section', Nr1ShellPreview::sections())
            ->name('foreign.section');

        foreach (array_keys(Nr1Shell::SECTIONS) as $section) {
            if ($section === 'minha-jornada') {
                continue; // só pelo link do colaborador
            }

            Route::get($section, [ShellController::class, 'show'])->defaults('section', $section)->name($section);
        }
    });
});

// Compatibilidade: favoritos e e-mails já enviados das telas removidas. Único vestígio delas; só redireciona.
Route::middleware(['web', 'auth', 'verified'])->controller(LegacyUrlRedirectController::class)->group(function () {
    Route::get('admin/companies/{company}/surveys/{survey}/action-plan', 'adminLaudo');
    Route::get('client/surveys/{survey}/results', 'clientResults');
    Route::get('client/surveys/{survey}/painel-psicossocial', 'clientResults');
    Route::get('client/surveys/{survey}/action-plan', 'clientPlan');
    Route::get('client/surveys/{survey}/plano-de-acao', 'clientPlan');
});
