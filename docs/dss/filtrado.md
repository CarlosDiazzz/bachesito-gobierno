# Proceso de filtrado: de los reportes al ranking

> Proyecto Integrador · Desarrollo de Software para la Toma de Decisiones (DSTD)

Este documento explica qué reportes llegan al ranking TOPSIS, cuáles se quedan fuera y en qué
etapa. Implementación: `EtlService` (etapas 1–3), `TopsisService::rankear()` (etapas 4–6) y
`RecomendacionService` (etapa 7).

## 1. Embudo con los datos de la última ejecución

Ejecución ETL **#5** (29 nov 2026) sobre la base de demostración: reportes de `DemoDataSeeder`,
reportes reales capturados en la app y los 20 simulados de `DatosSuciosSeeder`. El filtro de
ejemplo es **colonia = Centro Histórico** y el presupuesto es de **$1,000**.

```mermaid
flowchart TD
    A["Reportes en la BD<br/><b>40</b>"] -->|"− 3 en estado no activo<br/>(1 rechazado, 2 resueltos)"| B
    B["Reportes activos leídos por el ETL<br/><b>37</b>"] -->|"− 6 descartados<br/>(4 coordenadas, 2 fechas futuras)<br/>− 2 fusionados (duplicados)"| C
    C["Cargados en dss_reportes_limpios<br/><b>29</b>"] -->|"− 2 sin sustento<br/>(sin análisis IA o confianza &lt; 0.5)"| D
    D["Con sustento: entran al TOPSIS<br/><b>27</b>"] -->|"filtro de la pantalla<br/>colonia = Centro Histórico"| E
    E["Después de filtros: se normaliza y rankea<br/><b>8</b>"] -->|"greedy por presupuesto<br/>$1,000"| F
    F["Recomendados<br/><b>4</b>"]
```

Sin filtros, los 27 reportes con sustento cuestan $7,596.41 en total (área × $493.27). Con $3,000 se
recomiendan 9, y con $10,000 alcanza para los 27.

La pantalla muestra la relación entre las etapas 4 y 5 como **"Mostrando N de M reportes con
sustento"** (`meta.total` y `meta.total_con_sustento`).

## 2. Criterios de inclusión y exclusión

| # | Criterio | Se incluye | Se excluye | Por qué | Etapa |
|---|---|---|---|---|---|
| 1 | Estado del reporte | `pendiente`, `validado`, `asignado`, `en_proceso` | `rechazado`, `resuelto`, `cerrado` | Solo se priorizan baches que siguen sin reparar. Se revisa al extraer y otra vez al rankear, con el estado actual | Extracción del ETL y ranking |
| 2 | Coordenadas | Dentro de Oaxaca de Juárez (lat 16.90–17.25, lng −96.95 a −96.50) | Nulas, en 0,0 o fuera del municipio | Un punto fuera de la cobertura no se puede atender ni ubicar | ETL, regla 1 (descartado) |
| 3 | Fechas | `fecha_reporte` presente y no futura | Fecha nula o en el futuro | Sin fecha válida no se pueden calcular los días pendientes | ETL, regla 5a (descartado) |
| 3b | Fecha de resolución | Siempre (se marca si es anterior al reporte) | — | Es una inconsistencia, pero no impide priorizar | ETL, regla 5b (marcado) |
| 4 | Duplicados | El reporte más antiguo de cada grupo, con `num_reportes_fusionados` | Reportes a menos de 15 m y con menos de 7 días de diferencia del original | Es el mismo bache; contarlo dos veces inflaría su prioridad y la densidad | ETL, regla 2 (fusionado) |
| 5 | Análisis IA | Análisis con confianza ≥ 0.5 | Sin análisis IA o con confianza < 0.5 (`datos_suficientes = false`) | La severidad viene de la IA; un valor inventado movería las normas y los ideales de todos los demás baches | Ranking: lista "sin sustento" |
| 5b | Ubicación incompleta | Siempre: sin número exterior, sin nombre de vía o con colonia imputada | — | No son criterios del TOPSIS. Número exterior y nombre de vía quedan como anomalía **informativa** (no cuentan como advertencia; en la demo, los 29 cargados carecen de número exterior). La colonia faltante es **advertencia** (6 reportes) | ETL (marcado o imputado) |
| 6 | Filtros de la pantalla | Lo que coincide con colonia (incluida la imputada), estado, severidad, días mínimos (los del ETL) y búsqueda | Lo que no coincide | Permite decidir sobre un subconjunto: una colonia o un tipo de bache | Ranking, **antes de normalizar** |
| 7 | Presupuesto | Baches que caben en el saldo, en orden de ranking | Los que ya no caben: quedan "en espera" | El presupuesto es limitado; la regla greedy respeta el orden de prioridad | Recomendación |

## 3. Cómo afectan los filtros al score

TOPSIS es **relativo**: normaliza cada criterio con la norma de la columna,
$r_{ij} = x_{ij} / \sqrt{\sum_k x_{kj}^2}$, y compara cada bache con los ideales del conjunto.
Como los filtros se aplican **antes** de normalizar, cambian ese conjunto y, con él, las normas,
los ideales y el score de todos.

**Ejemplo real** (ejecución #5, escenario equilibrado). Es el mismo bache, con los mismos datos:

| `SIM-0004` · severidad 1.00 · tipo de vía 1.00 · 29 días · densidad 1 · score IA 50 | Sin filtros (27 reportes) | Colonia = Centro Histórico (8 reportes) |
|---|---:|---:|
| Posición | 15 de 27 | 4 de 8 |
| $D^+$ (distancia al ideal positivo) | 0.0577 | 0.1151 |
| $D^-$ (distancia al ideal negativo) | 0.0807 | 0.0744 |
| Score TOPSIS | **58.3** | **39.3** |

Con el filtro cambian las normas de cada criterio y los ideales. En Centro Histórico, 3 de los 8
reportes llevan más de 200 días pendientes, así que los 29 días de `SIM-0004` lo alejan más del ideal
positivo: $D^+$ casi se duplica y el score baja 19 puntos. Sube de posición (de 15 a 4) solo porque
compite contra menos reportes.

Para el mismo filtro, el primer lugar (`BCH-20067-20260501-0001`, Avenida Independencia) casi no
cambia: 92.8 sin filtro y 92.4 con filtro. Ya está cerca del ideal en los dos conjuntos.

**Consecuencias para leer los resultados:**
- Un score solo se puede comparar con otros del mismo conjunto (mismo escenario y mismos filtros).
- **El presupuesto completo se reparte entre los reportes filtrados.** Con el filtro de colonia,
  los $1,000 se asignan solo a Centro Histórico (4 recomendados de 8: $823.77 comprometidos).
- Los indicadores (cobertura, baches cubiertos, concentración, antigüedad) se calculan sobre los
  reportes filtrados. La lista "sin sustento" también se filtra.

Verificación automática: `tests/Feature/Dss/FiltrosTest.php` tiene un test por filtro y uno que
confirma que el mismo bache cambia de score con y sin filtro.
