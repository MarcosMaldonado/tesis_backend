<?php
use App\Http\Controllers\{AuthController,ComunidadController,DashboardController,IncidenciaController,PagoController,PlanController,ProveedorController,ReporteController};
use Illuminate\Support\Facades\Route;
Route::prefix('auth')->group(function(){Route::post('login',[AuthController::class,'login'])->middleware('throttle:10,1');Route::post('register',[AuthController::class,'register'])->middleware('throttle:5,1');});
Route::post('webhooks/adamspay',[PagoController::class,'webhook'])->middleware('throttle:60,1');
Route::middleware('auth:sanctum')->group(function(){
 Route::get('auth/me',[AuthController::class,'me']);Route::post('auth/logout',[AuthController::class,'logout']);Route::get('dashboard',DashboardController::class);
 Route::apiResource('incidencias',IncidenciaController::class)->only(['index','show','store']);Route::patch('incidencias/{incidencia}/estado',[IncidenciaController::class,'updateStatus'])->middleware('role:administrador,proveedor,superadministrador');Route::patch('incidencias/{incidencia}/asignar',[IncidenciaController::class,'assign'])->middleware('role:administrador,superadministrador');
 Route::apiResource('comunidades',ComunidadController::class)->parameters(['comunidades'=>'comunidad'])->middleware('role:administrador,superadministrador');Route::apiResource('proveedores',ProveedorController::class)->parameters(['proveedores'=>'proveedor'])->middleware('role:administrador,superadministrador');
 Route::apiResource('planes',PlanController::class)->parameters(['planes'=>'plan'])->middleware('role:superadministrador');
 Route::get('pagos',[PagoController::class,'index']);Route::post('pagos',[PagoController::class,'store'])->middleware('role:vecino,administrador,superadministrador');Route::post('pagos/{pago}/confirmar-demo',[PagoController::class,'mockConfirm']);Route::get('reportes/mensual',[ReporteController::class,'mensual'])->middleware('role:administrador,superadministrador');
});
