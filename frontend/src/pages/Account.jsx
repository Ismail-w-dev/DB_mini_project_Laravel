import { LogOut } from 'lucide-react'
import { useState } from 'react'
import { useAuth } from '../auth/useAuth.js'
import logo from '../assets/enset-logo.png'
import Alert from '../components/Alert.jsx'
import SiteHeader from '../components/SiteHeader.jsx'
import { usePageTitle } from '../lib/usePageTitle.js'

const ROLES = {
  etudiant: 'Étudiant',
  marrain_parrain: 'Marraine ou parrain',
  responsable_vie_estudiantine: 'Responsable vie estudiantine',
  administration: 'Administration',
}

const formatDate = (date) => new Intl.DateTimeFormat('fr-FR', { dateStyle: 'long' }).format(new Date(date))

export default function Account() {
  usePageTitle('Mon espace')
  const { user, logout } = useAuth()
  const [error, setError] = useState(null)
  const [leaving, setLeaving] = useState(false)

  const handleLogout = async () => {
    setLeaving(true)
    setError(null)
    try {
      await logout()
    } catch (failure) {
      setError(failure.message)
      setLeaving(false)
    }
  }

  return (
    <>
      <SiteHeader>
        <button type="button" className="button button-quiet" onClick={handleLogout} disabled={leaving}>
          <LogOut size={18} aria-hidden="true" />
          {leaving ? 'Déconnexion…' : 'Se déconnecter'}
        </button>
      </SiteHeader>

      <main className="account container">
        <h1>Bonjour {user.prenom}</h1>
        <Alert>{error}</Alert>
        <div className="account-grid">
          <section className="card-enset" aria-label="Carte de membre">
            <div className="card-top">
              <img src={logo} alt="" width="160" height="65" />
              <span>{ROLES[user.role] ?? user.role}</span>
            </div>
            <div className="card-body">
              <p className="card-name">{user.prenom} {user.nom}</p>
              {user.etudiant && (
                <dl>
                  <div><dt>Apogée</dt><dd>{user.etudiant.apogee}</dd></div>
                  <div><dt>Niveau</dt><dd>{user.etudiant.niveau ?? 'Non renseigné'}</dd></div>
                </dl>
              )}
            </div>
          </section>

          <section className="details" aria-labelledby="details-title">
            <h2 id="details-title">Mes coordonnées</h2>
            <dl>
              <div><dt>Adresse e-mail</dt><dd>{user.email}</dd></div>
              <div><dt>Téléphone</dt><dd>{user.tel || 'Non renseigné'}</dd></div>
              {user.created_at && <div><dt>Compte créé le</dt><dd>{formatDate(user.created_at)}</dd></div>}
            </dl>
          </section>
        </div>
      </main>
    </>
  )
}
