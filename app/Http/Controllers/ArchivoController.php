<?php

namespace App\Http\Controllers;

use App\Models\{Archivo, Incidencia};
use App\Services\AccessScope;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class ArchivoController extends Controller
{
    public function download(Request $request, Archivo $archivo)
    {
        $incident = Incidencia::findOrFail($archivo->incidencia_id);
        AccessScope::incident($request->user(),$incident);
        return Storage::disk($archivo->disco ?? config('filesystems.default'))->download($archivo->ruta,$archivo->nombre_archivo,[
            'Content-Type' => $archivo->tipo_archivo, 'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
