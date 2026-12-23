<?php

use App\Http\Controllers\{ArchivoController, AuthController, ComunidadController, DashboardController,
    IncidenciaController, InvitacionController, NotificacionController, PagoController, PlanController,
    ProveedorController, ReporteController, UsuarioController};
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuditoriaController;
use App\Http\Controllers\AccountRecoveryController;
use App\Http\Controllers\ManualPaymentController;
use App\Http\Controllers\{SuscripcionController,UnidadComunidadController};
use App\Http\Controllers\SaasPaymentController;

Route::post('auth/login',[AuthController::class,'login'])->middleware('throttle:10,1');
Route::post('auth/register',[AuthController::class,'register'])->middleware('throttle:5,1');
Route::post('auth/forgot-password',[AccountRecoveryController::class,'forgot'])->middleware('throttle:5,1');
Route::post('auth/reset-password',[AccountRecoveryController::class,'reset'])->middleware('throttle:6,1');
Route::post('auth/verificar-correo/{id}/{hash}',[AccountRecoveryController::class,'verify'])->whereNumber('id')->where('hash','[a-f0-9]{40}')
    ->middleware('throttle:10,1')->name('verification.verify');
Route::post('invitaciones/validar',[InvitacionController::class,'preview'])->middleware('throttle:20,1');
Route::post('webhooks/adamspay',[PagoController::class,'webhook'])->middleware('throttle:60,1');
Route::post('webhooks/adamspay/saas-pruebas',[SaasPaymentController::class,'webhook'])->middleware('throttle:60,1');
Route::post('auth/logout',[AuthController::class,'logout'])->middleware('auth:sanctum');

Route::middleware(['auth:sanctum','active'])->group(function () {
    Route::get('auth/me',[AuthController::class,'me'])->name('auth.me');
    Route::post('auth/verification-notification',[AccountRecoveryController::class,'resendVerification'])->middleware('throttle:3,1');
    Route::post('auth/cambiar-password',[AuthController::class,'changePassword'])->middleware('throttle:6,1')->name('auth.change-password');
    Route::get('dashboard',DashboardController::class);
    Route::apiResource('incidencias',IncidenciaController::class)->only(['index','show','store']);
    Route::post('incidencias/{incidencia}/fotos',[IncidenciaController::class,'addPhotos']);
    Route::patch('incidencias/{incidencia}/estado',[IncidenciaController::class,'updateStatus'])->middleware('role:administrador,proveedor,superadministrador');
    Route::patch('incidencias/{incidencia}/asignar',[IncidenciaController::class,'assign'])->middleware('role:administrador,superadministrador');
    Route::get('archivos/{archivo}/descargar',[ArchivoController::class,'download']);
    Route::get('notificaciones',[NotificacionController::class,'index']);
    Route::patch('notificaciones/{notificacion}/leer',[NotificacionController::class,'read']);
    Route::middleware('role:administrador,superadministrador')->group(function () {
        Route::apiResource('comunidades',ComunidadController::class)->parameters(['comunidades'=>'comunidad']);
        Route::get('proveedores/{proveedor}',[ProveedorController::class,'show'])->withTrashed();
        Route::patch('proveedores/{proveedor}/restaurar',[ProveedorController::class,'restore'])->withTrashed();
        Route::apiResource('proveedores',ProveedorController::class)->except('show')->parameters(['proveedores'=>'proveedor']);
        Route::patch('usuarios/{usuario}/restaurar',[UsuarioController::class,'restore'])->withTrashed();
        Route::apiResource('usuarios',UsuarioController::class)->only(['index','store','update','destroy'])->parameters(['usuarios'=>'usuario']);
        Route::apiResource('invitaciones',InvitacionController::class)->only(['index','store','destroy'])->parameters(['invitaciones'=>'invitacion']);
        Route::patch('invitaciones/{invitacion}/revocar',[InvitacionController::class,'revoke']);
        Route::get('reportes/mensual',[ReporteController::class,'mensual'])->middleware('throttle:10,1');
        Route::get('reportes/resumen',[ReporteController::class,'resumen']);
        Route::get('auditoria',[AuditoriaController::class,'index']);
    });
    Route::middleware('role:administrador,superadministrador')->group(function () {
        Route::get('planes',[PlanController::class,'index']);
        Route::get('suscripciones',[SuscripcionController::class,'index'])->middleware('role:superadministrador');
        Route::get('comunidades/{comunidad}/suscripcion',[SuscripcionController::class,'show']);
        Route::post('comunidades/{comunidad}/suscripcion',[SuscripcionController::class,'update']);
        Route::get('comunidades/{comunidad}/suscripcion/historial',[SuscripcionController::class,'history']);
        Route::get('comunidades/{comunidad}/suscripcion/cobros',[SaasPaymentController::class,'index']);
        Route::post('comunidades/{comunidad}/suscripcion/checkout',[SaasPaymentController::class,'create'])->middleware('throttle:6,1');
        Route::get('saas/cobros/{orden}',[SaasPaymentController::class,'show'])->whereUuid('orden');
        Route::post('saas/cobros/{orden}/consultar',[SaasPaymentController::class,'refresh'])->whereUuid('orden')->middleware('throttle:6,1');
        Route::post('saas/cobros/{orden}/descartar-no-creada',[SaasPaymentController::class,'discardAbsent'])->whereUuid('orden')->middleware('throttle:6,1');
        Route::get('comunidades/{comunidad}/unidades',[UnidadComunidadController::class,'index']);
        Route::post('comunidades/{comunidad}/unidades',[UnidadComunidadController::class,'store']);
        Route::patch('comunidades/{comunidad}/unidades/{unidad}',[UnidadComunidadController::class,'update']);
    });
    Route::get('pagos',[PagoController::class,'index']);
    Route::get('presupuestos',[ManualPaymentController::class,'index'])->middleware('role:administrador,superadministrador,proveedor');
    Route::post('presupuestos',[ManualPaymentController::class,'store'])->middleware('role:administrador,superadministrador');
    Route::patch('presupuestos/{pago}/responsable',[ManualPaymentController::class,'assignPayer'])->middleware('role:administrador,superadministrador');
    Route::get('mensualidades',[ManualPaymentController::class,'index'])->middleware('role:administrador,superadministrador,vecino')->name('monthly.index');
    Route::post('mensualidades',[ManualPaymentController::class,'store'])->middleware('role:administrador,superadministrador')->name('monthly.store');
    Route::get('cobros/vecinos',[ManualPaymentController::class,'residents'])->middleware('role:administrador,superadministrador');
    Route::get('pagos/{pago}/detalle',[ManualPaymentController::class,'show']);
    Route::post('pagos/{pago}/registrar',[ManualPaymentController::class,'register'])->middleware('role:administrador,superadministrador,vecino');
    Route::patch('pagos/{pago}/verificar-historico',[ManualPaymentController::class,'verifyLegacy'])->middleware('role:administrador,superadministrador');
    Route::get('comprobantes/{comprobante}/imagen',[ManualPaymentController::class,'download']);
    Route::patch('comprobantes/{comprobante}/revisar',[ManualPaymentController::class,'review'])->middleware('role:administrador,superadministrador');
    Route::get('pagos/demo/{deuda}',[PagoController::class,'demoDetails']);
    Route::post('pagos',[PagoController::class,'store'])->middleware('role:administrador,superadministrador');
    Route::post('pagos/{pago}/confirmar-demo',[PagoController::class,'mockConfirm']);
});
