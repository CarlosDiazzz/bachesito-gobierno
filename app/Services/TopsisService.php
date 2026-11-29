<?php

namespace App\Services;

use App\Models\Colonia;
use App\Models\DssEtlAnomalia;
use App\Models\DssEtlEjecucion;
use App\Models\DssReporteLimpio;
use App\Models\Reporte;
use Illuminate\Support\Collection;

class TopsisService
{
    // Pesos multicriterio — suma = 1.0
    private const ESCENARIOS = [
    'equilibrado' => [
        'nombre' => 'Atención equilibrada',
        'descripcion' => 'Equilibra gravedad, tipo de vía, antigüedad, concentración de reportes y análisis técnico.',
        'pesos' => [
            'severidad'      => 0.30,
            'tipo_via'       => 0.25,
            'dias_pendiente' => 0.20,
            'densidad_zona'  => 0.15,
            'score_ia'       => 0.10,
        ],
    ],
    'rezago' => [
        'nombre' => 'Reducción del rezago',
        'descripcion' => 'Aumenta la importancia de los reportes que llevan más días sin ser atendidos.',
        'pesos' => [
            'severidad'      => 0.25,
            'tipo_via'       => 0.15,
            'dias_pendiente' => 0.40,
            'densidad_zona'  => 0.15,
            'score_ia'       => 0.05,
        ],
    ],
];

private array $weights;
private string $escenarioActual = 'equilibrado';
private string $escenarioBase = 'equilibrado';

public function __construct()
{
    $this->usarEscenario($this->escenarioActual);
}

public function usarEscenario(string $escenario): void
{
    if (!array_key_exists($escenario, self::ESCENARIOS)) {
        throw new \InvalidArgumentException(
            "El escenario de priorización '{$escenario}' no existe."
        );
    }

    $this->escenarioActual = $escenario;
    $this->escenarioBase = $escenario;
    $this->weights = self::ESCENARIOS[$escenario]['pesos'];
}

/**
 * Módulo DSS: escenario "personalizado" con pesos definidos por el usuario.
 * Recibe fracciones de los 5 criterios que suman 1 (la validación de que los
 * porcentajes sumen 100 se hace en TopsisRequest). La fórmula TOPSIS no cambia.
 */
public function usarPesosPersonalizados(array $pesos, string $escenarioBase = 'equilibrado'): void
{
    $criterios = array_keys(self::ESCENARIOS['equilibrado']['pesos']);

    if (array_diff($criterios, array_keys($pesos)) || array_diff(array_keys($pesos), $criterios)) {
        throw new \InvalidArgumentException('Los pesos personalizados deben incluir exactamente: '.implode(', ', $criterios).'.');
    }

    if (abs(array_sum($pesos) - 1) > 0.0001) {
        throw new \InvalidArgumentException('Los pesos personalizados deben sumar 1.');
    }

    $this->usarEscenario($escenarioBase);
    $this->escenarioActual = 'personalizado';
    $this->weights = array_map('floatval', array_replace(array_fill_keys($criterios, 0.0), $pesos));
}

public function escenarios(): array
{
    return self::ESCENARIOS + [
        'personalizado' => [
            'nombre' => 'Personalizado',
            'descripcion' => 'Pesos definidos por el usuario con los controles deslizantes (suman 100 %).',
            'pesos' => $this->escenarioActual === 'personalizado' ? $this->weights : null,
        ],
    ];
}

/** Escenario cuyos pesos se usaron como punto de partida (para "personalizado"). */
public function escenarioBase(): string
{
    return $this->escenarioBase;
}

public function escenarioActual(): string
{
    return $this->escenarioActual;
}

    private array $sevMap = [
        'alta'  => 1.00,
        'media' => 0.60,
        'baja'  => 0.20,
    ];

    private array $viaMap = [
        'carretera'          => 1.00,
        'avenida_principal'  => 0.90,
        'boulevard'          => 0.80,
        'calle_secundaria'   => 0.50,
        'callejon'           => 0.20,
    ];

    private array $estadosActivos = ['pendiente', 'validado', 'asignado', 'en_proceso'];

    // ── API pública ───────────────────────────────────────────────────────────

