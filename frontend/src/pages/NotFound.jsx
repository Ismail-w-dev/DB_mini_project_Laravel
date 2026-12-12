import { Link } from 'react-router'
import SiteHeader from '../components/SiteHeader.jsx'
import { usePageTitle } from '../lib/usePageTitle.js'

export default function NotFound() {
  usePageTitle('Page introuvable')
  return (
    <>
      <SiteHeader />
      <main className="not-found container">
        <h1>Cette page n’existe pas</h1>
        <p>Vérifiez l’adresse ou repartez de l’accueil.</p>
        <Link to="/" className="button button-primary button-large">Aller à l’accueil</Link>
      </main>
    </>
  )
}
