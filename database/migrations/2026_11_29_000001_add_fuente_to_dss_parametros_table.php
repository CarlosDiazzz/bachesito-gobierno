<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Módulo DSS (Proyecto Integrador DSTD): la fuente de cada parámetro de costo vive en la BD,
// no en el código. Solo agrega columnas y las llena; no borra ni cambia valores.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dss_parametros', function (Blueprint $table) {
            $table->text('fuente')->nullable()->after('unidad');
            $table->string('fuente_url', 500)->nullable()->after('fuente');
        });

        foreach ([
            'costo_m2' => [
                'fuente' => 'Tabulador General de Precios Unitarios del Gobierno de la Ciudad de México, edición 2024 '
                    .'(estudios de ajuste de costos de enero de 2025), Secretaría de Obras y Servicios, p. 280. '
                    .'Concepto QL12BC: bacheo de 7.5 cm de espesor con mezcla asfáltica compactada al 95 % de su '
                    .'densidad teórica máxima, con riego de liga e impregnación; incluye materiales, mano de obra, '
                    .'preparación de la superficie, herramienta y equipo.',
                'fuente_url' => 'https://www.obras.cdmx.gob.mx/storage/app/media/Tabulador%20General%20de%20Precios%20Unitarios%20del%20Gobierno%20de%20la%20Ciudad%20de%20Mexico%20ENERO%202025/tabulador-general-de-precios-unitarios-del-gobierno-de-la-ciudad-de-mexico-enero-2025.pdf',
            ],
            'costo_fijo_movilizacion' => [
                'fuente' => 'Supuesto del modelo BachesITO; sin fuente pública.',
                'fuente_url' => null,
            ],
            'area_default_m2' => [
                'fuente' => 'Supuesto del modelo BachesITO para reportes sin área estimada por la IA.',
                'fuente_url' => null,
            ],
        ] as $clave => $datos) {
            DB::table('dss_parametros')->where('clave', $clave)->update($datos + ['updated_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::table('dss_parametros', function (Blueprint $table) {
            $table->dropColumn(['fuente', 'fuente_url']);
        });
    }
};
