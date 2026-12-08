<?php

use App\Http\Controllers\Perception\PublicEmployeeController;
use App\Http\Controllers\Perception\WelcomeResponseController;
use Illuminate\Support\Facades\Route;

// Boas-vindas com vídeo + questionário de percepção (PRD 7.14).

// Fluxo do empresário (modal): respostas de quem está logado; perfil conferido no controller.
Route::middleware(['auth', 'verified'])->post('boas-vindas', [WelcomeResponseController::class, 'store'])->name('welcome.store');

// Fluxo do colaborador: página pública pelo link da empresa, sem login. O prefixo da URL define o inquilino.
Route::prefix('colaboradores')->name('perception.employee.')->group(function () {
    Route::get('{token}/obrigado', [PublicEmployeeController::class, 'thanks'])->name('thanks');
    Route::get('{token}', [PublicEmployeeController::class, 'show'])->name('show');
    Route::post('{token}', [PublicEmployeeController::class, 'store'])
        ->middleware('throttle:public-perception-store')
        ->name('store');
});