    public function rankear(array $filtros = []): array
    {
        $query = Reporte::with([
            'aiAnalisis',
            'colonia:id,nombre',
            'municipio:id,nombre',
            'fotos',
        ])->whereIn('estado', $this->estadosActivos);

        // Módulo DSS: si hay una ejecución ETL completada, se decide sobre los datos limpios.
        // Orden: ETL → excluidos (descartados, fusionados) → filtros → sin sustento → TOPSIS.
        $this->ejecucionEtl = DssEtlEjecucion::where('estado', 'completado')->latest('id')->first();
        $this->sinSustento  = [];
        $this->totalConSustento = $this->contarConSustento();

        // Con ETL, los filtros usan los valores del ETL (colonia imputada y días de la ejecución)
        $this->aplicarFiltros($query, $filtros, $this->ejecucionEtl?->id);

        if ($this->ejecucionEtl) {
            $limpios = DssReporteLimpio::with('colonia:id,nombre')
                ->where('ejecucion_id', $this->ejecucionEtl->id)
                ->get()
                ->keyBy('reporte_id');

            // Excluye descartados y fusionados (no están en dss_reportes_limpios)
            $query->whereIn('id', $limpios->keys());

            // datos_suficientes = false no entra al cálculo para no distorsionar la normalización
            [$reportes, $insuficientes] = $query->get()
                ->partition(fn ($r) => $limpios[$r->id]->datos_suficientes);

            $this->sinSustento = $this->construirSinSustento($insuficientes);
            $reportes = $reportes->values();

            if ($reportes->isEmpty()) return [];

            $matrix = $reportes->map(fn ($r) => $this->buildRowLimpio($r, $limpios[$r->id]));
        } else {
            $reportes = $query->get();

            if ($reportes->isEmpty()) return [];

            $matrix = $reportes->map(fn ($r) => $this->buildRow($r, $reportes));
        }


        $normalized = $this->vectorNormalize($matrix);
        $weighted   = $this->applyWeights($normalized);

        [$idealBest, $idealWorst] = $this->idealSolutions($weighted);

        return $weighted
            ->map(fn ($row) => $this->computeScore($row, $idealBest, $idealWorst))
            ->sortByDesc('topsis_score')
            ->values()
            ->map(fn ($r, $i) => array_merge($r, ['rank' => $i + 1]))
            ->toArray();
    }

    public function resumenZonas(array $filtros = []): array
    {
        $query = Reporte::with(['colonia:id,nombre', 'aiAnalisis'])
            ->whereIn('estado', $this->estadosActivos);

        $this->aplicarFiltros($query, $filtros);

        $reportes = $query->get();

        return $reportes
            ->groupBy('colonia_id')
            ->map(fn ($grupo) => $this->buildZonaSummary($grupo))
            ->sortByDesc('riesgo')
            ->values()
            ->toArray();
    }

    // ── Filtros para el análisis ──────────────────────────────────────────────

