import { Link } from 'react-router'
import { useAuth } from '../auth/useAuth.js'
import Arches from '../components/Arches.jsx'
import EnsetLogo from '../components/EnsetLogo.jsx'
import SiteHeader from '../components/SiteHeader.jsx'
import { usePageTitle } from '../lib/usePageTitle.js'

export default function Home() {
  usePageTitle('Vie étudiante')
  const { user, loading } = useAuth()

  return (
    <>
      <SiteHeader>
        {!loading && (user ? (
          <Link to="/tableau-de-bord" className="button button-primary">
            {user.is_administration ? 'Espace Administration' : 'Tableau de bord'}
          </Link>
        ) : (
          <>
            <Link to="/connexion" className="button button-quiet">Se connecter</Link>
            <Link to="/inscription" className="button button-primary hide-small">Créer un compte</Link>
          </>
        ))}
      </SiteHeader>

      <main>
        <section className="hero">
          <div className="hero-text">
            <h1>La vie étudiante de l’ENSET Mohammedia</h1>
            <p>Rejoignez un club, participez aux activités et faites vivre le campus avec les autres étudiants.</p>
            <div className="hero-actions">
              {user ? (
                <Link to="/tableau-de-bord" className="button button-primary button-large">
                  {user.is_administration ? 'Ouvrir l’Espace Administration' : 'Ouvrir mon tableau de bord'}
                </Link>
              ) : (
                <>
                  <Link to="/inscription" className="button button-primary button-large">Créer un compte étudiant</Link>
                  <Link to="/connexion" className="button button-outline button-large">Se connecter</Link>
                </>
              )}
            </div>
          </div>
          <div className="hero-bar" aria-hidden="true" />
          <div className="hero-block"><Arches /></div>
        </section>

        <section className="about container" aria-labelledby="about-title">
          <h2 id="about-title">L’ENSET et ses clubs</h2>
          <div className="about-text">
            <p>
              L’ENSET Mohammedia est un établissement public de l’Université Hassan II de Casablanca. Elle prépare
              aux métiers de l’enseignement et de l’ingénierie, du DUT au master.
            </p>
            <p>
              En dehors des cours, les clubs font vivre le campus. Ils permettent aux étudiants de partager une
              passion, de mener des projets et de rencontrer d’autres promotions.
            </p>
          </div>
        </section>
      </main>

      <footer className="site-footer">
        <div className="container">
          <EnsetLogo alt="" width="192" height="78" />
          <p>École Normale Supérieure de l’Enseignement Technique de Mohammedia, Université Hassan II de Casablanca</p>
        </div>
      </footer>
    </>
  )
}
