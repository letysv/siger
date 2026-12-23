<?php

use App\Http\Controllers\DocumentoExpedienteController;
use App\Livewire\Auditoria\BitacoraAuditoria;
use App\Livewire\Catalogos\GestionCatalogos;
use App\Livewire\Expedientes\DetalleExpediente;
use App\Livewire\Expedientes\ListadoExpedientes;
use App\Livewire\Expedientes\RegistrarExpediente;
use App\Livewire\Materiales\GestionSolicitudesMateriales;
use App\Livewire\Notificaciones\BandejaNotificaciones;
use App\Livewire\Partidas\ListadoPartidas;
use App\Livewire\Usuarios\GestionUsuarios;
use App\Models\Area;
use App\Models\Partida;
use App\Models\RegistroBitacora;
use App\Models\Servicio;
use App\Models\SolicitudMaterial;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return Auth::check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
});

Route::middleware([
    'auth:sanctum',
    config('jetstream.auth_session'),
    'verified',
])->group(function () {
    Route::get('/dashboard', function () {
        return view('dashboard');
    })->name('dashboard');

    Route::get('/catalogos', GestionCatalogos::class)
        ->name('catalogos.index')
        ->can('viewAny', Area::class);

    Route::get('/usuarios', GestionUsuarios::class)
        ->name('usuarios.index')
        ->can('viewAny', User::class);

    Route::get('/expedientes', ListadoExpedientes::class)
        ->name('expedientes.index')
        ->can('viewAny', Servicio::class);

    Route::get('/expedientes/registrar', RegistrarExpediente::class)
        ->name('expedientes.create')
        ->can('create', Servicio::class);

    Route::get('/expedientes/{servicio}', DetalleExpediente::class)
        ->name('expedientes.show')
        ->can('view', 'servicio');

    Route::get('/expedientes/archivos/{archivo}/ver', [DocumentoExpedienteController::class, 'verArchivo'])
        ->name('expedientes.archivos.ver');

    Route::get('/expedientes/archivos/{archivo}/descargar', [DocumentoExpedienteController::class, 'descargarArchivo'])
        ->name('expedientes.archivos.descargar');

    Route::get('/expedientes/acuses/{acuse}/ver', [DocumentoExpedienteController::class, 'verAcuse'])
        ->name('expedientes.acuses.ver');

    Route::get('/expedientes/acuses/{acuse}/descargar', [DocumentoExpedienteController::class, 'descargarAcuse'])
        ->name('expedientes.acuses.descargar');

    Route::get('/partidas', ListadoPartidas::class)
        ->name('partidas.index')
        ->can('viewAny', Partida::class);

    Route::get('/partidas/conclusiones/{registro}/conformidad/ver', [DocumentoExpedienteController::class, 'verConformidad'])
        ->name('partidas.conformidad.ver');

    Route::get('/partidas/conclusiones/{registro}/conformidad/descargar', [DocumentoExpedienteController::class, 'descargarConformidad'])
        ->name('partidas.conformidad.descargar');

    Route::get('/partidas/conclusiones/{registro}/evidencias/{indice}/ver', [DocumentoExpedienteController::class, 'verEvidencia'])
        ->whereNumber('indice')
        ->name('partidas.evidencias.ver');

    Route::get('/partidas/conclusiones/{registro}/evidencias/{indice}/descargar', [DocumentoExpedienteController::class, 'descargarEvidencia'])
        ->whereNumber('indice')
        ->name('partidas.evidencias.descargar');

    Route::get('/solicitudes-materiales', GestionSolicitudesMateriales::class)
        ->name('solicitudes-materiales.index')
        ->can('viewAny', SolicitudMaterial::class);

    Route::get('/auditoria', BitacoraAuditoria::class)
        ->name('auditoria.index')
        ->can('viewAny', RegistroBitacora::class);

    Route::get('/notificaciones', BandejaNotificaciones::class)
        ->name('notificaciones.index');
});
