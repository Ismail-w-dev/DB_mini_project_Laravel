import { formatClock, formatFullDay, toDay } from '../../lib/format.js'
import { t } from '../../lib/i18n.js'

export default function AuditJournal({ logs, labels }) {
  const days = []
  for (const log of logs) {
    const day = toDay(new Date(log.created_at))
    if (days.at(-1)?.day !== day) days.push({ day, logs: [] })
    days.at(-1).logs.push(log)
  }

  return (
    <section aria-labelledby="gc-journal">
      <div className="gc-head">
        <h2 id="gc-journal">{t('Journal d’audit')}</h2>
        <p>{t('Historique immuable des décisions et actions de l’administration.')}</p>
      </div>
      {days.length === 0 ? (
        <p className="gc-empty">{t('Aucune entrée enregistrée pour le moment.')}</p>
      ) : days.map(({ day, logs: entries }) => (
        <section key={day} className="journal-day">
          <h3>{formatFullDay(day)}</h3>
          <ol>
            {entries.map((log) => (
              <li key={log.id}>
                <time dateTime={log.created_at}>{formatClock(log.created_at)}</time>
                <div>
                  <p><strong>{t(labels[log.action] ?? log.action)}</strong>{log.target_label && <> <bdi>{log.target_label}</bdi></>}</p>
                  {log.metadata?.reason && <p className="journal-reason">{t('Motif : {reason}', { reason: log.metadata.reason })}</p>}
                </div>
                <p className="journal-actor" title={log.ip_address ? t('IP {ip_address}', { ip_address: log.ip_address }) : undefined}>{log.actor}</p>
              </li>
            ))}
          </ol>
        </section>
      ))}
    </section>
  )
}
