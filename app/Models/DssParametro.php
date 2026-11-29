<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// Módulo DSS (Proyecto Integrador DSTD)
class DssParametro extends Model
{
    protected $table = 'dss_parametros';

    /** Valores por defecto si la tabla no tiene el parámetro (los mismos del seeder). */
    public const DEFAULTS = [
        'costo_m2' => 493.27,
        'costo_fijo_movilizacion' => 0.0,
        'area_default_m2' => 0.5,
    ];

    /** Fuentes por defecto si la tabla no las tiene (mismas que la migración y el seeder). */
    public const FUENTES_DEFAULT = [
        'costo_m2' => [
            'fuente' => 'Tabulador General de Precios Unitarios del Gobierno de la Ciudad de México, edición 2024 (estudios de ajuste de costos de enero de 2025), Secretaría de Obras y Servicios, p. 280. Concepto QL12BC: bacheo de 7.5 cm de espesor con mezcla asfáltica compactada al 95 % de su densidad teórica máxima, con riego de liga e impregnación; incluye materiales, mano de obra, preparación de la superficie, herramienta y equipo.',
            'fuente_url' => 'https://www.obras.cdmx.gob.mx/storage/app/media/Tabulador%20General%20de%20Precios%20Unitarios%20del%20Gobierno%20de%20la%20Ciudad%20de%20Mexico%20ENERO%202025/tabulador-general-de-precios-unitarios-del-gobierno-de-la-ciudad-de-mexico-enero-2025.pdf',
        ],
        'costo_fijo_movilizacion' => ['fuente' => 'Sin fuente pública; el precio unitario ya incluye maquinaria y equipo.', 'fuente_url' => null],
        'area_default_m2' => ['fuente' => 'Supuesto del modelo BachesITO para reportes sin área estimada por la IA.', 'fuente_url' => null],
    ];

    protected $fillable = ['clave', 'valor', 'descripcion', 'unidad', 'fuente', 'fuente_url'];

    protected $casts = ['valor' => 'float'];

    /** Devuelve todos los parámetros como [clave => valor], completando con los defaults. */
    public static function valores(): array
    {
        return array_merge(
            self::DEFAULTS,
            static::query()->pluck('valor', 'clave')->map(fn ($v) => (float) $v)->all()
        );
    }

    /**
     * Detalle de cada parámetro (valor, unidad, descripción, fuente y URL) para mostrar
     * y exportar la procedencia de los costos. Completa con los defaults.
     */
    public static function detalle(): array
    {
        $guardados = static::query()->get()->keyBy('clave');

        return collect(self::DEFAULTS)->mapWithKeys(function ($valor, $clave) use ($guardados) {
            $p = $guardados->get($clave);

            return [$clave => [
                'valor' => $p ? (float) $p->valor : $valor,
                'unidad' => $p?->unidad,
                'descripcion' => $p?->descripcion,
                'fuente' => $p?->fuente ?? self::FUENTES_DEFAULT[$clave]['fuente'],
                'fuente_url' => $p ? $p->fuente_url : self::FUENTES_DEFAULT[$clave]['fuente_url'],
            ]];
        })->all();
    }
}
