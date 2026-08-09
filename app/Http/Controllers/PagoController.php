<?php
namespace App\Http\Controllers;
use App\Models\Incidencia;
use App\Models\Pago;
use App\Services\AdamsPayService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
class PagoController extends Controller { public function __construct(private AdamsPayService $adams){} public function index(Request $r){return Pago::with('incidencia')->where('usuario_id',$r->user()->id_usuario)->latest('fecha_creacion')->get();} public function store(Request $r){$data=$r->validate(['incidencia_id'=>'required|exists:incidencias,id_incidencia','monto'=>'required|numeric|min:1']);$inc=Incidencia::findOrFail($data['incidencia_id']);$doc=(string)Str::uuid();$debt=$this->adams->createDebt(['docId'=>$doc,'amount'=>['currency'=>'PYG','value'=>(string)$data['monto']],'label'=>$inc->titulo]);$p=Pago::create(['id_deuda_adams'=>$debt['debt_id'],'doc_id'=>$doc,'monto'=>$data['monto'],'url_pago_adams'=>$debt['pay_url'],'incidencia_id'=>$inc->id_incidencia,'usuario_id'=>$r->user()->id_usuario,'comunidad_id'=>$inc->comunidad_id]);return response()->json($p,201);} public function webhook(Request $r){$raw=$r->getContent();abort_unless($this->adams->validSignature($raw,$r->header('X-Adamspay-Signature')),401,'Firma inválida');$payload=$r->json()->all();$id=$payload['debt']['id']??$payload['debt_id']??null;$p=Pago::where('id_deuda_adams',$id)->firstOrFail();return $this->adams->markPaid($p,$payload);} public function mockConfirm(Pago $pago){abort_unless(config('services.adamspay.mock'),404);return $this->adams->markPaid($pago,['mode'=>'mock','status'=>'paid']);} }