    /**
     * Filtros de la pantalla. Con $ejecucionId (datos del ETL), colonia y días mínimos
     * usan los valores de dss_reportes_limpios: la colonia imputada por el ETL y los
     * días calculados en esa ejecución, que son los mismos que ve el usuario en el ranking.
     */
    private function aplicarFiltros($query, array $filtros, ?int $ejecucionId = null): void
    {
        $limpios = fn () => DssReporteLimpio::query()
            ->select('dss_reportes_limpios.reporte_id')
            ->where('dss_reportes_limpios.ejecucion_id', $ejecucionId);

        if (!empty($filtros['colonia_id'])) {
            $ejecucionId
                ? $query->whereIn('id', $limpios()->where('colonia_id', (int) $filtros['colonia_id']))
                : $query->where('colonia_id', (int) $filtros['colonia_id']);
        }

        if (!empty($filtros['colonia'])) {
            $nombreColonia = trim($filtros['colonia']);

            $ejecucionId
                ? $query->whereIn('id', $limpios()
                    ->join('colonias', 'colonias.id', '=', 'dss_reportes_limpios.colonia_id')
                    ->where('colonias.nombre', 'like', "%{$nombreColonia}%"))
                : $query->whereHas('colonia', function ($subquery) use ($nombreColonia) {
                    $subquery->where('nombre', 'like', "%{$nombreColonia}%");
                });
        }

        if (!empty($filtros['estado'])) {
            $query->where('estado', $filtros['estado']);
        }

        if (!empty($filtros['severidad'])) {
            $query->whereHas('aiAnalisis', function ($subquery) use ($filtros) {
                $subquery->where(
                    'severidad_ia',
                    $filtros['severidad']
                );
            });
        }

        if (
            isset($filtros['dias_min'])
            && $filtros['dias_min'] !== ''
            && (int) $filtros['dias_min'] > 0
        ) {
            $ejecucionId
                ? $query->whereIn('id', $limpios()->where('dias_pendiente', '>=', (int) $filtros['dias_min']))
                : $query->where(
                    'fecha_reporte',
                    '<=',
                    now()->subDays((int) $filtros['dias_min'])
                );
        }

        if (!empty($filtros['buscar'])) {
            $buscar = trim($filtros['buscar']);

            $query->where(function ($subquery) use ($buscar, $ejecucionId, $limpios) {
                $subquery
                    ->where('folio', 'like', "%{$buscar}%")
                    ->orWhere('nombre_via', 'like', "%{$buscar}%")
                    ->orWhere('numero_exterior', 'like', "%{$buscar}%")
                    ->orWhere('direccion_aproximada', 'like', "%{$buscar}%")
                    ->orWhereHas('colonia', function ($colonia) use ($buscar) {
                        $colonia->where('nombre', 'like', "%{$buscar}%");
                    });

                if ($ejecucionId) {
                    // Colonia imputada por el ETL
                    $subquery->orWhereIn('id', $limpios()
                        ->join('colonias', 'colonias.id', '=', 'dss_reportes_limpios.colonia_id')
                        ->where('colonias.nombre', 'like', "%{$buscar}%"));
                }
            });
        }
    }
    // ── Construcción de la matriz ─────────────────────────────────────────────

    private function buildRow(Reporte $r, Collection $todos): array
    {
        $dias = (int) ($r->fecha_reporte ?? now())->diffInDays(now());

        $densidad = $todos->filter(function ($other) use ($r) {
            return $other->id !== $r->id
                && $this->distanciaM((float)$r->latitud, (float)$r->longitud,
                                     (float)$other->latitud, (float)$other->longitud) <= 200;
        })->count();

        return [
            'reporte' => $r,
            'raw'     => [
                'severidad'      => $this->sevMap[$r->aiAnalisis?->severidad_ia ?? ''] ?? 0.10,
                'tipo_via'       => $this->viaMap[$r->tipo_via ?? ''] ?? 0.30,
                'dias_pendiente' => (float) max($dias, 1),
                'densidad_zona'  => (float) max($densidad + 1, 1),
                'score_ia'       => (float) ($r->score_prioridad ?? 0),
            ],
        ];
    }

    // ── Módulo DSS: fuente de datos limpia (ETL) ──────────────────────────────

    private ?DssEtlEjecucion $ejecucionEtl = null;
    private array $sinSustento = [];

    /** Fila de la matriz a partir de los criterios ya transformados por el ETL. */
    private function buildRowLimpio(Reporte $r, DssReporteLimpio $l): array
    {
        return [
            'reporte' => $r,
            'limpio'  => $l,
            'raw'     => [
                'severidad'      => (float) $l->severidad,
                'tipo_via'       => (float) $l->tipo_via,
                'dias_pendiente' => (float) max($l->dias_pendiente, 1),
                'densidad_zona'  => (float) max($l->densidad_zona, 1),
                'score_ia'       => (float) $l->score_ia,
            ],
        ];
    }

    /** Reportes con datos_suficientes = false y el motivo registrado por el ETL. */
    private function construirSinSustento(Collection $reportes): array
    {
        if ($reportes->isEmpty()) return [];

        $motivos = DssEtlAnomalia::where('ejecucion_id', $this->ejecucionEtl->id)
            ->whereIn('reporte_id', $reportes->pluck('id'))
            ->where('tipo_anomalia', 'sin_analisis_ia') // único motivo de datos_suficientes = false
            ->get()
            ->groupBy('reporte_id');

        return $reportes->map(fn ($r) => [
            'id'         => $r->id,
            'folio'      => $r->folio,
            'nombre_via' => $r->nombre_via,
            'colonia'    => $r->colonia?->nombre ?? '—',
            'estado'     => $r->estado,
            'motivo'     => $motivos->get($r->id)?->pluck('regla_aplicada')->implode(' ')
                            ?: 'El ETL marcó el reporte con datos insuficientes.',
        ])->values()->all();
    }

