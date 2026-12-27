import { useState } from 'react'
import { ChevronDown } from 'lucide-react'
import { t } from '../../lib/i18n.js'

const initial = (text) => (text ?? '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').charAt(0).toUpperCase() || '#'

export default function Register({ rows, empty, sortName, renderName, renderFacts, renderNote, renderDetails }) {
  const [open, setOpen] = useState(null)

  if (rows.length === 0) return <p className="gc-empty">{empty}</p>

  const groups = []
  for (const row of rows) {
    const letter = initial(sortName(row))
    if (groups.at(-1)?.letter !== letter) groups.push({ letter, rows: [] })
    groups.at(-1).rows.push(row)
  }

  return (
    <div className="reg">
      {groups.map((group) => (
        <section key={group.letter + group.rows[0].id} className="reg-group" aria-label={group.letter}>
          <span className="reg-letter" aria-hidden="true">{group.letter}</span>
          <ul>
            {group.rows.map((row) => {
              const expanded = open === row.id
              const note = renderNote?.(row)
              return (
                <li key={row.id} className={expanded ? 'reg-row is-open' : 'reg-row'}>
                  <button type="button" className="reg-line" aria-expanded={expanded} onClick={() => setOpen(expanded ? null : row.id)}>
                    <span className="reg-name">{renderName(row)}</span>
                    <span className="reg-facts">{renderFacts(row)}</span>
                    <span className="reg-note">{note}</span>
                    <ChevronDown size={18} aria-hidden="true" />
                    <span className="sr-only">{expanded ? t('Fermer la fiche') : t('Ouvrir la fiche')}</span>
                  </button>
                  {expanded && <div className="reg-details">{renderDetails(row)}</div>}
                </li>
              )
            })}
          </ul>
        </section>
      ))}
    </div>
  )
}
