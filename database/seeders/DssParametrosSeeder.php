<?php

namespace Database\Seeders;

use App\Models\DssParametro;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Módulo DSS (Proyecto Integrador DSTD).
 *
 * Parámetros de costo del modelo de decisión. Son SUPUESTOS de referencia,
 * no cifras oficiales del municipio; deben ajustarse con datos reales.
 */
class DssParametrosSeeder extends Seeder
{
    public function run(): void
    {
        $parametros = [
            [
                'clave' => 'costo_m2',
                'valor' => 493.27,
                'unidad' => 'MXN/m2',
                'descripcion' => 'Precio unitario de bacheo por m²: concepto QL12BC del Tabulador General de Precios Unitarios CDMX (ajuste de enero de 2025). Incluye materiales (mezcla asfáltica), mano de obra, herramienta y equipo. Se usa como aproximación para Oaxaca.',
            ],
            [
                'clave' => 'costo_fijo_movilizacion',
                'valor' => 0,
                'unidad' => 'MXN',
                'descripcion' => 'Cargo fijo por bache (cuadrilla, equipo y señalización). Vale 0 porque el precio unitario de costo_m2 ya incluye herramienta y equipo; se conserva para poder ajustarlo.',
            ],
            [
                'clave' => 'area_default_m2',
                'valor' => 0.5,
                'unidad' => 'm2',
                'descripcion' => 'SUPUESTO: área usada cuando el análisis IA no estima el área del bache.',
            ],
        ];

        foreach ($parametros as &$p) {
            $p += DssParametro::FUENTES_DEFAULT[$p['clave']];
        }
        unset($p);

        foreach ($parametros as $p) {
            DB::table('dss_parametros')->updateOrInsert(
                ['clave' => $p['clave']],
                $p + ['created_at' => now(), 'updated_at' => now()]
            );
        }
    }
}