    public function sinSustento(): array
    {
        return $this->sinSustento;
    }

    private ?int $totalConSustento = null;

    /** Reportes que entrarían al TOPSIS sin filtros (con sustento y activos). Para "Mostrando N de M". */
    public function totalConSustento(): ?int
    {
        return $this->totalConSustento;
    }

    private function contarConSustento(): int
    {
        $activos = Reporte::whereIn('estado', $this->estadosActivos);

        if (!$this->ejecucionEtl) {
            return $activos->count();
        }

        return $activos->whereIn('id', DssReporteLimpio::select('reporte_id')
            ->where('ejecucion_id', $this->ejecucionEtl->id)
            ->where('datos_suficientes', true))->count();
    }

    /** Colonias disponibles para el filtro: con ETL, las de los datos limpios (incluidas las imputadas). */
    public function coloniasDisponibles(): array
    {
        $ejecucion = $this->ejecucionEtl ?? DssEtlEjecucion::where('estado', 'completado')->latest('id')->first();

        $query = Colonia::query()->orderBy('nombre');

        $ejecucion
            ? $query->whereIn('id', DssReporteLimpio::select('colonia_id')
                ->where('ejecucion_id', $ejecucion->id)
                ->whereNotNull('colonia_id')
                ->whereIn('reporte_id', Reporte::select('id')->whereIn('estado', $this->estadosActivos)))
            : $query->whereHas('reportes', fn ($q) => $q->whereIn('estado', $this->estadosActivos));

        return $query->pluck('nombre')->values()->all();
    }

    /** Origen de los datos del último ranking calculado. */
    public function fuente(): array
    {
        if (!$this->ejecucionEtl) {
            return [
                'fuente'           => 'reportes_sin_etl',
                'ejecucion_etl_id' => null,
                'ejecucion_etl_at' => null,
                'aviso_fuente'     => 'No hay una ejecución ETL completada: el ranking usa los reportes sin depurar '
                                    . '(pueden incluir duplicados, coordenadas inválidas o datos faltantes). '
                                    . 'Ejecuta el ETL en la pestaña "Calidad de datos".',
            ];
        }

        return [
            'fuente'           => 'dss_reportes_limpios',
            'ejecucion_etl_id' => $this->ejecucionEtl->id,
            'ejecucion_etl_at' => $this->ejecucionEtl->finalizado_at?->toIso8601String(),
            'aviso_fuente'     => null,
        ];
    }

    // ── TOPSIS steps ─────────────────────────────────────────────────────────

    private function vectorNormalize(Collection $matrix): Collection
    {
        $keys  = array_keys($this->weights);
        $norms = collect($keys)->mapWithKeys(fn ($k) => [
            $k => sqrt($matrix->sum(fn ($row) => $row['raw'][$k] ** 2)),
        ]);

        return $matrix->map(fn ($row) => array_merge($row, [
            'normalized' => collect($row['raw'])
                ->map(fn ($v, $k) => $norms[$k] > 0 ? $v / $norms[$k] : 0)
                ->toArray(),
        ]));
    }

    private function applyWeights(Collection $normalized): Collection
    {
        return $normalized->map(fn ($row) => array_merge($row, [
            'weighted' => collect($row['normalized'])
                ->map(fn ($v, $k) => $v * $this->weights[$k])
                ->toArray(),
        ]));
    }

    private function idealSolutions(Collection $weighted): array
    {
        $keys = array_keys($this->weights);
        $best  = collect($keys)->mapWithKeys(fn ($k) => [$k => $weighted->max("weighted.$k")]);
        $worst = collect($keys)->mapWithKeys(fn ($k) => [$k => $weighted->min("weighted.$k")]);
        return [$best, $worst];
    }

