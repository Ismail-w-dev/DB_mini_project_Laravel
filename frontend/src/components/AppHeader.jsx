import { LayoutDashboard, LogOut, UserRound } from 'lucide-react'
import { useState } from 'react'
import { NavLink } from 'react-router'
import { useAuth } from '../auth/useAuth.js'
import Alert from './Alert.jsx'
import SiteHeader from './SiteHeader.jsx'

/** Header of the signed-in pages: navigation between them and logout. */
export default function AppHeader() {
  const { logout } = useAuth()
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
        {/* On small screens only the icons show; aria-label keeps each link named. */}
        <NavLink to="/tableau-de-bord" className="button button-quiet nav-link" aria-label="Tableau de bord">
          <LayoutDashboard size={18} aria-hidden="true" />
          <span className="hide-small">Tableau de bord</span>
        </NavLink>
        <NavLink to="/mon-espace" className="button button-quiet nav-link" aria-label="Mon espace">
          <UserRound size={18} aria-hidden="true" />
          <span className="hide-small">Mon espace</span>
        </NavLink>
        <button type="button" className="button button-quiet" onClick={handleLogout} disabled={leaving} aria-label="Se déconnecter">
          <LogOut size={18} aria-hidden="true" />
          <span className="hide-small">{leaving ? 'Déconnexion…' : 'Se déconnecter'}</span>
        </button>
      </SiteHeader>
      {error && <div className="container header-alert"><Alert>{error}</Alert></div>}
    </>
  )
}
