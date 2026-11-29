# Indicadores del módulo DSS

> Proyecto Integrador · Desarrollo de Software para la Toma de Decisiones (DSTD)

Implementación: `app/Services/Dss/IndicadoresService.php`. Los indicadores se devuelven en el campo
`indicadores` de `GET /api/analisis/topsis` y se muestran como tarjetas arriba de la pestaña
**Ranking TOPSIS**.

Se calculan **sobre el mismo ranking** que la recomendación: misma fuente (datos limpios del ETL),
escenario, filtros y presupuesto. Por eso cambian cuando el usuario cambia cualquiera de esos
parámetros. El universo es el conjunto de baches rankeados. Los reportes "sin sustento" quedan
fuera porque no participan en la decisión.

## Tabla de indicadores

| Indicador | Fórmula | Fuente | Periodicidad | Para qué sirve en la decisión |
|---|---|---|---|---|
| **Antigüedad media del backlog** (`antiguedad_backlog`, días) | $\frac{1}{n}\sum dias\_pendiente_i$, más la mediana | Criterio `dias_pendiente` de `dss_reportes_limpios` | Cada consulta (con los días de la última ejecución ETL) | Mide el rezago acumulado. Si la media es mucho menor que la mediana, hay un grupo de reportes recientes que esconde un rezago antiguo; eso apoya elegir el escenario "Reducción del rezago". |
| **Cobertura presupuestal** (`cobertura_presupuestal`, %) | $\frac{\sum costo_{recomendados}}{\sum costo_{rankeados}} \times 100$ | Costo estimado (`dss_parametros`) y presupuesto usado (parámetro o tabla `presupuestos`) | Cada consulta; el presupuesto base es mensual | Indica qué parte del problema resuelve el presupuesto del mes. Sirve para justificar una ampliación o reasignación de presupuesto. |
| **Baches cubiertos** (`baches_cubiertos`, %) | $\frac{n_{recomendados}}{n_{rankeados}} \times 100$ | Decisión greedy por presupuesto sobre el ranking | Cada consulta | Complementa la cobertura en costo con la cobertura en número de baches. Si la cobertura en costo es baja pero los baches cubiertos son muchos, se están atendiendo sobre todo baches baratos. |
| **Concentración por colonia** (`concentracion_colonias`, %) | $\frac{\sum_{top\,5} n_{colonia}}{n_{rankeados}} \times 100$, más el % de cada colonia; "Sin colonia" queda fuera del top y se reporta aparte | `dss_reportes_limpios.colonia_id` (incluye las imputadas por el ETL) → `colonias.nombre` | Cada consulta | Muestra si el problema está localizado. Una concentración alta favorece programar cuadrillas por zona o un programa de rehabilitación integral en esas colonias. |
| **Tasa de calidad de datos** (`tasa_calidad_datos`, %) | $\frac{registros\_cargados}{registros\_leidos} \times 100$ | Ejecución ETL usada (`dss_etl_ejecuciones`) | Cada ejecución del ETL | Indica cuánto se puede confiar en el ranking. Con una calidad baja, la recomendación descansa en pocos datos válidos y conviene revisar la captura antes de decidir. |

## Estructura de cada indicador

```json
{
  "clave": "cobertura_presupuestal",
  "nombre": "Cobertura presupuestal",
  "valor": 39.3,
  "unidad": "%",
  "formula": "costo de recomendados / costo total de baches rankeados × 100",
  "fuente": "Costo estimado (área × costo_m2 + costo fijo, dss_parametros) y presupuesto usado",
  "interpretacion": "El presupuesto cubre el 39.3 % del costo pendiente ($2,984.28 de $7,596.41). No incluye 2 reportes excluidos por falta de sustento (datos insuficientes).",
  "detalle": { "costo_recomendados": 2984.28, "costo_total_pendiente": 7596.41 }
}
```

La `interpretacion` se genera con reglas fijas, sin IA. Para la calidad de datos se usan estos
umbrales: ≥ 90 % alta, ≥ 75 % aceptable y < 75 % baja.

## Casos límite

| Situación | Resultado |
|---|---|
| No hay baches rankeados | Todos los valores en 0 (no hay división entre cero) y la interpretación dice "No hay baches pendientes en la selección". |
| No hay presupuesto (ni parámetro ni registro del mes) | Cobertura y baches cubiertos en `null` (no 0, para no sugerir una cobertura nula), con la interpretación "Sin presupuesto definido". |
| Hay reportes "sin sustento" | No entran al denominador. La interpretación de cobertura y de baches cubiertos lo indica: "No incluye N reportes excluidos por falta de sustento". |
| No hay ejecución ETL | Tasa de calidad `null` ("No disponible"), para no dar a entender una calidad del 0 %. |
| Reporte sin colonia | El ETL intenta imputarla (regla 6). Si no lo logra, el reporte no entra al top 5 de concentración y se reporta aparte en `detalle.sin_colonia` ("N reportes sin colonia asignada"), con su % sobre el total rankeado. |

## Aviso de ETL desactualizado

El ranking usa la "foto" de la última ejecución del ETL. En `meta` se agrega:

- `reportes_nuevos_desde_etl`: número de reportes **activos** con `created_at` o `updated_at`
  posterior al inicio (`iniciado_at`) de la ejecución usada, o cuyo análisis IA
  (`reporte_ai_analisis.updated_at`) cambió después. Un cambio de estado también cuenta, porque el
  ETL guardó el estado anterior.

**Por qué `updated_at` y no `historial_estados`:** el historial solo registra cambios de estado y no
detectaría reportes nuevos, recálculos de score ni nuevos análisis IA. Se revisó que ningún proceso
escriba en `reportes` sin un cambio real: todas las escrituras pasan por Eloquent `update()`, que
solo ejecuta el `UPDATE` cuando algún atributo cambió. No hay `$touches` entre modelos ni updates
directos con `DB::table('reportes')`. El análisis IA se cuenta aparte porque un re-análisis puede
cambiar severidad, confianza o área sin cambiar el score del reporte.
- `etl_desactualizado`: `true` si ese número es mayor que 0.

El conteo es global (no depende de los filtros), porque mide qué tan actualizado está el ETL en
conjunto. En la interfaz aparece el banner *"Hay N reportes nuevos desde el último ETL"* con un
botón para volver a correrlo.

## Pruebas

`tests/Feature/Dss/IndicadoresTest.php` verifica cada indicador con datos conocidos:
7 baches en 6 colonias, con media de 20.7 días, mediana de 20 días, concentración del 85.7 %,
costo total de $10,020 y calidad del 80 %. También prueba los casos de presupuesto 0, presupuesto
total, sin reportes y sin ETL, y la aparición del aviso al crear o modificar un reporte después del ETL.
