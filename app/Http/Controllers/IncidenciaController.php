<?php

namespace App\Http\Controllers;

use App\Models\{Archivo, HistorialEstado, Incidencia};
use App\Services\{AccessScope, AuditService, IncidentNotifications, IncidentWorkflow};
use Illuminate\Http\{JsonResponse, Request};
use Illuminate\Support\Facades\{DB, Storage};
use Illuminate\Validation\Rule;
use Throwable;

class IncidenciaController extends Controller
{
    private const RELATIONS = ['comunidad','vecino:id_usuario,nombre,email,departamento','proveedor','archivos','historial.usuario:id_usuario,nombre'];

    public function __construct(private AuditService $audit, private IncidentNotifications $notifications, private IncidentWorkflow $workflow) {}

    public function index(Request $r): JsonResponse
    {
        $filters = $r->validate([
            'estado_actual' => ['nullable',Rule::in(IncidentWorkflow::STATES)],
            'prioridad' => ['nullable',Rule::in(['baja','media','alta','urgente'])],
            'buscar' => 'nullable|string|max:160', 'page' => 'nullable|integer|min:1',
        ]);
        $query = AccessScope::incidents($r->user())->with(self::RELATIONS);
        foreach (['estado_actual','prioridad'] as $key) if (!empty($filters[$key])) $query->where($key,$filters[$key]);
        if (!empty($filters['buscar'])) {
            $search = $filters['buscar'];
            $query->where(fn ($q) => $q->where('titulo','like','%'.$search.'%')->orWhere('descripcion','like','%'.$search.'%'));
        }
        return response()->json($query->latest('fecha_creacion')->orderByDesc('id_incidencia')->paginate(20)->through(fn($incident)=>$this->visible($r,$incident)));
    }

    public function show(Request $r, Incidencia $incidencia): JsonResponse
    {
        AccessScope::incident($r->user(),$incidencia);
        $incidencia->load(self::RELATIONS);
        return response()->json([...$this->visible($r,$incidencia)->toArray(), 'transiciones' => $this->workflow->available($r->user(),$incidencia)]);
    }

    public function store(Request $r): JsonResponse
    {
        abort_unless(in_array($r->user()->role?->nombre,['vecino','administrador','superadministrador'],true),403);
        $data = $r->validate([
            'titulo' => 'required|string|max:160', 'descripcion' => 'required|string|max:5000',
            'prioridad' => 'required|in:baja,media,alta,urgente', 'comunidad_id' => 'nullable|integer',
            'archivos' => 'nullable|array|max:5', 'archivos.*' => 'file|max:5120|mimes:jpg,jpeg,png,webp,pdf',
            'cantidad_archivos'=>'nullable|integer|between:0,5',
        ]);
        if (isset($data['cantidad_archivos'])) abort_unless((int)$data['cantidad_archivos']===count($r->file('archivos',[])),422,'No se recibieron todos los archivos seleccionados. Volvé a adjuntarlos antes de registrar la incidencia.');
        $community = AccessScope::community($r->user(),$data['comunidad_id'] ?? $r->user()->comunidad_id,true);
        $paths = [];
        try {
            $incident = DB::transaction(function () use ($r,$data,$community,&$paths) {
                \App\Models\Comunidad::whereKey($community->id_comunidad)->lockForUpdate()->firstOrFail();
                \App\Services\SubscriptionService::assertCanCreate($community->id_comunidad);
                $incident = Incidencia::create([
                    'titulo' => $data['titulo'], 'descripcion' => $data['descripcion'], 'prioridad' => $data['prioridad'],
                    'vecino_id' => $r->user()->id_usuario, 'comunidad_id' => $community->id_comunidad, 'estado_actual' => 'pendiente',
                ]);
                $this->history($r,$incident,null,'Incidencia registrada');
                foreach ($r->file('archivos',[]) as $file) {
                    $path = $file->store('incidencias/'.$incident->id_incidencia,config('filesystems.default'));
                    if (!$path) throw new \RuntimeException('No fue posible guardar el archivo.');
                    $paths[] = $path;
                    Archivo::create(['nombre_archivo' => $file->getClientOriginalName(), 'ruta' => $path,'disco'=>config('filesystems.default'),
                        'tipo_archivo' => $file->getMimeType(), 'incidencia_id' => $incident->id_incidencia]);
                }
                $this->notifications->notify($incident,'creada');
                $this->audit->record($r,'crear','incidencia',$incident->id_incidencia,null,$incident->toArray());
                return $incident;
            });
        } catch (Throwable $error) {
            foreach ($paths as $path) Storage::disk(config('filesystems.default'))->delete($path);
            throw $error;
        }
        return response()->json($this->visible($r,$incident->load(self::RELATIONS)),201);
    }

