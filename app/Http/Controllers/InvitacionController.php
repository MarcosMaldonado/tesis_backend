<?php

namespace App\Http\Controllers;

use App\Models\Invitacion;
use App\Services\{AccessScope, AuditService, EmailService};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class InvitacionController extends Controller
{
    public function preview(Request $request)
    {
        $data = $request->validate(['codigo' => 'required|string|max:128']);
        $invitation = Invitacion::where('codigo_hash', hash('sha256', trim($data['codigo'])))->first();
        abort_unless($invitation && $invitation->disponible(), 422, 'La invitación no es válida, venció o ya fue utilizada.');
        return ['comunidad' => $invitation->comunidad->nombre, 'departamento' => $invitation->departamento,
            'email' => $invitation->email, 'vence_en' => $invitation->vence_en];
    }

    public function index(Request $request)
    {
        $query = Invitacion::with('comunidad:id_comunidad,nombre')->with('envios:id,invitacion_id,estado,enviado_en');
        if (!AccessScope::isSuper($request->user())) $query->where('comunidad_id', $request->user()->comunidad_id);
        return $query->latest()->paginate(20);
    }

    public function store(Request $request, AuditService $audit, EmailService $emails)
    {
        $data = $request->validate([
            'email' => 'required_if:entrega,correo|nullable|email|max:255', 'departamento' => 'nullable|string|max:80',
            'comunidad_id' => 'nullable|integer', 'dias' => 'nullable|integer|min:1|max:30',
            'entrega' => 'sometimes|required|in:codigo,enlace,correo',
        ]);
        $community = AccessScope::community($request->user(), $data['comunidad_id'] ?? $request->user()->comunidad_id, true);
        return DB::transaction(function () use ($request, $data, $community, $audit, $emails) {
            \App\Models\Comunidad::whereKey($community->id_comunidad)->lockForUpdate()->firstOrFail();
            \App\Services\SubscriptionService::assertCanCreate($community->id_comunidad);
            $code = Str::random(40);
            $invitation = Invitacion::create([
                'creador_id' => $request->user()->id_usuario, 'comunidad_id' => $community->id_comunidad,
                'email' => empty($data['email']) ? null : mb_strtolower($data['email']),
                'departamento' => $data['departamento'] ?? null, 'codigo_hash' => hash('sha256',$code),
                'vence_en' => now()->addDays($data['dias'] ?? config('access.invitation_days',7)),
            ]);
            // Fragment avoids including the invitation code in access logs and referrers.
            $url = rtrim(config('app.frontend_url'), '/').'/registro#codigo='.$code;
            $delivery = $data['entrega'] ?? ($invitation->email ? 'correo' : 'enlace');
            if ($delivery === 'correo') {
                $emails->queue($invitation->email, 'Invitación a '.$community->nombre, [
                    'titulo' => 'Te invitaron a tu comunidad',
                    'mensaje' => 'Creá tu cuenta de vecino en '.$community->nombre
                        .($invitation->departamento ? ', departamento '.$invitation->departamento : '')
                        .'. Esta invitación es personal, de un solo uso y vence el '.$invitation->vence_en->format('d/m/Y H:i').' UTC.',
                    'url' => $url, 'accion' => 'Crear mi cuenta',
                ], $invitation->id_invitacion);
            }
            $audit->record($request,'crear','invitacion',$invitation->id_invitacion,null,[
                'comunidad_id' => $community->id_comunidad, 'departamento' => $invitation->departamento,
            ]);
            return response()->json(['invitacion' => $invitation, 'codigo' => $code, 'url' => $url,
                'entrega' => $delivery,
                'correo' => $delivery === 'correo' ? 'encolado' : 'sin_envio'],201);
        });
    }

    public function revoke(Request $request, Invitacion $invitacion, AuditService $audit)
    {
        AccessScope::community($request->user(), $invitacion->comunidad_id, true);
        DB::transaction(function () use ($request, $invitacion, $audit) {
            $locked = Invitacion::whereKey($invitacion->id_invitacion)->lockForUpdate()->firstOrFail();
            abort_if($locked->usada_en,422,'Una invitación utilizada no puede revocarse.');
            $locked->update(['revocada_en' => now()]);
            $audit->record($request,'revocar','invitacion',$locked->id_invitacion);
        });
        return response()->noContent();
    }

    public function destroy(Request $request, Invitacion $invitacion, AuditService $audit)
    {
        AccessScope::community($request->user(), $invitacion->comunidad_id, true);
        DB::transaction(function () use ($request, $invitacion, $audit) {
            $locked = Invitacion::whereKey($invitacion->id_invitacion)->lockForUpdate()->firstOrFail();
            // Archive, rather than destroy the registration and mail audit trail.
            $locked->delete();
            $audit->record($request,'eliminar','invitacion',$locked->id_invitacion);
        });
        return response()->noContent();
    }
}
