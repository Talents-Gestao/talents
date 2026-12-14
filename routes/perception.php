<?php

use App\Http\Controllers\Perception\PublicEmployeeController;
use App\Http\Controllers\Perception\PublicOwnerController;
use App\Http\Controllers\Perception\WelcomeResponseController;
use Illuminate\Support\Facades\Route;

// Boas-vindas com vídeo + questionário de percepção (PRD 7.14).

// Fluxo do empresário (modal): respostas de quem está logado; perfil conferido no controller.
Route::middleware(['auth', 'verified'])->post('boas-vindas', [WelcomeResponseController::class, 'store'])->name('welcome.store');

// Jornada do empresário pelo link da empresa, sem login: vídeo → 7 perguntas → pesquisa NR-1 (PRD 7.14).
Route::prefix('boas-vindas')->name('perception.owner.')->group(function () {
    Route::get('{token}', [PublicOwnerController::class, 'show'])->middleware('throttle:public-token-page')->name('show');
    Route::post('{token}', [PublicOwnerController::class, 'store'])->middleware('throttle:public-perception-store')->name('store');
});

// Fluxo do colaborador: página pública pelo link da empresa, sem login. O prefixo da URL define o inquilino.
Route::prefix('colaboradores')->name('perception.employee.')->group(function () {
    Route::get('{token}/obrigado', [PublicEmployeeController::class, 'thanks'])->name('thanks');
    Route::get('{token}', [PublicEmployeeController::class, 'show'])->name('show');
    Route::post('{token}', [PublicEmployeeController::class, 'store'])
        ->middleware('throttle:public-perception-store')
        ->name('store');
});
