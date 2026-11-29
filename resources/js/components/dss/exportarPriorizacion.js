// Módulo DSS (Proyecto Integrador DSTD): exportación a Excel de la pantalla de Priorización.
// Exporta exactamente lo que se está viendo (escenario, pesos, filtros y presupuesto) con
// las hojas Ranking, Sin sustento, Indicadores, Parámetros y Anomalías ETL.
import { api } from '../../lib/api'
import { descargarLibroExcel } from '../../lib/exportExcel'

const MONEDA = '[$$-es-MX]#,##0.00'
const PORCENTAJE = '0.0%'

const CRITERIO_LABEL = {
  severidad: 'Severidad',
  tipo_via: 'Tipo de vía',
  dias_pendiente: 'Días pendientes',
  densidad_zona: 'Densidad de zona',
  score_ia: 'Score IA',
}

const FILTRO_LABEL = {
  buscar: 'Búsqueda',
  colonia: 'Colonia',
  colonia_id: 'Colonia (id)',
  estado: 'Estado',
  severidad: 'Severidad',
  dias_min: 'Días mínimos pendientes',
}

const DECISION_LABEL = { recomendado: 'Recomendado', en_espera: 'En espera' }

const ACCION_LABEL = { descartado: 'Descartado', fusionado: 'Fusionado', imputado: 'Imputado', marcado: 'Marcado' }

/** Fecha local AAAA-MM-DD (no UTC) para el nombre del archivo. */
function fechaLocal(d = new Date()) {
  const dos = n => String(n).padStart(2, '0')
  return `${d.getFullYear()}-${dos(d.getMonth() + 1)}-${dos(d.getDate())}`
}

function direccion(r) {
  return [r.nombre_via, r.numero_exterior].filter(Boolean).join(' ') || '—'
}

/** Todas las anomalías de la ejecución usada (la API pagina de 100 en 100). */
async function obtenerAnomalias(ejecucionId) {
  if (!ejecucionId) return []
  const todas = []
  let pagina = 1
  let ultima = 1
  do {
    const data = await api.get(`/api/dss/etl/anomalias?ejecucion_id=${ejecucionId}&per_page=100&page=${pagina}`)
    todas.push(...(data.data ?? []))
    ultima = data.last_page ?? 1
    pagina += 1
  } while (pagina <= ultima)
  return todas
}

