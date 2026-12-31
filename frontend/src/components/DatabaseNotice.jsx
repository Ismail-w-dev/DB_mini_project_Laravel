import { useSyncExternalStore } from 'react'
import { databaseStatus, subscribeDatabase } from '../lib/databaseStatus.js'
import { t, localeTag } from '../lib/i18n.js'

export default function DatabaseNotice() {
  const status = useSyncExternalStore(subscribeDatabase, databaseStatus)
  if (!status) return null

  return (
    <div role="status" className="database-notice">
      {status === 'unavailable'
        ? t('Données temporairement indisponibles. Réessayez dans un instant.')
        : t('Lecture seule · Copie du {date}. Les connexions et les modifications sont suspendues.', {
            date: new Date(status).toLocaleString(localeTag(), { dateStyle: 'short', timeStyle: 'short' }),
          })}
    </div>
  )
}
