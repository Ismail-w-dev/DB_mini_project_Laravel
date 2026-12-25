import { Link } from 'react-router'
import SiteHeader from '../components/SiteHeader.jsx'
import { usePageTitle } from '../lib/usePageTitle.js'
import { t } from '../lib/i18n.js'

export default function NotFound() {
  usePageTitle(t('Page introuvable'))
  return (
    <>
      <SiteHeader />
      <main className="not-found container">
        <h1>{t('Cette page n’existe pas')}</h1>
        <p>{t('Vérifiez l’adresse ou repartez de l’accueil.')}</p>
        <Link to="/" className="button button-primary button-large">{t('Aller à l’accueil')}</Link>
      </main>
    </>
  )
}
