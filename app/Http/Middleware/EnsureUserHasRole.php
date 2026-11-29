<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Permite el acceso solo a usuarios con al menos uno de los roles indicados.
 *
 * Uso en rutas: ->middleware('rol:supervisor,autoridad')
 *
 * Debe ir después de auth:sanctum: sin sesión, auth:sanctum responde 401 antes de llegar aquí.
 * Usa User::hasRole() (tablas user_roles y roles).
 */
class EnsureUserHasRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user) {
            abort(401, 'No autenticado.');
        }

        foreach ($roles as $rol) {
            if ($user->hasRole($rol)) {
                return $next($request);
            }
        }

        abort(403, 'No tienes permiso para acceder a este recurso.');
    }
}
