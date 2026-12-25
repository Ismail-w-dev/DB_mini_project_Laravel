import { Link } from 'react-router'
import EnsetLogo from './EnsetLogo.jsx'
import { t } from '../lib/i18n.js'

export default function SiteHeader({ children }) {
  return (
    <header className="site-header">
      <div className="container">
        <Link to="/" className="logo-link">
          <EnsetLogo variant="mark" alt={t('ENSET Mohammedia, accueil')} width="172" height="40" />
        </Link>
        <nav aria-label={t('Compte')}>{children}</nav>
      </div>
    </header>
  )
}
