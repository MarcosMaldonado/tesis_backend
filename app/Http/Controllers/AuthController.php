<?php
namespace App\Http\Controllers;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
class AuthController extends Controller {
    public function login(Request $request): JsonResponse { $data=$request->validate(['email'=>'required|email','password'=>'required|string']); $user=User::with(['role','comunidad'])->where('email',$data['email'])->where('activo',true)->first(); if(!$user || !Hash::check($data['password'],$user->password_hash)) return response()->json(['message'=>'Credenciales incorrectas.'],422); $user->tokens()->delete(); return response()->json(['token'=>$user->createToken('web')->plainTextToken,'user'=>$user]); }
    public function register(Request $request): JsonResponse { $data=$request->validate(['nombre'=>'required|string|max:120','email'=>'required|email|unique:usuarios,email','password'=>'required|min:8','telefono'=>'nullable|string','comunidad_id'=>'required|exists:comunidades,id_comunidad']); $role=Role::where('nombre','vecino')->firstOrFail(); $user=User::create([...$data,'password_hash'=>$data['password'],'rol_id'=>$role->id_rol]); return response()->json(['token'=>$user->createToken('web')->plainTextToken,'user'=>$user->load('role','comunidad')],201); }
    public function me(Request $request): JsonResponse { return response()->json($request->user()->load('role','comunidad','proveedor')); }
    public function logout(Request $request): JsonResponse { $request->user()->currentAccessToken()?->delete(); return response()->json(['message'=>'Sesión cerrada.']); }
}
