<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\TopsisRequest;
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

  public function topsis(TopsisRequest $request): JsonResponse
{
    // Validación (incluida la suma de 100 % de los pesos personalizados) en TopsisRequest
    $presupuesto = $request->presupuesto();
    $filtros = $request->filtros();

    if ($request->usaPesosPersonalizados()) {
        $this->topsis->usarPesosPersonalizados($request->pesosFraccion(), $request->escenarioBase());
    } else {
        $this->topsis->usarEscenario($request->input('escenario', 'equilibrado'));
    }

    $ranking = $this->topsis->rankear($filtros);
    $zonas = $this->topsis->resumenZonas($filtros);

    // Módulo DSS: costo, decisión por presupuesto y explicación por bache
    $recomendacion = $this->recomendacion->aplicar($ranking, $presupuesto);
    $ranking = $recomendacion['ranking'];
    $fuente = $this->topsis->fuente();
    // Colonias del filtro: con ETL, las de los datos limpios (incluidas las imputadas)
    $colonias = $this->topsis->coloniasDisponibles();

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
            // "Mostrando N de M reportes con sustento": M es el total sin filtros
            'total_con_sustento' => $this->topsis->totalConSustento(),
            'filtros_aplicados' => count($filtros) > 0,
            'total' => count($ranking),
            'escenario' => $this->topsis->escenarioActual(),
            'escenario_base' => $this->topsis->escenarioBase(),
            'pesos' => $this->topsis->pesos(),
            'pesos_porcentaje' => array_map(fn ($p) => round($p * 100, 2), $this->topsis->pesos()),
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
