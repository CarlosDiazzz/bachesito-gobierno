// Módulo DSS (Proyecto Integrador DSTD): pesos del escenario "Personalizado".
// 5 sliders de 0 a 100 en pasos de 5; "Recalcular" solo con suma exacta de 100.
import { RotateCcw, RefreshCw } from 'lucide-react'

export const CRITERIOS_PESO = [
  { key: 'severidad',      label: 'Severidad',        color: '#9D2449' },
  { key: 'tipo_via',       label: 'Tipo de vía',      color: '#C05621' },
  { key: 'dias_pendiente', label: 'Días pendientes',  color: '#B7791F' },
  { key: 'densidad_zona',  label: 'Densidad de zona', color: '#6B46C1' },
  { key: 'score_ia',       label: 'Score IA',         color: '#2B6CB0' },
]

export const PESOS_POR_ESCENARIO = {
  equilibrado: { severidad: 30, tipo_via: 25, dias_pendiente: 20, densidad_zona: 15, score_ia: 10 },
  rezago:      { severidad: 25, tipo_via: 15, dias_pendiente: 40, densidad_zona: 15, score_ia: 5 },
}

export const ESCENARIO_NOMBRE = { equilibrado: 'Atención equilibrada', rezago: 'Reducción del rezago', personalizado: 'Personalizado' }

export const sumaPesos = pesos => Object.values(pesos).reduce((t, p) => t + Number(p || 0), 0)

const btn = {
  display: 'flex', alignItems: 'center', gap: 6, padding: '9px 14px', borderRadius: 8,
  fontSize: 11, fontWeight: 800,
}

export default function PanelPesos({ pesos, onCambiar, onRecalcular, onRestablecer, escenarioBase, aplicados, loading }) {
  const suma = sumaPesos(pesos)
  const valida = suma === 100
  const sinCambios = aplicados && CRITERIOS_PESO.every(({ key }) => Number(aplicados[key]) === Number(pesos[key]))

  return (
    <div style={{ background: 'var(--surface)', border: '1px solid var(--primary)', borderRadius: 12, padding: 18, marginBottom: 24 }}>
      <div style={{ display: 'flex', justifyContent: 'space-between', gap: 12, alignItems: 'flex-start', marginBottom: 14, flexWrap: 'wrap' }}>
        <div>
          <h3 style={{ margin: '0 0 3px', fontSize: 14, fontWeight: 900, color: 'var(--text-primary)' }}>Pesos personalizados</h3>
          <p style={{ margin: 0, fontSize: 11, color: 'var(--text-muted)' }}>
            Ajusta la importancia de cada criterio. Parten de «{ESCENARIO_NOMBRE[escenarioBase]}» y deben sumar 100 %.
          </p>
        </div>
        <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
          <button type="button" onClick={onRestablecer} style={{ ...btn, border: '1px solid var(--border)', background: 'transparent', color: 'var(--text-secondary)', cursor: 'pointer' }}>
            <RotateCcw size={13} /> Restablecer
          </button>
          <button type="button" onClick={onRecalcular} disabled={!valida || loading || sinCambios}
            title={!valida ? 'Los pesos deben sumar 100 %' : sinCambios ? 'Estos pesos ya están aplicados' : ''}
            style={{ ...btn, border: 'none', background: 'var(--primary)', color: 'white',
              cursor: !valida || loading || sinCambios ? 'not-allowed' : 'pointer', opacity: !valida || loading || sinCambios ? 0.45 : 1 }}>
            <RefreshCw size={13} style={{ animation: loading ? 'spin 0.8s linear infinite' : 'none' }} /> Recalcular
          </button>
        </div>
      </div>

      <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(180px, 1fr))', gap: 16 }}>
        {CRITERIOS_PESO.map(({ key, label, color }) => (
          <label key={key} style={{ display: 'flex', flexDirection: 'column', gap: 7, fontSize: 10, fontWeight: 800, color: 'var(--text-muted)', textTransform: 'uppercase' }}>
            <span style={{ display: 'flex', justifyContent: 'space-between', gap: 8 }}>
              <span>{label}</span>
              <span style={{ color, fontSize: 12 }}>{pesos[key]} %</span>
            </span>
            <input type="range" min="0" max="100" step="5" value={pesos[key]}
              onChange={e => onCambiar(key, Number(e.target.value))}
              aria-label={`Peso de ${label}`}
              style={{ accentColor: color, cursor: 'pointer' }} />
          </label>
        ))}
      </div>

      <div style={{ display: 'flex', justifyContent: 'space-between', gap: 12, flexWrap: 'wrap', alignItems: 'center',
        marginTop: 14, paddingTop: 10, borderTop: '1px solid var(--border)', fontSize: 11 }}>
        <span style={{ color: 'var(--text-muted)' }}>
          Suma: <strong style={{ color: valida ? '#276749' : '#9D2449', fontSize: 13 }}>{suma} %</strong>
        </span>
        {!valida && (
          <span role="alert" style={{ color: '#9D2449', fontWeight: 800 }}>
            Los pesos deben sumar 100 % (actual: {suma} %)
          </span>
        )}
        {valida && !sinCambios && <span style={{ color: 'var(--text-muted)' }}>Pulsa «Recalcular» para aplicar estos pesos.</span>}
      </div>
    </div>
  )
}
