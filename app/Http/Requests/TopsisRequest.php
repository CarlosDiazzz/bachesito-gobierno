<?php

namespace App\Http\Requests;

use App\Services\TopsisService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Módulo DSS (Proyecto Integrador DSTD): parámetros de GET /api/analisis/topsis.
 *
 * Escenario "personalizado": pesos[severidad], pesos[tipo_via], pesos[dias_pendiente],
 * pesos[densidad_zona] y pesos[score_ia] en porcentaje (0–100) que deben sumar 100.
 * Por compatibilidad también se aceptan peso_<criterio>; los criterios que no se
 * envían toman el peso del escenario base (equilibrado por defecto).
 */
class TopsisRequest extends FormRequest
{
    public const CRITERIOS = ['severidad', 'tipo_via', 'dias_pendiente', 'densidad_zona', 'score_ia'];

    /** Tolerancia para la suma de 100 (los pesos legados podían traer decimales). */
    private const TOLERANCIA_SUMA = 0.01;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $reglas = [
            'escenario' => 'nullable|in:equilibrado,rezago,personalizado',
            'escenario_base' => 'nullable|in:equilibrado,rezago',
            'colonia_id' => 'nullable|integer|exists:colonias,id',
            'colonia' => 'nullable|string|max:100',
            'estado' => 'nullable|in:pendiente,validado,asignado,en_proceso',
            'severidad' => 'nullable|in:alta,media,baja',
            'dias_min' => 'nullable|integer|min:0|max:3650',
            'buscar' => 'nullable|string|max:100',
            'presupuesto' => 'nullable|numeric|min:0|max:1000000000',
            'pesos' => 'nullable|array:'.implode(',', self::CRITERIOS),
        ];

        foreach (self::CRITERIOS as $criterio) {
            $reglas["pesos.{$criterio}"] = 'nullable|numeric|min:0|max:100';
            $reglas["peso_{$criterio}"] = 'nullable|numeric|min:0|max:100';
        }

        return $reglas;
    }

    public function messages(): array
    {
        return [
            'pesos.array' => 'Los pesos solo pueden ser: '.implode(', ', self::CRITERIOS).'.',
            'pesos.*.min' => 'Cada peso debe estar entre 0 y 100.',
            'pesos.*.max' => 'Cada peso debe estar entre 0 y 100.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            if ($v->errors()->isNotEmpty() || ! $this->usaPesosPersonalizados()) {
                return;
            }

            if ($this->input('escenario') === 'personalizado' && $this->pesosEnviados() === []) {
                $v->errors()->add('pesos', 'El escenario personalizado requiere los pesos de los criterios.');

                return;
            }

            $suma = array_sum($this->pesosPorcentaje());
            if (abs($suma - 100) > self::TOLERANCIA_SUMA) {
                $actual = rtrim(rtrim(number_format($suma, 2, '.', ''), '0'), '.');
                $v->errors()->add('pesos', "Los pesos deben sumar 100 % (actual: {$actual} %).");
            }
        });
    }

    // ── Datos ya interpretados ────────────────────────────────────────────────

    /** Personalizado si se pide explícitamente o si llega algún peso. */
    public function usaPesosPersonalizados(): bool
    {
        return $this->input('escenario') === 'personalizado' || $this->pesosEnviados() !== [];
    }

    public function escenarioBase(): string
    {
        if ($this->filled('escenario_base')) {
            return $this->input('escenario_base');
        }

        return in_array($this->input('escenario'), ['equilibrado', 'rezago'], true)
            ? $this->input('escenario')
            : 'equilibrado';
    }

    /** Pesos en porcentaje: los del escenario base, sobrescritos con los enviados. */
    public function pesosPorcentaje(): array
    {
        $base = app(TopsisService::class)->escenarios()[$this->escenarioBase()]['pesos'];
        $pesos = array_map(fn ($p) => round($p * 100, 4), $base);

        return array_merge($pesos, $this->pesosEnviados());
    }

    /** Pesos como fracción (suman 1), listos para TopsisService. */
    public function pesosFraccion(): array
    {
        $porcentaje = $this->pesosPorcentaje();
        $suma = array_sum($porcentaje);

        return array_map(fn ($p) => $p / $suma, $porcentaje);
    }

    public function presupuesto(): ?float
    {
        return $this->filled('presupuesto') ? (float) $this->input('presupuesto') : null;
    }

    /** Filtros de la pantalla (sin escenario, pesos ni presupuesto). */
    public function filtros(): array
    {
        return array_filter(
            $this->only(['colonia_id', 'colonia', 'estado', 'severidad', 'dias_min', 'buscar']),
            fn ($valor) => $valor !== null && $valor !== ''
        );
    }

    /** pesos[criterio] tiene prioridad sobre el formato legado peso_criterio. */
    private function pesosEnviados(): array
    {
        $enviados = [];
        $pesos = (array) $this->input('pesos', []);

        foreach (self::CRITERIOS as $criterio) {
            $valor = $pesos[$criterio] ?? $this->input("peso_{$criterio}");
            if ($valor !== null && $valor !== '') {
                $enviados[$criterio] = (float) $valor;
            }
        }

        return $enviados;
    }
}
