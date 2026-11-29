// Módulo DSS (Proyecto Integrador DSTD): referencia para clasificar la severidad de un bache.
import { useEffect } from 'react'
import { X } from 'lucide-react'

const FUENTE_FAA = 'https://faapaveair.faa.gov/Help/Documents/levelsofseverityforpotholes.htm'
const FUENTE_UFC = 'https://buildingcriteria1.tpub.com/ufc_3_270_08/ufc_3_270_080082.htm'

const TABLA = [
  { prof: '13–25 mm',  celdas: ['Baja', 'Baja', 'Media'] },
  { prof: '>25–50 mm', celdas: ['Baja', 'Media', 'Alta'] },
  { prof: '>50 mm',    celdas: ['Media', 'Media', 'Alta'] },
]

const COLOR = { Baja: '#276749', Media: '#B7791F', Alta: '#9D2449' }

const th = { padding: '8px 10px', borderBottom: '2px solid var(--border)', fontSize: 10, fontWeight: 900, color: 'var(--text-muted)', textTransform: 'uppercase', textAlign: 'center' }
const td = { padding: '9px 10px', borderBottom: '1px solid var(--border)', fontSize: 12, textAlign: 'center' }

export default function PanelSeveridad({ onCerrar }) {
  useEffect(() => {
    const esc = e => e.key === 'Escape' && onCerrar()
    window.addEventListener('keydown', esc)
    return () => window.removeEventListener('keydown', esc)
  }, [onCerrar])

  return (
    // Mismo z-index y posicionamiento que PanelExplicacion: por encima del header (TopBar, zIndex 2000)
    <div onClick={onCerrar} style={{ position: 'fixed', inset: 0, background: 'rgba(15,23,42,0.45)', zIndex: 2100, display: 'flex', justifyContent: 'flex-end' }}>
      <aside onClick={e => e.stopPropagation()} role="dialog" aria-label="Cómo se clasifica la severidad" style={{
        width: 'min(560px, 100%)', height: '100%', overflowY: 'auto', background: 'var(--surface)',
        boxShadow: '-8px 0 24px rgba(0,0,0,0.15)', padding: '20px 18px',
      }}>
        <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'flex-start', gap: 12, marginBottom: 14 }}>
          <h3 style={{ margin: 0, fontSize: 16, fontWeight: 900, color: 'var(--text-primary)' }}>¿Cómo se clasifica la severidad?</h3>
          <button onClick={onCerrar} aria-label="Cerrar" style={{ border: '1px solid var(--border)', background: 'transparent', borderRadius: 8, padding: 6, cursor: 'pointer', color: 'var(--text-secondary)' }}>
            <X size={16} />
          </button>
        </div>

        <h4 style={{ margin: '0 0 6px', fontSize: 12, fontWeight: 900, color: 'var(--text-primary)' }}>Referencia: ASTM D6433 · deterioro «Potholes»</h4>
        <p style={{ margin: '0 0 10px', fontSize: 12, color: 'var(--text-secondary)', lineHeight: 1.5 }}>
          La norma ASTM D6433 (<em>Standard Practice for Roads and Parking Lots Pavement Condition Index Surveys</em>)
          clasifica un bache según su profundidad máxima y su diámetro promedio:
        </p>
        <div style={{ overflowX: 'auto', marginBottom: 10 }}>
          <table style={{ width: '100%', borderCollapse: 'collapse' }}>
            <thead>
              <tr>
                <th style={{ ...th, textAlign: 'left' }}>Profundidad máx.</th>
                <th style={th}>Ø 100–200 mm</th>
                <th style={th}>Ø 200–450 mm</th>
                <th style={th}>Ø 450–750 mm</th>
              </tr>
            </thead>
            <tbody>
              {TABLA.map(f => (
                <tr key={f.prof}>
                  <td style={{ ...td, textAlign: 'left', fontWeight: 800, color: 'var(--text-primary)' }}>{f.prof}</td>
                  {f.celdas.map((c, i) => <td key={i} style={{ ...td, fontWeight: 800, color: COLOR[c] }}>{c}</td>)}
                </tr>
              ))}
            </tbody>
          </table>
        </div>
        <p style={{ margin: '0 0 16px', fontSize: 11, color: 'var(--text-muted)', lineHeight: 1.5 }}>
          Baches de más de 750 mm (30 in) de diámetro: se mide el área y se divide entre 5 ft² (≈ 0.46 m²) para
          obtener el número de baches equivalentes; con profundidad ≤ 25 mm (1 in) son de severidad media y con más
          de 25 mm, alta (UFC 3-270-08, Apéndice B).
          Por ejemplo, un bache de 1.2 m² equivale a unos 2.6 baches.
        </p>

        <h4 style={{ margin: '0 0 6px', fontSize: 12, fontWeight: 900, color: 'var(--text-primary)' }}>Cómo la aplica BachesITO hoy</h4>
        <ul style={{ margin: '0 0 16px', paddingLeft: 18, fontSize: 12, color: 'var(--text-secondary)', lineHeight: 1.6 }}>
          <li>La severidad (baja, media, alta) la asigna el <strong>análisis IA de la foto</strong>; el ciudadano no la elige.</li>
          <li>La IA usa una regla propia: <em>alta</em> si el bache es profundo (&gt; 10 cm) o grande (&gt; 0.5 m²); <em>media</em> si es moderado; <em>baja</em> si es una grieta o daño menor. <strong>Todavía no aplica la tabla ASTM.</strong></li>
          <li>La IA estima profundidad (cm) y área (m²), pero no el diámetro. El diámetro equivalente se puede derivar como d = 2·√(área/π).</li>
          <li>En el TOPSIS: alta = 1.00, media = 0.60, baja = 0.20; sin análisis IA confiable el reporte queda «sin sustento».</li>
        </ul>

        <p style={{ margin: 0, fontSize: 11, color: 'var(--text-muted)' }}>
          Fuente: ASTM D6433, deterioro «Potholes». Fuentes públicas que la reproducen:{' '}
          <a href={FUENTE_FAA} target="_blank" rel="noopener noreferrer" style={{ color: 'var(--primary)', fontWeight: 800 }}>FAA PAVEAIR ↗</a>
          {' · '}
          <a href={FUENTE_UFC} target="_blank" rel="noopener noreferrer" style={{ color: 'var(--primary)', fontWeight: 800 }}>UFC 3-270-08, Apéndice B ↗</a>
        </p>
      </aside>
    </div>
  )
}
