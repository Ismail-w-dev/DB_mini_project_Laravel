import { FILIERES } from '../../lib/filieres.js'
import { t } from '../../lib/i18n.js'

const GROUND = 150
const OUTER = 44
const PITCH = 13

const sum = (rows, key) => rows.reduce((total, row) => total + row[key], 0)

function Arch({ years, height }) {
  const spring = GROUND - 10 - height
  return (
    <svg viewBox="0 0 100 150" aria-hidden="true">
      {years.map((year, index) => {
        const radius = OUTER - index * PITCH
        const d = `M${50 - radius} ${GROUND}V${spring}A${radius} ${radius} 0 0 1 ${50 + radius} ${spring}V${GROUND}`
        const ratio = year.total ? year.registered / year.total : 0
        return (
          <g key={year.niveau}>
            <path className="promo-track" d={d} />
            {ratio > 0 && <path className="promo-fill" d={d} pathLength="1" strokeDasharray={`${ratio} 1`} />}
          </g>
        )
      })}
    </svg>
  )
}

export default function PromotionArcade({ promotions, selected, onSelect }) {
  const byNiveau = new Map(promotions.map((row) => [row.niveau, row]))
  const groups = FILIERES.map((group) => ({
    ...group,
    filieres: group.filieres.map((filiere) => {
      const years = filiere.niveaux.map((niveau) => byNiveau.get(niveau) ?? { niveau, total: 0, registered: 0 })
      return { ...filiere, years, total: sum(years, 'total'), registered: sum(years, 'registered') }
    }),
  }))
  const largest = Math.max(1, ...groups.flatMap((group) => group.filieres.map((filiere) => filiere.total)))

  return (
    <div className={selected ? 'promo has-selection' : 'promo'}>
      {groups.map((group) => (
        <div key={group.cycle} className="promo-cycle" role="group" aria-label={t(group.cycle)} style={{ '--n': group.filieres.length }}>
          <div className="promo-row">
            {group.filieres.map((filiere) => (
              <button
                key={filiere.code}
                type="button"
                className="promo-arch"
                aria-pressed={selected === filiere.code}
                aria-label={t('{filiere} : {actifs} comptes actifs sur {total}', { filiere: filiere.name, actifs: filiere.registered, total: filiere.total })}
                title={filiere.name}
                onClick={() => onSelect(selected === filiere.code ? null : filiere.code)}
              >
                <Arch years={filiere.years} height={20 + 65 * (filiere.total / largest)} />
                <strong>{filiere.code}</strong>
                <span>{filiere.registered}/{filiere.total}</span>
              </button>
            ))}
          </div>
          <p>{t(group.cycle)}</p>
        </div>
      ))}
    </div>
  )
}
