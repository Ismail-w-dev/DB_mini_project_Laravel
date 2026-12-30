import {
  CalendarDays, DoorOpen, FileText, IdCard, LayoutDashboard, ListChecks, LogOut, Mail, Megaphone, MessageSquare, Shield, UserRound, Users, X,
} from 'lucide-react'
import { useEffect, useRef, useState } from 'react'
import { NavLink, useLocation } from 'react-router'
import { useAuth } from '../auth/useAuth.js'
import { api } from '../lib/api.js'
import Alert from './Alert.jsx'
import Avatar from './Avatar.jsx'
import SiteHeader from './SiteHeader.jsx'
import { t } from '../lib/i18n.js'
import { postePrincipal } from '../lib/postes.js'

/** Header of the signed-in pages: navigation, unread inbox badge, admin link, and institutional banner. */
export default function AppHeader() {
  const { user, logout } = useAuth()
  const [error, setError] = useState(null)
  const [leaving, setLeaving] = useState(false)
  const [announcement, setAnnouncement] = useState(null)
  const [dismissedId, setDismissedId] = useState(null)

  const initials = `${user?.prenom?.[0] ?? ''}${user?.nom?.[0] ?? ''}`.toUpperCase()
  const poste = postePrincipal(user)
  const unread = user?.unread_messages_count ?? 0
  const unreadChat = user?.unread_chat_count ?? 0

  const links = [
    { to: '/tableau-de-bord', label: user?.is_administration ? t('Espace Administration') : t('Tableau de bord'), icon: LayoutDashboard },
    { to: '/activites', label: t('Activités'), icon: ListChecks },
    { to: '/calendrier', label: t('Calendrier'), icon: CalendarDays },
    { to: '/salles', label: t('Salles'), icon: DoorOpen },
    { to: '/clubs', label: t('Clubs'), icon: Users },
    { to: '/trombinoscopes', label: t('Trombinoscopes'), icon: IdCard },
    { to: '/documents', label: t('Documents'), icon: FileText },
    ...(user?.is_administration ? [{ to: '/administration', label: t('Gestion & contrôles'), icon: Shield }] : []),
  ]

  const { pathname } = useLocation()
  const navigation = useRef(null)
  useEffect(() => {
    navigation.current?.querySelector('.active')?.scrollIntoView({ inline: 'center', block: 'nearest' })
  }, [pathname])

  const userId = user?.id ?? null

  useEffect(() => {
    if (!userId) return undefined
    let active = true
    api.get('/announcement')
      .then(({ data }) => active && setAnnouncement(data))
      .catch(() => {})
    return () => {
      active = false
    }
  }, [userId])

  useEffect(() => {
    const onAnnouncementChanged = (event) => {
      setAnnouncement(event.detail ?? null)
      setDismissedId(null)
    }
    window.addEventListener('announcement:changed', onAnnouncementChanged)
    return () => window.removeEventListener('announcement:changed', onAnnouncementChanged)
  }, [])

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
        <NavLink to="/chat" className="button button-quiet nav-link" aria-label={t('Discussions')}>
          <MessageSquare size={18} aria-hidden="true" />
          <span className="hide-small">{t('Discussions')}</span>
          {unreadChat > 0 && <span className="nav-badge" aria-label={t('{unread} non lus', { unread: unreadChat })}>{unreadChat > 99 ? '99+' : unreadChat}</span>}
        </NavLink>
        <NavLink to="/messagerie" className="button button-quiet nav-link" aria-label={t('Messagerie')}>
          <Mail size={18} aria-hidden="true" />
          <span className="hide-small">{t('Messagerie')}</span>
          {unread > 0 && <span className="nav-badge" aria-label={t('{unread} non lus', { unread })}>{unread > 99 ? '99+' : unread}</span>}
        </NavLink>
        <NavLink to="/mon-espace" className="button button-quiet nav-link" aria-label={t('Mon espace')}>
          {initials ? (
            <Avatar personne={user} className="user-avatar" />
          ) : (
            <UserRound size={18} aria-hidden="true" />
          )}
          <span className="hide-small user-name">
            {user?.prenom ? user.prenom : t('Mon espace')}
            {poste && <small>{t(poste.fonction)}</small>}
          </span>
        </NavLink>
        <button type="button" className="button button-quiet" onClick={handleLogout} disabled={leaving} aria-label={t('Se déconnecter')}>
          <LogOut size={18} aria-hidden="true" />
          <span className="hide-small">{leaving ? t('Déconnexion…') : t('Se déconnecter')}</span>
        </button>
      </SiteHeader>
      <nav ref={navigation} className="main-nav" aria-label={t('Navigation principale')}>
        <div className="container">
          {links.map(({ to, label, icon: Icon }) => (
            <NavLink key={to} to={to} className="main-nav-link">
              <Icon size={17} aria-hidden="true" />
              <span>{label}</span>
            </NavLink>
          ))}
        </div>
      </nav>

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
              aria-label={t('Masquer l’annonce')}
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
