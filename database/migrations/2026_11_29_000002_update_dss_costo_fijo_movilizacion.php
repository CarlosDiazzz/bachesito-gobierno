<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Módulo DSS (Proyecto Integrador DSTD): el precio unitario QL12BC (CDMX) ya incluye herramienta y
// equipo, así que el cargo fijo de movilización pasa a 0. Se conserva el parámetro para ajustarlo.
// Solo actualiza filas existentes; no borra nada.
return new class extends Migration
{
    public function up(): void
    {
        DB::table('dss_parametros')->where('clave', 'costo_fijo_movilizacion')->update([
            'valor' => 0,
            'descripcion' => 'Cargo fijo por bache (cuadrilla, equipo y señalización). Vale 0 porque el precio unitario de costo_m2 ya incluye herramienta y equipo; se conserva para poder ajustarlo.',
            'fuente' => 'Sin fuente pública; el precio unitario ya incluye maquinaria y equipo.',
            'fuente_url' => null,
            'updated_at' => now(),
        ]);

        DB::table('dss_parametros')->where('clave', 'costo_m2')->update([
            'descripcion' => 'Precio unitario de bacheo por m²: concepto QL12BC del Tabulador General de Precios Unitarios CDMX (ajuste de enero de 2025). Incluye materiales (mezcla asfáltica), mano de obra, herramienta y equipo. Se usa como aproximación para Oaxaca.',
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('dss_parametros')->where('clave', 'costo_fijo_movilizacion')->update([
            'valor' => 1200,
            'descripcion' => 'SUPUESTO: costo fijo por bache por movilizar cuadrilla, equipo y señalización. Valor de referencia, no oficial.',
            'fuente' => 'Supuesto del modelo BachesITO; sin fuente pública.',
            'updated_at' => now(),
        ]);
    }
};
