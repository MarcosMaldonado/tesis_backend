<?php

namespace App\Http\Controllers;

use App\Models\Invitacion;
use App\Services\{AccessScope, AuditService, EmailService};
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rule;

class InvitacionController extends Controller
{
    public function preview(Request $request)
    {
        $data = $request->validate(['codigo' => 'required|string|max:128']);
        $invitation = Invitacion::where('codigo_hash', hash('sha256', trim($data['codigo'])))->first();
        abort_unless($invitation && $invitation->disponible(), 422, 'La invitación no es válida, venció o ya fue utilizada.');
        return ['comunidad' => $invitation->comunidad->nombre, 'departamento' => $invitation->departamento,
            'email' => $invitation->email, 'vence_en' => $invitation->vence_en, 'unidad_id'=>$invitation->unidad_id];
    }

    public function index(Request $request)
    {
        $query = Invitacion::with('comunidad:id_comunidad,nombre','unidad')->with('envios:id,invitacion_id,estado,enviado_en');
        if (!AccessScope::isSuper($request->user())) $query->where('comunidad_id', $request->user()->comunidad_id);
        return $query->latest()->paginate(20);
    }

    public function store(Request $request, AuditService $audit, EmailService $emails)
    {
        $data = $request->validate([
            'email' => 'required_if:entrega,correo|nullable|email|max:255', 'departamento' => 'nullable|string|max:80',
            'comunidad_id' => 'nullable|integer', 'dias' => 'nullable|integer|min:1|max:30',
            'unidad_id'=>'nullable|integer|min:1',
            'entrega' => 'sometimes|required|in:codigo,enlace,correo',
            'tipo_codigo'=>'sometimes|required|in:aleatorio,personalizado',
            'codigo_personalizado' => [Rule::requiredIf($request->input('tipo_codigo')==='personalizado'),
                Rule::prohibitedIf($request->input('tipo_codigo')==='aleatorio'),
                'nullable','string','min:12','max:64','regex:/\A[A-Za-z0-9-]+\z/','regex:/[A-Za-z]/','regex:/[0-9]/'],
        ],[
            'codigo_personalizado.required'=>'Escribí el código personalizado que querés usar.',
            'codigo_personalizado.prohibited'=>'Para un código aleatorio no envíes un código personalizado.',
            'codigo_personalizado.min'=>'El código personalizado debe tener al menos 12 caracteres.',
            'codigo_personalizado.max'=>'El código personalizado no puede superar 64 caracteres.',
            'codigo_personalizado.regex'=>'Usá solo letras, números y guiones, incluyendo al menos una letra y un número.',
        ]);
        $community = AccessScope::community($request->user(), $data['comunidad_id'] ?? $request->user()->comunidad_id, true);
        try { return DB::transaction(function () use ($request, $data, $community, $audit, $emails) {
            \App\Models\Comunidad::whereKey($community->id_comunidad)->lockForUpdate()->firstOrFail();
            \App\Services\SubscriptionService::assertCanCreate($community->id_comunidad);
            $membership=\App\Services\UnitMembership::apply([...$data,'comunidad_id'=>$community->id_comunidad]);
            $code = $data['codigo_personalizado'] ?? Str::random(40);
            // Never reuse a code, including expired, consumed, revoked or archived invitations.
            // The unique database index also enforces this across concurrent requests/buildings.
            if (Invitacion::withTrashed()->where('codigo_hash',hash('sha256',$code))->exists()) {
                throw ValidationException::withMessages(['codigo_personalizado'=>'Este código no está disponible. Elegí uno diferente.']);
            }
            $invitation = Invitacion::create([
                'creador_id' => $request->user()->id_usuario, 'comunidad_id' => $community->id_comunidad,
                'email' => empty($data['email']) ? null : mb_strtolower($data['email']),
                'departamento' => $membership['departamento'] ?? null, 'unidad_id'=>$membership['unidad_id'] ?? null,
                'codigo_hash' => hash('sha256',$code),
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
                'comunidad_id' => $community->id_comunidad, 'departamento' => $invitation->departamento,'unidad_id'=>$invitation->unidad_id,
            ]);
            return response()->json(['invitacion' => $invitation, 'codigo' => $code, 'url' => $url,
                'entrega' => $delivery,
                'correo' => $delivery === 'correo' ? 'encolado' : 'sin_envio'],201);
        }); } catch (UniqueConstraintViolationException $error) {
            // Report a concurrent duplicate only after the entire transaction rolled back.
            throw ValidationException::withMessages(['codigo_personalizado'=>'Este código no está disponible. Elegí uno diferente.']);
        }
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
