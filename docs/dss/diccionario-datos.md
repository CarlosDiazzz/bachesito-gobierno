# Diccionario de datos: módulo DSS

> Proyecto Integrador · Desarrollo de Software para la Toma de Decisiones (DSTD)

Variables que alimentan el análisis multicriterio **TOPSIS**, más los atributos de ubicación.
Los valores transformados se guardan en la tabla `dss_reportes_limpios` después de cada
ejecución del ETL (`php artisan dss:etl`).

## Variables

| Nombre | Tipo de dato | Fuente | Significado | Rango / valores válidos | Regla de validación | Transformación en el ETL |
|---|---|---|---|---|---|---|
| `severidad` | `float` | `reporte_ai_analisis.severidad_ia` | Gravedad del bache estimada por la IA a partir de la foto (ver [Severidad: referencia ASTM D6433](#severidad-referencia-astm-d6433)) | Origen: `alta`, `media`, `baja`, `NULL`. Transformado: 0.10 – 1.00 | Si no hay análisis IA o la confianza es < 0.5, el registro se **marca** con `datos_suficientes = false` (regla 4) | `alta`→1.00, `media`→0.60, `baja`→0.20, nulo→0.10 (misma escala que `TopsisService`) |
| `tipo_via` | `float` | `reportes.tipo_via`; si es nulo, `calles.tipo` vía `reportes.calle_id` | Importancia de la vía donde está el bache | Origen: `carretera`, `avenida_principal`, `boulevard`, `calle_secundaria`, `callejon`, `privada`. Transformado: 0.20 – 1.00 | Si es nulo se **imputa** (regla 3) | `carretera`→1.00, `avenida_principal`→0.90, `boulevard`→0.80, `calle_secundaria`→0.50, `callejon`→0.20, otro (`privada`)→0.30 |
| `numero_exterior` | `string` nullable | `reportes.numero_exterior` | Número del domicilio o referencia exterior del bache | Texto libre; también puede ser `S/N` | Vacío, `S/N`, `sin número` o `N/A` se **marca** como `campo_faltante` | Se conserva el valor original; el reporte queda con `datos_suficientes = false` |
| `nombre_via` | `string` nullable | `reportes.nombre_via` | Nombre de la calle o avenida reportada | Texto libre | Vacío o `Sin nombre` se **marca** como `campo_faltante` | Se conserva el valor original; el reporte queda con `datos_suficientes = false` |
| `dias_pendiente` | `int` | Cálculo: días entre `reportes.fecha_reporte` y el momento de la ejecución | Antigüedad del reporte sin atender | ≥ 1 | `fecha_reporte` no puede ser nula ni futura; si lo es, el registro se **descarta** (regla 5) | `max(floor(días), 1)` |
| `densidad_zona` | `int` | Cálculo: reportes limpios a ≤ 200 m (haversine) | Concentración de baches en la zona | ≥ 1 | Se calcula **después** de fusionar duplicados para no inflar la densidad | `1 + número de otros reportes limpios a ≤ 200 m` |
| `score_ia` | `float` | `reportes.score_prioridad` | Puntaje de prioridad calculado por `ScoreService` | 0 – 100 | Ninguna (nulo → 0) | Copia directa; nulo → 0 |
| `colonia_id` | `int` (FK) | `reportes.colonia_id` → `colonias.id`; si es nulo, `calles.colonia_id` (vía `reportes.calle_id`) o la colonia del reporte limpio más cercano | Colonia del reporte, para agregación por zona y concentración | ID existente o `NULL` ("Sin colonia") | Si es nula, se registra `campo_faltante` (regla 6) | Copia directa; si falta, se **imputa** por calle o por vecino a ≤ 200 m; si no es posible, queda `NULL` y se **marca** |
| `latitud` | `decimal(10,7)` | `reportes.latitud` | Latitud WGS84 | 16.90 – 17.25 | Fuera de rango o nula → **descartado** (regla 1) | Copia directa |
| `longitud` | `decimal(10,7)` | `reportes.longitud` | Longitud WGS84 | -96.95 – -96.50 | Fuera de rango o nula → **descartado** (regla 1) | Copia directa |

### Atributos adicionales de `dss_reportes_limpios`

| Nombre | Tipo | Significado |
|---|---|---|
| `num_reportes_fusionados` | `int` | 1 + número de duplicados fusionados en este reporte (regla 2). Sirve como evidencia de recurrencia ciudadana. |
| `datos_suficientes` | `bool` | `false` si el análisis IA falta/no es confiable o si falta número exterior, nombre de vía o colonia. |
| `ejecucion_id` | FK | Ejecución del ETL que generó el registro (`dss_etl_ejecuciones`). |

## Severidad: referencia ASTM D6433

**Cómo se asigna hoy.** La severidad (`baja`, `media`, `alta`) la asigna el **análisis IA de la
foto** (`AiService`, modelo GPT-4o). El ciudadano no la elige, y no hay una regla en el backend que
la calcule a partir de medidas. El prompt de la IA usa criterios propios:

- `alta`: bache profundo (> 10 cm), grande (> 0.5 m²), peligro inmediato para vehículos.
- `media`: bache moderado, inconveniente pero transitable con precaución.
- `baja`: grieta o hundimiento menor, daño cosmético o incipiente.

Si no hay análisis IA, `ScoreService` asume `media` para su puntaje y el ETL marca el reporte como
"sin sustento" (regla 4), así que no entra al TOPSIS.

**Datos disponibles.** La IA estima `profundidad_estimada_cm` y `area_estimada_m2`, pero **no el
diámetro**. En la base de demostración, 19 de 39 análisis traen ambas medidas; los reportes
simulados `SIM-` no traen ninguna.

**Referencia.** ASTM D6433, *Standard Practice for Roads and Parking Lots Pavement Condition Index
Surveys*, deterioro **Potholes**. La severidad depende de la profundidad máxima y del diámetro
promedio:

| Profundidad máx. | Diámetro 100–200 mm | 200–450 mm | 450–750 mm |
|---|---|---|---|
| 13–25 mm | Baja | Baja | Media |
| > 25–50 mm | Baja | Media | Alta |
| > 50 mm | Media | Media | Alta |

Para baches de **más de 750 mm (30 in) de diámetro**, se mide el área y se divide entre **5 ft²
(≈ 0.46 m²)** para obtener el número de baches equivalentes. Con profundidad ≤ 25 mm (1 in) son de
severidad **media** y con más de 25 mm, **alta**. Fuente de esta regla: UFC 3-270-08, Apéndice B,
*Potholes* (<https://buildingcriteria1.tpub.com/ufc_3_270_08/ufc_3_270_080082.htm>).

Fuentes públicas que reproducen la tabla de ASTM D6433:
- FAA PAVEAIR, *Levels of severity for potholes*: <https://faapaveair.faa.gov/Help/Documents/levelsofseverityforpotholes.htm>
- UFC 3-270-08, Apéndice B, *Potholes*: <https://buildingcriteria1.tpub.com/ufc_3_270_08/ufc_3_270_080082.htm>

**Propuesta para alinear la regla con ASTM (no implementada).**

1. **Unidades:** profundidad en mm = `profundidad_estimada_cm × 10`.
2. **Diámetro equivalente** a partir del área, suponiendo un bache circular:
   $d = 2\sqrt{A/\pi}$ (en m; × 1000 para mm).
3. **Clasificación** con la tabla:
   - Si d > 750 mm, aplicar la regla de baches grandes: número equivalente = área / 0.46 m²
     (5 ft²), severidad media con profundidad ≤ 25 mm y alta con más de 25 mm.
   - Si d < 100 mm o la profundidad es < 13 mm, el deterioro no se clasifica como *pothole* en la
     tabla y se conservaría la severidad de la IA.
4. **Dónde:** calcular `severidad_astm` en el ETL y registrar una anomalía cuando no coincida con
   `severidad_ia`, sin sobrescribirla. Así se puede comparar antes de decidir cuál usar en el TOPSIS.
   No se modifican los reportes existentes.

*Ejemplo con datos de la demo:* un análisis `baja` con 3 cm (30 mm) y 0.08 m² (d ≈ 319 mm) cae en
"> 25–50 mm × 200–450 mm", que según ASTM es **media**.

## Reglas de limpieza (6 reglas)

Los umbrales son constantes con nombre al inicio de `app/Services/Dss/EtlService.php`.

| # | Regla | Umbral / constante | Tipo de anomalía | Acción | Severidad |
|---|---|---|---|---|---|
| 1 | Coordenadas nulas o fuera de Oaxaca de Juárez | `ReporteController::OAXACA_BOUNDS` (lat 16.90 – 17.25, lng -96.95 – -96.50), la misma validación que usa el registro de reportes | `coordenada_fuera_rango` | `descartado` | error |
| 2 | Duplicados: dos reportes a menos de 15 m y con menos de 7 días de diferencia. Se conserva el más antiguo y se suma a su `num_reportes_fusionados` | `DISTANCIA_DUPLICADO_M = 15`, `DIAS_DUPLICADO = 7` | `duplicado` | `fusionado` | advertencia |
| 3 | `tipo_via` nulo. Se toma el tipo de la calle asociada; si no lo aporta, se imputa el valor por defecto | `TIPO_VIA_IMPUTADO = 'calle_secundaria'` | `tipo_via_faltante` | `imputado` | advertencia |
| 4 | Sin análisis IA o con confianza menor al umbral. La IA guarda la confianza en escala 0–100, así que se divide entre 100 antes de comparar | `UMBRAL_CONFIANZA = 0.5`, `ESCALA_CONFIANZA = 100` | `sin_analisis_ia` | `marcado` (`datos_suficientes = false`) | advertencia |
| 5a | `fecha_reporte` en el futuro (o nula → `campo_faltante`) | Fecha y hora de inicio de la ejecución | `fecha_invalida` / `campo_faltante` | `descartado` | error |
| 5b | `fecha_resolucion` anterior a `fecha_reporte` | — | `fecha_invalida` | `marcado` | advertencia |
| 6 | `colonia_id` nulo. Se imputa, en este orden: (a) la colonia de la calle asociada; (b) la colonia del reporte limpio más cercano dentro del radio. Solo se toman como referencia reportes con colonia original, no imputada en la misma ejecución, para no encadenar imputaciones. Si ninguna aplica, queda como "Sin colonia" | `RADIO_IMPUTACION_COLONIA_M = 200` | `campo_faltante` (campo `colonia_id`) | `imputado` / `marcado` | advertencia |

| 7 | Falta `numero_exterior` o `nombre_via` (incluye `S/N`, `sin número`, `N/A` y `Sin nombre`) | — | `campo_faltante` | `marcado` (`datos_suficientes = false`) | advertencia |

**Orden de aplicación:** primero las reglas que descartan (1 y 5a). Un registro descartado ya no
pasa por las demás reglas. Después se deduplica (2) y al final se imputa o se marca (3, 4, 5b, 6 y 7).
La imputación de colonia solo se escribe en `dss_reportes_limpios.colonia_id`; la tabla `reportes`
no se modifica.
Un registro puede acumular varias advertencias, pero cuenta una sola vez en
`registros_con_advertencia`.

**Métricas de calidad:**
`registros_leidos = cargados + descartados + fusionados`
`tasa de calidad = cargados / leídos × 100`
