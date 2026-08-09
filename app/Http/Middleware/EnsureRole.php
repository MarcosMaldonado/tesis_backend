<?php
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
class EnsureRole { public function handle(Request $request, Closure $next, string ...$roles): Response { $role=$request->user()?->role?->nombre; abort_unless(in_array($role,$roles,true),403,'No tiene permisos para esta acción.'); return $next($request); } }
