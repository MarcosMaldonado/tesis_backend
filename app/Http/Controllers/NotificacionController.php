<?php

namespace App\Http\Controllers;

use App\Models\Notificacion;
use Illuminate\Http\Request;

class NotificacionController extends Controller
{
    public function index(Request $request)
    {
        return ['no_leidas' => Notificacion::where('usuario_id',$request->user()->id_usuario)->where('leida',false)->count(),
            'avisos' => Notificacion::where('usuario_id',$request->user()->id_usuario)->latest('fecha_envio')->paginate(20)];
    }
    public function read(Request $request, Notificacion $notificacion)
    {
        abort_unless($notificacion->usuario_id === $request->user()->id_usuario,403);
        $notificacion->update(['leida' => true]);
        return $notificacion;
    }
}
