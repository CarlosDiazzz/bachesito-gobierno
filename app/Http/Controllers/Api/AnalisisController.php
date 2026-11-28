<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Colonia;
use App\Services\AiService;
use App\Services\Dss\IndicadoresService;
use App\Services\Dss\RecomendacionService;
use App\Services\TopsisService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AnalisisController extends Controller
{
    public function __construct(
        private TopsisService $topsis,
        private AiService     $ai,
        private RecomendacionService $recomendacion,
        private IndicadoresService $indicadores,
    ) {}

  public function topsis(Request $request): JsonResponse
{
    $datos = $request->validate([
        'escenario'  => 'nullable|in:equilibrado,rezago',
        'colonia_id' => 'nullable|integer|exists:colonias,id',
        'colonia'    => 'nullable|string|max:100',
        'estado'     => 'nullable|in:pendiente,validado,asignado,en_proceso',
        'severidad'  => 'nullable|in:alta,media,baja',
        'dias_min'   => 'nullable|integer|min:0|max:3650',
        'buscar'     => 'nullable|string|max:100',
        'presupuesto' => 'nullable|numeric|min:0|max:1000000000',
        'peso_severidad' => 'nullable|numeric|min:0|max:100',
        'peso_tipo_via' => 'nullable|numeric|min:0|max:100',
        'peso_dias_pendiente' => 'nullable|numeric|min:0|max:100',
        'peso_score_ia' => 'nullable|numeric|min:0|max:100',
    ]);

    $escenario = $datos['escenario'] ?? 'equilibrado';
    $presupuesto = isset($datos['presupuesto']) && $datos['presupuesto'] !== ''
        ? (float) $datos['presupuesto']
        : null;
    $pesosPersonalizados = [
        'severidad' => $datos['peso_severidad'] ?? null,
        'tipo_via' => $datos['peso_tipo_via'] ?? null,
        'dias_pendiente' => $datos['peso_dias_pendiente'] ?? null,
        'score_ia' => $datos['peso_score_ia'] ?? null,
    ];
    $pesosPersonalizados = array_filter($pesosPersonalizados, fn ($valor) => $valor !== null && $valor !== '');
    unset(
        $datos['escenario'],
        $datos['presupuesto'],
        $datos['peso_severidad'],
        $datos['peso_tipo_via'],
        $datos['peso_dias_pendiente'],
        $datos['peso_score_ia']
    );

    $filtros = array_filter(
        $datos,
        fn ($valor) => $valor !== null && $valor !== ''
    );

    $this->topsis->usarEscenario($escenario, $pesosPersonalizados);

    $ranking = $this->topsis->rankear($filtros);
    $zonas = $this->topsis->resumenZonas($filtros);

    // Módulo DSS: costo, decisión por presupuesto y explicación por bache
    $recomendacion = $this->recomendacion->aplicar($ranking, $presupuesto);
    $ranking = $recomendacion['ranking'];
    $fuente = $this->topsis->fuente();
    $colonias = Colonia::whereHas('reportes', fn ($query) => $query->whereIn(
        'estado', ['pendiente', 'validado', 'asignado', 'en_proceso']
    ))->orderBy('nombre')->pluck('nombre')->values()->all();

    return response()->json([
        'ranking' => $ranking,
        'zonas' => $zonas,
        'sin_sustento' => $this->topsis->sinSustento(),
        'indicadores' => $this->indicadores->calcular(
            $ranking, $recomendacion['meta'], $fuente, count($this->topsis->sinSustento())
        ),
        'meta' => [
            ...$fuente,
            ...$this->indicadores->estadoEtl($fuente['ejecucion_etl_id']),
            ...$recomendacion['meta'],
            'num_sin_sustento' => count($this->topsis->sinSustento()),
            'total' => count($ranking),
            'escenario' => $this->topsis->escenarioActual(),
            'pesos' => $this->topsis->pesos(),
            'escenarios' => $this->topsis->escenarios(),
            'filtros' => $filtros,
            'colonias' => $colonias,
            'generado_at' => now()->toIso8601String(),
        ],
    ]);
}

    public function iaRecomendacion(Request $request): JsonResponse
    {
        $request->validate([
            'ranking' => 'required|array|min:1',
            'zonas'   => 'nullable|array',
        ]);

        $resultado = $this->ai->generarRecomendacion(
            $request->input('ranking'),
            $request->input('zonas', [])
        );

        return response()->json($resultado);
    }
}