    private function computeScore(array $row, $idealBest, $idealWorst): array
    {
        $dBest  = sqrt(collect($row['weighted'])->sum(fn ($v, $k) => ($v - $idealBest[$k]) ** 2));
        $dWorst = sqrt(collect($row['weighted'])->sum(fn ($v, $k) => ($v - $idealWorst[$k]) ** 2));
        $score  = ($dBest + $dWorst) > 0 ? $dWorst / ($dBest + $dWorst) : 0;

        $r = $row['reporte'];
        return [
            'id'            => $r->id,
            'folio'         => $r->folio,
            'nombre_via'    => $r->nombre_via,
            'numero_exterior' => $r->numero_exterior,
            'colonia'       => $r->colonia?->nombre ?? '—',
            'municipio'     => $r->municipio?->nombre ?? '—',
            'estado'        => $r->estado,
            'prioridad'     => $r->prioridad,
            'latitud'       => $r->latitud,
            'longitud'      => $r->longitud,
            'descripcion'   => $r->descripcion,
            'fecha_reporte' => $r->fecha_reporte?->toIso8601String(),
            'foto'          => $r->fotos->first()?->storage_path
                ? '/storage/' . ltrim($r->fotos->first()->storage_path, '/')
                : ($r->fotos->first()?->url),
            'topsis_score'  => round($score * 100, 1),
            'd_mejor'       => round($dBest, 4),
            'd_peor'        => round($dWorst, 4),
            'criterios'     => [
                'severidad'      => round($row['raw']['severidad'], 2),
                'tipo_via'       => round($row['raw']['tipo_via'], 2),
                'dias_pendiente' => (int) $row['raw']['dias_pendiente'],
                'densidad_zona'  => (int) $row['raw']['densidad_zona'],
                'score_ia'       => round($row['raw']['score_ia'], 1),
            ],
            'ai_severidad'  => $r->aiAnalisis?->severidad_ia,
            'ai_confianza'  => $r->aiAnalisis?->confianza,
            'ai_prof_cm'    => $r->aiAnalisis?->profundidad_estimada_cm,
            'ai_area_m2'    => $r->aiAnalisis?->area_estimada_m2,
            // Módulo DSS: datos del ETL y desglose del cálculo para la explicación
            'num_reportes_fusionados' => ($row['limpio'] ?? null)?->num_reportes_fusionados ?? 1,
            // Colonia resuelta por el ETL (puede venir imputada); 'colonia' conserva el dato original
            'colonia_dss'      => isset($row['limpio']) ? $row['limpio']->colonia?->nombre : $r->colonia?->nombre,
            'colonia_imputada' => isset($row['limpio']) && $row['limpio']->colonia_id !== $r->colonia_id,
            'explicacion'   => [
                'criterios' => collect($this->weights)->map(fn ($peso, $k) => [
                    'crudo'          => round($row['raw'][$k], 4),
                    'normalizado'    => round($row['normalized'][$k], 4),
                    'peso'           => $peso,
                    'ponderado'      => round($row['weighted'][$k], 4),
                    'ideal_positivo' => round($idealBest[$k], 4),
                    'ideal_negativo' => round($idealWorst[$k], 4),
                ])->toArray(),
                'd_ideal_positivo' => round($dBest, 4),
                'd_ideal_negativo' => round($dWorst, 4),
                'score'            => round($score, 4),
            ],
        ];
    }

    // ── Zonas ─────────────────────────────────────────────────────────────────

    private function buildZonaSummary(Collection $grupo): array
    {
        $primera  = $grupo->first();
        $conteos  = $grupo->pluck('prioridad')->countBy()->toArray();
        $scoreProm = $grupo->avg('score_prioridad') ?? 0;

        $riesgo = (($conteos['critica'] ?? 0) * 3
                 + ($conteos['alta']    ?? 0) * 2
                 + ($conteos['media']   ?? 0) * 1) * 0.6
                 + $scoreProm * 0.004;

        return [
            'colonia_id'   => $primera->colonia_id,
            'colonia'      => $primera->colonia?->nombre ?? 'Sin colonia',
            'total'        => $grupo->count(),
            'criticos'     => $conteos['critica'] ?? 0,
            'altos'        => $conteos['alta']    ?? 0,
            'medios'       => $conteos['media']   ?? 0,
            'bajos'        => $conteos['baja']    ?? 0,
            'score_zona'   => round($scoreProm, 1),
            'riesgo'       => round($riesgo, 2),
        ];
    }

    // ── Utilidades ────────────────────────────────────────────────────────────

    public function pesos(): array
    {
        return $this->weights;
    }

    private function distanciaM(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a    = sin($dLat / 2) ** 2
              + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;
        return 6371000 * 2 * asin(sqrt($a));
    }
}
