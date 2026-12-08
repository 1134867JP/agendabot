<?php

use App\Http\Controllers\PaginaPublicaController;
use App\Support\SlugsReservados;
use Illuminate\Support\Facades\Route;

/*
| Página pública de agendamento: /{slug}. Este arquivo é carregado por ÚLTIMO
| (bootstrap/app.php), depois de todas as outras rotas, para que /{slug} nunca
| engula um caminho do sistema. Slugs reservados ficam em App\Support\SlugsReservados.
*/

Route::middleware('web')
    ->prefix('{slug}')
    ->where(['slug' => SlugsReservados::padraoRota(), 'token' => '[A-Za-z0-9]{40}'])
    ->name('publico.')
    ->group(function (): void {
        Route::get('/', [PaginaPublicaController::class, 'show'])
            ->middleware('throttle:pagina-publica-leitura')
            ->name('show');
        Route::get('disponibilidade', [PaginaPublicaController::class, 'disponibilidade'])
            ->middleware('throttle:pagina-publica-leitura')
            ->name('disponibilidade');
        Route::post('agendar', [PaginaPublicaController::class, 'agendar'])
            ->middleware('throttle:pagina-publica-escrita')
            ->name('agendar');

        Route::get('reserva/{token}', [PaginaPublicaController::class, 'reserva'])
            ->middleware('throttle:pagina-publica-leitura')
            ->name('reserva');
        Route::get('reserva/{token}/agenda.ics', [PaginaPublicaController::class, 'calendario'])
            ->middleware('throttle:pagina-publica-leitura')
            ->name('reserva.calendario');
        Route::get('reserva/{token}/disponibilidade', [PaginaPublicaController::class, 'diasRemarcar'])
            ->middleware('throttle:pagina-publica-leitura')
            ->name('reserva.disponibilidade');
        Route::post('reserva/{token}/cancelar', [PaginaPublicaController::class, 'cancelar'])
            ->middleware('throttle:pagina-publica-escrita')
            ->name('reserva.cancelar');
        Route::post('reserva/{token}/remarcar', [PaginaPublicaController::class, 'remarcar'])
            ->middleware('throttle:pagina-publica-escrita')
            ->name('reserva.remarcar');
    });