    public function addPhotos(Request $r, Incidencia $incidencia): JsonResponse
    {
        AccessScope::incident($r->user(),$incidencia,true);
        abort_unless(in_array($r->user()->role?->nombre,['administrador','superadministrador','proveedor'],true)
            || (int) $incidencia->vecino_id === (int) $r->user()->id_usuario,403,'Solo el autor o el equipo responsable puede agregar fotos.');
        $data=$r->validate(['archivos'=>'required|array|min:1|max:5','archivos.*'=>'required|file|max:5120|mimes:jpg,jpeg,png,webp','cantidad_archivos'=>'nullable|integer|between:1,5']);
        if (isset($data['cantidad_archivos'])) abort_unless((int)$data['cantidad_archivos']===count($r->file('archivos',[])),422,'No se recibieron todas las fotos seleccionadas. Volvé a adjuntarlas.');
        $paths = [];
        try {
            DB::transaction(function () use ($r,$incidencia,&$paths) {
                $incident = Incidencia::whereKey($incidencia->id_incidencia)->lockForUpdate()->firstOrFail();
                AccessScope::incident($r->user(),$incident,true);
                abort_if($incident->estado_actual === 'cerrado',422,'Una incidencia cerrada no admite nuevos adjuntos.');
                abort_if($incident->archivos()->count() + count($r->file('archivos')) > 5,422,'Cada incidencia admite hasta 5 archivos en total.');
                foreach ($r->file('archivos') as $file) {
                    $path = $file->store('incidencias/'.$incident->id_incidencia,config('filesystems.default'));
                    if (!$path) throw new \RuntimeException('No fue posible guardar la fotografía.');
                    $paths[] = $path;
                    Archivo::create(['nombre_archivo'=>$file->getClientOriginalName(),'ruta'=>$path,'disco'=>config('filesystems.default'),
                        'tipo_archivo'=>$file->getMimeType(),'incidencia_id'=>$incident->id_incidencia]);
                }
                $this->audit->record($r,'adjuntar_fotos','incidencia',$incident->id_incidencia,null,['cantidad'=>count($paths)]);
            });
        } catch (Throwable $error) {
            foreach ($paths as $path) Storage::disk(config('filesystems.default'))->delete($path);
            throw $error;
        }
        return $this->show($r,$incidencia->fresh());
    }

    public function updateStatus(Request $r, Incidencia $incidencia): JsonResponse
    {
        AccessScope::incident($r->user(),$incidencia,true);
        $data = $r->validate([
            'estado' => ['required',Rule::in(IncidentWorkflow::STATES)], 'comentario' => 'nullable|string|max:1000',
            'estado_anterior' => 'required|string',
        ]);
        abort_if($r->user()->role->nombre === 'proveedor' && $data['estado'] === 'cerrado',403,'El cierre corresponde a la administración.');
        return DB::transaction(function () use ($r,$incidencia,$data) {
            $incident = Incidencia::whereKey($incidencia->getKey())->lockForUpdate()->firstOrFail();
            AccessScope::incident($r->user(),$incident,true);
            abort_if($incident->estado_actual !== $data['estado_anterior'],409,'La incidencia cambió. Actualizá el detalle antes de continuar.');
            $this->workflow->validate($r->user(),$incident,$data['estado'],$data['comentario'] ?? null);
            $before = $incident->toArray();
            $values = ['estado_actual' => $data['estado']];
            if ($data['estado'] === 'resuelto') $values['fecha_resolucion'] = now();
            if ($incident->estado_actual === 'resuelto' && $data['estado'] === 'en_proceso') $values['fecha_resolucion'] = null;
            $incident->update($values);
            $this->history($r,$incident,$before['estado_actual'],$data['comentario'] ?? null);
            $this->audit->record($r,'cambiar_estado','incidencia',$incident->id_incidencia,$before,$incident->toArray());
            $this->notifications->notify($incident,'actualizada');
            return $this->show($r,$incident);
        });
    }

    public function assign(Request $r, Incidencia $incidencia): JsonResponse
    {
        AccessScope::incident($r->user(),$incidencia,true);
        $data = $r->validate([
            'proveedor_id' => 'required|integer|exists:proveedores,id_proveedor,deleted_at,NULL',
            'monto_presupuesto' => 'nullable|numeric|min:0|max:999999999999.99',
        ]);
        return DB::transaction(function () use ($r,$incidencia,$data) {
            $incident = Incidencia::whereKey($incidencia->getKey())->lockForUpdate()->firstOrFail();
            AccessScope::incident($r->user(),$incident,true);
            abort_if(in_array($incident->estado_actual,['resuelto','cerrado'],true),422,'No se puede reasignar una incidencia resuelta o cerrada.');
            \App\Models\Proveedor::whereKey($data['proveedor_id'])->lockForUpdate()->firstOrFail();
            $before = $incident->toArray();
            $incident->update([...$data,'estado_actual' => 'asignado','fecha_asignacion' => now()]);
            $this->history($r,$incident,$before['estado_actual'],'Proveedor asignado');
            $this->audit->record($r,'asignar','incidencia',$incident->id_incidencia,$before,$incident->toArray());
            $this->notifications->notify($incident,'asignada');
            return $this->show($r,$incident);
        });
    }

    private function history(Request $r, Incidencia $incident, ?string $previous, ?string $comment): void
    {
        HistorialEstado::create(['estado_anterior' => $previous,'estado_nuevo' => $incident->estado_actual,
            'comentario' => $comment,'incidencia_id' => $incident->id_incidencia,'usuario_id' => $r->user()->id_usuario]);
    }
    private function visible(Request $r, Incidencia $incident): Incidencia
    {
        if ($r->user()->role?->nombre === 'vecino') $incident->makeHidden(['monto_presupuesto']);
        return $incident;
    }
}
