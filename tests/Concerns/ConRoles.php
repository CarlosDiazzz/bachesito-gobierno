<?php

namespace Tests\Concerns;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

/**
 * Asigna roles a usuarios de prueba (tablas roles y user_roles) para las rutas
 * protegidas con el middleware 'rol'.
 */
trait ConRoles
{
    protected function asignarRol(int $userId, string $rol): void
    {
        $rolId = DB::table('roles')->where('name', $rol)->value('id')
            ?? DB::table('roles')->insertGetId([
                'name' => $rol, 'display_name' => ucfirst($rol),
                'created_at' => now(), 'updated_at' => now(),
            ]);

        DB::table('user_roles')->insertOrIgnore(['user_id' => $userId, 'role_id' => $rolId]);
    }

    /** Inicia sesión (Sanctum) con el usuario indicado y le asigna el rol. */
    protected function actuarComo(string $rol, ?int $userId = null): User
    {
        $user = $userId ? User::findOrFail($userId) : User::factory()->create();
        $this->asignarRol($user->id, $rol);
        Sanctum::actingAs($user);

        return $user;
    }
}