export async function exportarPriorizacion({ ranking, sinSustento, indicadores, meta, filtros, usuario }) {
  const escenario = meta?.escenario ?? 'equilibrado'
  const pesosPct = meta?.pesos_porcentaje ?? {}
  const costos = meta?.parametros_costo?.detalle ?? {}
  const anomalias = await obtenerAnomalias(meta?.ejecucion_etl_id)

  // 1. Ranking
  const filasRanking = ranking.map(r => ({
    posicion: r.rank,
    folio: r.folio,
    direccion: direccion(r),
    colonia: r.colonia_dss ?? r.colonia ?? '—',
    imputada: r.colonia_imputada ? 'Sí' : 'No',
    estado: r.estado,
    severidad: r.ai_severidad ?? '—',
    severidad_crit: Number(r.criterios?.severidad ?? 0),
    tipo_via: Number(r.criterios?.tipo_via ?? 0),
    dias: Number(r.criterios?.dias_pendiente ?? 0),
    densidad: Number(r.criterios?.densidad_zona ?? 0),
    score_ia: Number(r.criterios?.score_ia ?? 0),
    topsis: Number(r.topsis_score ?? 0),
    costo: r.costo_estimado ?? null,
    decision: DECISION_LABEL[r.decision] ?? 'Sin presupuesto',
    explicacion: r.explicacion?.frase ?? '',
  }))

  // 3. Indicadores: los porcentajes se guardan como fracción para el formato de porcentaje
  const filasIndicadores = (indicadores ?? []).map(i => ({
    nombre: i.nombre,
    valor: i.valor === null || i.valor === undefined ? null : (i.unidad === '%' ? i.valor / 100 : i.valor),
    unidad: i.unidad,
    formula: i.formula,
    fuente: i.fuente,
    interpretacion: i.interpretacion,
  }))

  // 4. Parámetros
  const filtrosActivos = Object.entries(filtros ?? {}).filter(([, v]) => v !== '' && v !== null && v !== undefined)
  const p = (parametro, valor, formato = null, extra = {}) => ({ parametro, valor, formato, ...extra })
  const filasParametros = [
    p('Fecha de generación', new Date(), 'dd/mm/yyyy hh:mm'),
    p('Usuario', usuario ?? '—'),
    p('Escenario', meta?.escenarios?.[escenario]?.nombre ?? escenario),
    ...(escenario === 'personalizado' ? [p('Escenario base de los pesos', meta?.escenarios?.[meta?.escenario_base]?.nombre ?? meta?.escenario_base)] : []),
    ...Object.entries(CRITERIO_LABEL).map(([k, label]) => p(`Peso · ${label}`, (pesosPct[k] ?? 0) / 100, PORCENTAJE)),
    ...(filtrosActivos.length
      ? filtrosActivos.map(([k, v]) => p(`Filtro · ${FILTRO_LABEL[k] ?? k}`, String(v)))
      : [p('Filtros', 'Sin filtros')]),
    p('Reportes mostrados', `${meta?.total ?? ranking.length} de ${meta?.total_con_sustento ?? '—'} reportes con sustento`),
    p('Presupuesto', meta?.presupuesto ?? 'Sin presupuesto definido', meta?.presupuesto != null ? MONEDA : null),
    p('Origen del presupuesto', meta?.presupuesto_origen === 'parametro' ? 'Capturado en pantalla' : meta?.presupuesto_origen === 'presupuestos_mes' ? 'Disponible del mes (tabla presupuestos)' : '—'),
    p('Costo de recomendados', meta?.costo_recomendados ?? 0, MONEDA),
    p('Saldo restante', meta?.saldo_restante ?? null, MONEDA),
    p('Fuente de datos', meta?.fuente === 'dss_reportes_limpios' ? 'Datos limpios del ETL' : 'Reportes sin ETL'),
    p('Ejecución ETL usada', meta?.ejecucion_etl_id ? `#${meta.ejecucion_etl_id}` : '—'),
    p('Fecha de la ejecución ETL', meta?.ejecucion_etl_at ? new Date(meta.ejecucion_etl_at) : '—', meta?.ejecucion_etl_at ? 'dd/mm/yyyy hh:mm' : null),
    p('costo_m2', costos.costo_m2?.valor ?? meta?.parametros_costo?.costo_m2 ?? null, MONEDA),
    p('Fuente de costo_m2', costos.costo_m2?.fuente ?? meta?.parametros_costo?.fuente_costo_m2?.descripcion ?? '—'),
    p('URL de la fuente de costo_m2', costos.costo_m2?.fuente_url ?? meta?.parametros_costo?.fuente_costo_m2?.url ?? '—', null,
      { url: costos.costo_m2?.fuente_url ?? meta?.parametros_costo?.fuente_costo_m2?.url }),
    p('costo_fijo_movilizacion', costos.costo_fijo_movilizacion?.valor ?? meta?.parametros_costo?.costo_fijo_movilizacion ?? 0, MONEDA),
    p('Fuente de costo_fijo_movilizacion', costos.costo_fijo_movilizacion?.fuente ?? '—'),
    p('area_default_m2', costos.area_default_m2?.valor ?? meta?.parametros_costo?.area_default_m2 ?? null, '0.00 "m²"'),
    p('Nota', 'Los datos con folio SIM- son simulados (DatosSuciosSeeder) para demostrar las reglas del ETL.'),
    p('Nota', 'Los filtros se aplican antes de normalizar: el score TOPSIS compara solo los reportes filtrados.'),
  ]

  // 5. Anomalías ETL de la ejecución usada
  const filasAnomalias = anomalias.map(a => ({
    folio: a.folio ?? '—',
    tipo: a.tipo_anomalia,
    campo: a.campo ?? '—',
    valor: a.valor_original ?? 'nulo',
    accion: ACCION_LABEL[a.accion_tomada] ?? a.accion_tomada,
    severidad: a.severidad,
    regla: a.regla_aplicada,
  }))

  await descargarLibroExcel({
    filename: `bachesito_priorizacion_${escenario}_${fechaLocal()}.xlsx`,
    summary: null,
    sheets: [
      {
        name: 'Ranking',
        title: 'Ranking TOPSIS',
        subtitle: `${meta?.escenarios?.[escenario]?.nombre ?? escenario} · ${filasRanking.length} reportes · Pesos: ${Object.entries(CRITERIO_LABEL).map(([k, l]) => `${l} ${pesosPct[k] ?? 0} %`).join(' · ')}`,
        note: 'Criterios crudos tal como entran a la matriz TOPSIS. Colonia imputada = asignada por el ETL (regla 6).',
        autoWidth: true,
        columns: [
          { key: 'posicion', header: 'Posición', numberFormat: '0' },
          { key: 'folio', header: 'Folio' },
          { key: 'direccion', header: 'Dirección', maxWidth: 40 },
          { key: 'colonia', header: 'Colonia', maxWidth: 30 },
          { key: 'imputada', header: 'Colonia imputada' },
          { key: 'estado', header: 'Estado' },
          { key: 'severidad', header: 'Severidad' },
          { key: 'severidad_crit', header: 'Crit. severidad', numberFormat: '0.00' },
          { key: 'tipo_via', header: 'Crit. tipo de vía', numberFormat: '0.00' },
          { key: 'dias', header: 'Crit. días pendientes', numberFormat: '0' },
          { key: 'densidad', header: 'Crit. densidad de zona', numberFormat: '0' },
          { key: 'score_ia', header: 'Crit. score IA', numberFormat: '0.0' },
          { key: 'topsis', header: 'Score TOPSIS', numberFormat: '0.0' },
          { key: 'costo', header: 'Costo estimado', numberFormat: MONEDA },
          { key: 'decision', header: 'Decisión' },
          { key: 'explicacion', header: 'Explicación', maxWidth: 70 },
        ],
        rows: filasRanking,
      },
      {
        name: 'Sin sustento',
        title: 'Reportes sin sustento para recomendar',
        subtitle: 'No entran al cálculo TOPSIS porque el ETL marcó datos insuficientes.',
        autoWidth: true,
        columns: [
          { key: 'folio', header: 'Folio' },
          { key: 'direccion', header: 'Dirección', maxWidth: 40 },
          { key: 'colonia', header: 'Colonia', maxWidth: 30 },
          { key: 'motivo', header: 'Motivo', maxWidth: 80 },
        ],
        rows: (sinSustento ?? []).map(s => ({ folio: s.folio, direccion: s.nombre_via ?? '—', colonia: s.colonia ?? '—', motivo: s.motivo })),
      },
      {
        name: 'Indicadores',
        title: 'Indicadores de decisión',
        subtitle: 'Calculados sobre el mismo ranking (escenario, filtros y presupuesto actuales).',
        autoWidth: true,
        columns: [
          { key: 'nombre', header: 'Indicador' },
          { key: 'valor', header: 'Valor' },
          { key: 'unidad', header: 'Unidad' },
          { key: 'formula', header: 'Fórmula', maxWidth: 60 },
          { key: 'fuente', header: 'Fuente', maxWidth: 50 },
          { key: 'interpretacion', header: 'Interpretación', maxWidth: 70 },
        ],
        rows: filasIndicadores,
        rowStyle: (excelRow, row) => {
          excelRow.getCell(2).numFmt = row.unidad === '%' ? PORCENTAJE : '0.0'
        },
      },
      {
        name: 'Parámetros',
        title: 'Parámetros de la exportación',
        subtitle: 'Escenario, pesos, filtros, presupuesto, ejecución ETL y costos usados en este cálculo.',
        autoWidth: true,
        columns: [
          { key: 'parametro', header: 'Parámetro' },
          { key: 'valor', header: 'Valor', maxWidth: 90 },
        ],
        rows: filasParametros,
        rowStyle: (excelRow, row) => {
          const celda = excelRow.getCell(2)
          if (row.formato) celda.numFmt = row.formato
          if (row.url) {
            celda.value = { text: row.url, hyperlink: row.url }
            celda.font = { name: 'Aptos', size: 10, color: { argb: 'FF2B6CB0' }, underline: true }
          }
        },
      },
      {
        name: 'Anomalías ETL',
        title: `Anomalías de la ejecución ETL ${meta?.ejecucion_etl_id ? '#' + meta.ejecucion_etl_id : ''}`,
        subtitle: 'Problemas de calidad detectados por el ETL y la acción tomada en cada uno.',
        autoWidth: true,
        columns: [
          { key: 'folio', header: 'Folio' },
          { key: 'tipo', header: 'Tipo de anomalía' },
          { key: 'campo', header: 'Campo', maxWidth: 30 },
          { key: 'valor', header: 'Valor original', maxWidth: 40 },
          { key: 'accion', header: 'Acción' },
          { key: 'severidad', header: 'Severidad' },
          { key: 'regla', header: 'Regla aplicada', maxWidth: 80 },
        ],
        rows: filasAnomalias,
      },
    ],
  })
}
