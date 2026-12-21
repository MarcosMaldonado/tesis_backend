<?php
namespace App\Services;
use App\Models\BitacoraAuditoria;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
class AuditService
{
    public function record(Request $request,string $accion,string $entidad,?int $id=null,mixed $antes=null,mixed $despues=null): void
    {
        $community = is_array($despues) ? ($despues['comunidad_id'] ?? null) : null;
        if (!$community && is_array($antes)) $community = $antes['comunidad_id'] ?? null;
        if (!$community) $community = match ($entidad) {
            'comunidad'=>$id,
            'usuario'=>DB::table('usuarios')->where('id_usuario',$id)->value('comunidad_id'),
            'invitacion'=>DB::table('invitaciones')->where('id_invitacion',$id)->value('comunidad_id'),
            'incidencia'=>DB::table('incidencias')->where('id_incidencia',$id)->value('comunidad_id'),
            'pago'=>DB::table('pagos')->where('id_pago',$id)->value('comunidad_id'),
            default=>$request->user()?->comunidad_id,
        };
        BitacoraAuditoria::create(['usuario_id'=>$request->user()?->id_usuario,'comunidad_id'=>$community,'accion'=>$accion,'entidad'=>$entidad,
            'entidad_id'=>$id,'datos_anteriores'=>$this->clean($antes),'datos_nuevos'=>$this->clean($despues),
            'ip'=>$request->ip(),'user_agent'=>substr((string)$request->userAgent(),0,255)]);
    }
    private function clean(mixed $value): mixed
    {
        if (!is_array($value)) return $value;
        foreach ($value as $key => &$entry) {
            if (preg_match('/password|token|secret|api_key|codigo|contenido|remember|bancari|numero_cuenta|credencial/i',(string) $key)) $entry = '[omitido]';
            else $entry = $this->clean($entry);
        }
        return $value;
    }
}
