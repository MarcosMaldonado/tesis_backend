<?php

namespace App\Http\Controllers;

use App\Models\{Incidencia, Pago};
use App\Services\{AccessScope, AdamsPayService, AuditService};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PagoController extends Controller
{
    public function __construct(private AdamsPayService $adams, private AuditService $audit) {}
    public function index(Request $r) { return AccessScope::payments($r->user())->with('incidencia')->latest('fecha_creacion')->get(); }

    public function demoDetails(Request $r, string $deuda)
    {
        abort_unless(config('services.adamspay.mock'),404);
        return AccessScope::payments($r->user())->with('incidencia')->where('id_deuda_adams',$deuda)->firstOrFail();
    }

    public function store(Request $r)
    {
        $data = $r->validate(['incidencia_id'=>'required|integer|exists:incidencias,id_incidencia',
            'monto'=>'required|numeric|min:1|max:999999999999.99','doc_id'=>'nullable|uuid']);
        $inc = Incidencia::findOrFail($data['incidencia_id']);
        AccessScope::incident($r->user(),$inc,true);
        if ($r->user()->role->nombre === 'vecino') abort_unless($inc->vecino_id === $r->user()->id_usuario,403);
        return DB::transaction(function () use ($r,$data,$inc) {
            Incidencia::whereKey($inc->getKey())->lockForUpdate()->firstOrFail();
            $doc = $data['doc_id'] ?? (string) Str::uuid();
            $existing = Pago::where('doc_id',$doc)->first();
            if ($existing) {
                abort_unless($existing->usuario_id === $r->user()->id_usuario && $existing->incidencia_id === $inc->id_incidencia
                    && bccomp((string) $existing->monto,(string) $data['monto'],2) === 0,409);
                return response()->json($existing);
            }
            $debt = $this->adams->createDebt(['docId'=>$doc,'amount'=>['currency'=>'PYG','value'=>(string)$data['monto']],'label'=>$inc->titulo]);
            $payment = Pago::create(['id_deuda_adams'=>$debt['debt_id'],'doc_id'=>$doc,'monto'=>$data['monto'],
                'url_pago_adams'=>$debt['pay_url'],'incidencia_id'=>$inc->id_incidencia,'usuario_id'=>$r->user()->id_usuario,'comunidad_id'=>$inc->comunidad_id]);
            $this->audit->record($r,'crear','pago',$payment->id_pago,null,$payment->toArray());
            return response()->json($payment,201);
        });
    }

    public function webhook(Request $r)
    {
        abort_unless($this->adams->validSignature($r->getContent(),$r->header('X-Adamspay-Signature')),401,'Firma inválida');
        // The live provider contract must be validated before enabling live mutations.
        abort_unless(config('services.adamspay.mock'),503,'Confirmación real pendiente de homologación.');
        $data = $r->validate(['debt_id'=>'required|string','status'=>'required|in:paid','amount'=>'required|numeric|min:1','currency'=>'required|in:PYG']);
        $payment = Pago::where('id_deuda_adams',$data['debt_id'])->firstOrFail();
        abort_unless(bccomp((string)$payment->monto,(string)$data['amount'],2) === 0,422,'El monto no coincide.');
        return $this->adams->markPaid($payment,$data);
    }

    public function mockConfirm(Request $r, Pago $pago)
    {
        abort_unless(config('services.adamspay.mock'),404);
        abort_unless(AccessScope::payments($r->user())->whereKey($pago->getKey())->exists(),403);
        abort_if($pago->origen==='manual',422,'Los registros manuales requieren verificación administrativa del comprobante.');
        AccessScope::community($r->user(),$pago->comunidad_id,true);
        return DB::transaction(function () use ($r,$pago) {
            $before = Pago::whereKey($pago->getKey())->lockForUpdate()->firstOrFail();
            if ($before->estado_pago === 'pagado') return $before;
            $result = $this->adams->markPaid($before,['mode'=>'mock','status'=>'paid']);
            $this->audit->record($r,'confirmar_demo','pago',$pago->id_pago,$before->toArray(),$result->toArray());
            return $result;
        });
    }
}
