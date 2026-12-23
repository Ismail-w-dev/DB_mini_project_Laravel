<<<<<<< HEAD
import { CalendarDays, LayoutDashboard, LogOut, Mail, Megaphone, Shield, UserRound, X } from 'lucide-react'
=======
import { CalendarDays, LayoutDashboard, LogOut, Mail, Megaphone, Shield, UserRound, Users, X } from 'lucide-react'
>>>>>>> 4d04360 (club workflow)
import { useEffect, useState } from 'react'
import { NavLink } from 'react-router'
import { useAuth } from '../auth/useAuth.js'
import { api } from '../lib/api.js'
import Alert from './Alert.jsx'
import SiteHeader from './SiteHeader.jsx'

/** Header of the signed-in pages: navigation, unread inbox badge, admin link, and institutional banner. */
export default function AppHeader() {
  const { user, logout } = useAuth()
  const [error, setError] = useState(null)
  const [leaving, setLeaving] = useState(false)
  const [announcement, setAnnouncement] = useState(null)
  const [dismissedId, setDismissedId] = useState(null)

  const initials = `${user?.prenom?.[0] ?? ''}${user?.nom?.[0] ?? ''}`.toUpperCase()
  const unread = user?.unread_messages_count ?? 0

<<<<<<< HEAD
  const userId = user?.id ?? null

  useEffect(() => {
    if (!userId) return undefined
=======
  useEffect(() => {
    if (!user) return undefined
>>>>>>> 4d04360 (club workflow)
    let active = true
    api.get('/announcement')
      .then(({ data }) => active && setAnnouncement(data))
      .catch(() => {})
    return () => {
      active = false
    }
<<<<<<< HEAD
  }, [userId])

  useEffect(() => {
    const onAnnouncementChanged = (event) => {
      setAnnouncement(event.detail ?? null)
      setDismissedId(null)
    }
    window.addEventListener('announcement:changed', onAnnouncementChanged)
    return () => window.removeEventListener('announcement:changed', onAnnouncementChanged)
  }, [])
=======
  }, [user])
>>>>>>> 4d04360 (club workflow)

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
        <NavLink
          to="/tableau-de-bord"
          className="button button-quiet nav-link"
          aria-label={user?.is_administration ? 'Espace Administration' : 'Tableau de bord'}
        >
          <LayoutDashboard size={18} aria-hidden="true" />
          <span className="hide-small">{user?.is_administration ? 'Espace Administration' : 'Tableau de bord'}</span>
        </NavLink>
        <NavLink to="/activites" className="button button-quiet nav-link" aria-label="Activités">
          <CalendarDays size={18} aria-hidden="true" />
          <span className="hide-small">Activités</span>
        </NavLink>
<<<<<<< HEAD
=======
        <NavLink to="/clubs" className="button button-quiet nav-link" aria-label="Clubs">
          <Users size={18} aria-hidden="true" />
          <span className="hide-small">Clubs</span>
        </NavLink>
>>>>>>> 4d04360 (club workflow)
        {user?.is_administration && (
          <NavLink to="/administration" className="button button-quiet nav-link" aria-label="Gestion et contrôles">
            <Shield size={18} aria-hidden="true" />
            <span className="hide-small">Gestion &amp; contrôles</span>
          </NavLink>
        )}
        <NavLink to="/messagerie" className="button button-quiet nav-link" aria-label="Messagerie">
          <Mail size={18} aria-hidden="true" />
          <span className="hide-small">Messagerie</span>
          {unread > 0 && <span className="nav-badge" aria-label={`${unread} non lus`}>{unread > 99 ? '99+' : unread}</span>}
        </NavLink>
        <NavLink to="/mon-espace" className="button button-quiet nav-link" aria-label="Mon espace">
          {initials ? (
            <span className="user-avatar" aria-hidden="true">{initials}</span>
          ) : (
            <UserRound size={18} aria-hidden="true" />
          )}
          <span className="hide-small">{user?.prenom ? user.prenom : 'Mon espace'}</span>
        </NavLink>
        <button type="button" className="button button-quiet" onClick={handleLogout} disabled={leaving} aria-label="Se déconnecter">
          <LogOut size={18} aria-hidden="true" />
          <span className="hide-small">{leaving ? 'Déconnexion…' : 'Se déconnecter'}</span>
        </button>
      </SiteHeader>

      {announcement && announcement.id !== dismissedId && (
        <div className={`site-banner site-banner-${announcement.level}`} role="status">
          <div className="container site-banner-inner">
            <Megaphone size={17} aria-hidden="true" />
            <p>
              <strong>{announcement.title}</strong> — {announcement.body}
            </p>
            <button
              type="button"
              className="site-banner-close"
              onClick={() => setDismissedId(announcement.id)}
              aria-label="Masquer l’annonce"
            >
              <X size={16} aria-hidden="true" />
            </button>
          </div>
        </div>
      )}

      {error && <div className="container header-alert"><Alert>{error}</Alert></div>}
    </>
  )
}
