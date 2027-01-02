import { formatDateTime } from '../../lib/format.js'
import { t } from '../../lib/i18n.js'

export function MeasureNote({ status }) {
  if (status === 'suspended') return <span className="gc-flag is-error">{t('Suspendu')}</span>
  if (status === 'restricted') return <span className="gc-flag is-warn">{t('Restreint')}</span>
  return null
}

export default function Measures({ sanctions, onRevoke }) {
  if (sanctions.length === 0) return null
  return (
    <ul className="gc-measures">
      {sanctions.map((sanction) => (
        <li key={sanction.id}>
          <p>
            <strong>
              {t(sanction.type === 'suspension' ? 'Suspendu' : 'Restreint')}{' '}
              {sanction.permanent ? t('(permanent)') : t('jusqu’au {date}', { date: formatDateTime(sanction.expires_at) })}
            </strong>
          </p>
          <p>{sanction.reason}</p>
          {sanction.capabilities.length > 0 && <p>{t('Restrictions : {v2}', { v2: sanction.capabilities.join(', ') })}</p>}
          {onRevoke && <button type="button" className="link-button" onClick={() => onRevoke(sanction.id)}>{t('Lever la mesure')}</button>}
        </li>
      ))}
    </ul>
  )
}
