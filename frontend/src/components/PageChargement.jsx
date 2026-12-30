import { t } from '../lib/i18n.js'

export default function PageChargement() {
  return (
    <div className="dash-page">
      <main className="account container" role="status">
        <span className="sr-only">{t('Chargement…')}</span>
        <div className="skeleton skeleton-title" aria-hidden="true" />
        <div className="skeleton skeleton-card" aria-hidden="true" />
        <div className="skeleton skeleton-card" aria-hidden="true" />
      </main>
    </div>
  )
}
