<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('dss_parametros')->updateOrInsert(
            ['clave' => 'costo_m2'],
            [
                'valor' => 493.27,
                'unidad' => 'MXN/m2',
                'descripcion' => 'REFERENCIA: $493.27 MXN/m² para bacheo de 7.5 cm, concepto QL12BC del Tabulador General de Precios Unitarios CDMX, enero 2025. Se usa como aproximación para Oaxaca; validar con precios locales.',
                'updated_at' => now(),
                'created_at' => now(),
            ]
        );
    }

    public function down(): void
    {
        DB::table('dss_parametros')->where('clave', 'costo_m2')->update([
            'valor' => 450,
            'descripcion' => 'SUPUESTO: costo de bacheo por metro cuadrado (mezcla asfáltica, mano de obra y compactación). Valor de referencia, no oficial.',
            'updated_at' => now(),
        ]);
    }
};
