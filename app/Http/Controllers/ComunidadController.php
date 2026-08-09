<?php
namespace App\Http\Controllers;
use App\Models\Comunidad;
use Illuminate\Http\Request;
class ComunidadController extends Controller { public function index(){return Comunidad::withCount(['usuarios','incidencias'])->paginate(20);} public function show(Comunidad $comunidad){return $comunidad->loadCount(['usuarios','incidencias']);} public function store(Request $r){return response()->json(Comunidad::create($r->validate(['nombre'=>'required','direccion'=>'required','ciudad'=>'required','telefono'=>'nullable','email_admin'=>'nullable|email'])),201);} public function update(Request $r,Comunidad $comunidad){$comunidad->update($r->validate(['nombre'=>'sometimes|required','direccion'=>'sometimes|required','ciudad'=>'sometimes|required','telefono'=>'nullable','email_admin'=>'nullable|email','activa'=>'boolean']));return $comunidad;} public function destroy(Comunidad $comunidad){$comunidad->update(['activa'=>false]);return response()->noContent();} }
