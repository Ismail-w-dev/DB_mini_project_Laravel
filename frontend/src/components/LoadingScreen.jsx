import EnsetLogo from './EnsetLogo.jsx'
import { t } from '../lib/i18n.js'

export default function LoadingScreen() {
  return (
    <div className="loading-screen" role="status">
      <EnsetLogo alt={t('ENSET Mohammedia')} width="192" height="78" />
      <span className="loading-bar" aria-hidden="true" />
      <span className="sr-only">{t('Chargement…')}</span>
    </div>
  )
}
