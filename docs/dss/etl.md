# Proceso ETL: módulo DSS

> Proyecto Integrador · Desarrollo de Software para la Toma de Decisiones (DSTD)

El ETL prepara los datos de los reportes ciudadanos antes del análisis multicriterio TOPSIS.
**Solo lee** la tabla `reportes` (nunca la modifica) y escribe en las tablas `dss_*`.

Implementación: `app/Services/Dss/EtlService.php` (métodos `extraer()`, `transformar()` y `cargar()`).

## Flujo

```mermaid
flowchart LR
    R[(reportes<br/>+ reporte_ai_analisis<br/>+ colonias + calles)] --> E

    subgraph ETL [EtlService::ejecutar]
        E[Extraer<br/>reportes en estados activos:<br/>pendiente, validado,<br/>asignado, en_proceso]
        E --> T1{Regla 1: coordenadas<br/>Regla 5a: fecha futura}
        T1 -- inválido --> D[Descartado]
        T1 -- válido --> T2{Regla 2:<br/>duplicado &lt; 15 m<br/>y &lt; 7 días}
        T2 -- duplicado --> F[Fusionado en<br/>el más antiguo]
        T2 -- único --> T3[Regla 3: imputar tipo_via<br/>Regla 4: marcar IA insuficiente<br/>Regla 5b: marcar resolución inválida<br/>Regla 6: imputar colonia por calle<br/>o vecino ≤ 200 m, si no marcar]
        T3 --> C[Calcular criterios TOPSIS<br/>severidad, tipo_via, dias_pendiente,<br/>densidad_zona, score_ia]
        C --> L[Cargar<br/>transacción]
    end

    D --> A[(dss_etl_anomalias)]
    F --> A
    T3 -. advertencias .-> A
    L --> RL[(dss_reportes_limpios)]
    L --> EJ[(dss_etl_ejecuciones<br/>conteos y estado)]
```

Si ocurre un error, la transacción de carga se revierte, la ejecución queda como `fallido` y el
mensaje se guarda en `dss_etl_ejecuciones.mensaje_error` y en el log de Laravel.

## Cómo ejecutarlo

```bash
# 1. Crear las tablas dss_* (solo la primera vez)
php artisan migrate

# 2. (Opcional) Cargar datos sucios simulados para demostrar las reglas
php artisan db:seed --class=DatosSuciosSeeder

# 3. Ejecutar el ETL
php artisan dss:etl

# 4. Pruebas automatizadas de las reglas
php artisan test tests/Feature/Dss
```

También se puede ejecutar desde la interfaz: **Priorización → pestaña "Calidad de datos" →
Ejecutar ETL**, o por API:

| Método | Ruta | Descripción |
|---|---|---|
| `GET` | `/api/dss/etl/ultima` | Última ejecución con conteos por tipo de anomalía |
| `GET` | `/api/dss/etl/anomalias?ejecucion_id=&tipo=&severidad=` | Anomalías paginadas, con folio del reporte |
| `POST` | `/api/dss/etl/ejecutar` | Ejecuta el ETL y devuelve el resumen |

Todas requieren autenticación (`auth:sanctum`).

Cada ejecución crea un registro nuevo en `dss_etl_ejecuciones`. El historial de ejecuciones
anteriores se conserva.

## Datos simulados

`DatosSuciosSeeder` inserta 20 reportes marcados como simulados (folio `SIM-XXXX` y descripción que
empieza con `[DATO SIMULADO]`). No se incluye en `DatabaseSeeder`.

| Folios | Caso | Resultado esperado |
|---|---|---|
| SIM-0001 – 0004 | Reportes correctos (control) | Cargados sin anomalías |
| SIM-0005 – 0008 | Coordenadas en 0,0, en CDMX y fuera del límite municipal | Descartados |
| SIM-0009 – 0012 | Dos pares de duplicados (~5 m y ~8 m, 1–2 días de diferencia) | 0010 y 0012 fusionados |
| SIM-0013 – 0014 | `tipo_via` nulo (con calle avenida / sin calle) | Imputados (`avenida_principal` / `calle_secundaria`) |
| SIM-0015 – 0016 | Sin análisis IA / confianza 30 | Marcados, `datos_suficientes = false` |
| SIM-0017 – 0018 | Fecha de reporte futura | Descartados |
| SIM-0019 – 0020 | Resolución anterior al reporte | Marcados |

## Regla de ubicación incompleta

Además de las reglas anteriores, cada reporte conservado se revisa antes de calcular TOPSIS:

| Campo | Condición | Anomalía | Acción | Severidad |
|---|---|---|---|---|
| `numero_exterior` | Vacío, o capturado como `S/N`, `sin número` o `N/A` | `campo_faltante` | `marcado` | **informativo** |
| `nombre_via` | Vacío o capturado como `Sin nombre` | `campo_faltante` | `marcado` | **informativo** |
| `colonia_id` | Nulo (regla 6: se intenta imputar por calle o vecino) | `campo_faltante` | `imputado` / `marcado` | advertencia |

El reporte nunca se elimina por estos faltantes y **conserva `datos_suficientes = true`**: estos datos
no son criterios del TOPSIS, así que entra al ranking. Solo el análisis IA (regla 4) quita el sustento.

**Severidad "informativo".** El número exterior y el nombre de vía sirven para localizar el bache en
campo, pero no afectan el cálculo. Por eso sus anomalías:

- no cuentan en `registros_con_advertencia`: un reporte cuenta ahí solo si tiene al menos una anomalía
  de severidad `advertencia`;
- aparecen separadas por campo en la gráfica "Anomalías por tipo" de la pestaña Calidad de datos y en
  el comando (`campo_faltante · numero_exterior`, `· nombre_via`, `· colonia_id`);
- se pueden filtrar con la severidad "Informativo" en la tabla de anomalías y por campo en la API
  (`GET /api/dss/etl/anomalias?severidad=informativo&campo=numero_exterior`).

La colonia faltante sigue como **advertencia**, porque afecta la concentración por colonia.

## Regla 6: colonia faltante

Cuando `colonia_id` es nulo, el ETL intenta, en orden:

1. **Calle asociada:** si el reporte tiene `calle_id` y esa calle tiene colonia, se usa esa colonia.
2. **Vecino más cercano:** se busca el reporte limpio más cercano con colonia **original** a
   ≤ 200 m (`RADIO_IMPUTACION_COLONIA_M`). Las colonias imputadas en la misma ejecución no se usan
   como referencia, para no encadenar imputaciones.
3. **Sin referencia:** el reporte se carga con `colonia_id = NULL` ("Sin colonia") y la anomalía
   se registra como `marcado`.

En los casos 1 y 2 la acción es `imputado` y `regla_aplicada` indica de dónde salió la colonia.
La imputación solo vive en `dss_reportes_limpios`. En el indicador de concentración, "Sin colonia"
no compite en el top 5 y se reporta aparte.

## Ejemplo de salida real

Ejecución sobre la base de demostración: reportes de `DemoDataSeeder`, reportes reales capturados en
la app y los 20 simulados de `DatosSuciosSeeder`.

```text
$ php artisan dss:etl
Ejecutando ETL del módulo DSS…

Ejecución #7 · 2026-11-29 17:47:00
+---------------------------+--------+
| Métrica                   | Valor  |
+---------------------------+--------+
| Registros leídos          | 37     |
| Registros cargados        | 29     |
| Registros descartados     | 6      |
| Registros con advertencia | 12     |
| Tasa de calidad           | 78.4 % |
+---------------------------+--------+
+----------------------------------+----------+
| Tipo de anomalía                 | Cantidad |
+----------------------------------+----------+
| duplicado                        | 2        |
| coordenada_fuera_rango           | 4        |
| tipo_via_faltante                | 2        |
| sin_analisis_ia                  | 2        |
| fecha_invalida                   | 4        |
| campo_faltante · numero_exterior | 29       |
| campo_faltante · nombre_via      | 0        |
| campo_faltante · colonia_id      | 6        |
+----------------------------------+----------+
+-------------+-----------+
| Severidad   | Anomalías |
+-------------+-----------+
| error       | 6         |
| advertencia | 14        |
| informativo | 29        |
+-------------+-----------+
```

Lectura:
- De 37 reportes leídos, 6 se descartaron (4 por coordenadas y 2 por fecha futura) y 2 se
  fusionaron como duplicados, así que se cargaron 29 (37 − 6 − 2).
- **Ninguno de los 29 cargados tiene número exterior** (la columna es nueva y los reportes anteriores
  no lo capturaron). Son 29 anomalías **informativas**: no cuentan como advertencia ni quitan el
  sustento.
- **12 reportes con advertencia:** 6 sin colonia, 2 con tipo de vía imputado, 2 sin análisis IA
  suficiente y 2 con fecha de resolución anterior al reporte. Las 14 anomalías de severidad
  advertencia son esas 12 más los 2 duplicados fusionados, que no se cargan.
- Las 6 anomalías de colonia corresponden a reportes **reales** de la demo. Ninguno se pudo imputar:
  no tienen calle asociada y el reporte con colonia más cercano está a entre 258 m y 1.2 km. Por eso
  quedaron como "Sin colonia".
- Las demás anomalías provienen de los datos simulados (`SIM-`).
