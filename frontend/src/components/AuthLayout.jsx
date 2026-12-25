import { Link, Outlet } from 'react-router'
import Arches from './Arches.jsx'
import EnsetLogo from './EnsetLogo.jsx'
import { t } from '../lib/i18n.js'

export default function AuthLayout() {
  return (
    <div className="auth">
      <div className="auth-side">
        <header className="auth-header">
          <Link to="/" className="logo-link">
            <EnsetLogo alt={t('ENSET Mohammedia, accueil')} width="192" height="78" />
          </Link>
        </header>
        <main className="auth-main">
          <Outlet />
        </main>
      </div>
      <div className="auth-bar" aria-hidden="true" />
      <aside className="auth-block">
        <Arches />
        <p className="auth-block-title">{t('La vie étudiante de l’ENSET, au même endroit.')}</p>
        <p className="auth-block-text">{t('Un seul compte pour les clubs et les activités de l’école.')}</p>
      </aside>
    </div>
  )
}
