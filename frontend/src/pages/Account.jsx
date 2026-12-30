import { Check, Clock, Lock, MailCheck, Monitor, Moon, Phone, ShieldCheck, Sun, X } from 'lucide-react'
import { useEffect, useState } from 'react'
import { useAuth } from '../auth/useAuth.js'
import { EmailForm, PasswordResetRequestForm, ProfileForm } from '../components/AccountForms.jsx'
import Alert from '../components/Alert.jsx'
import StudentCard from '../components/StudentCard.jsx'
import PhotoPanel from '../components/PhotoPanel.jsx'
import Responsabilites from '../components/Responsabilites.jsx'
import { useToast } from '../components/useToast.js'
import { api } from '../lib/api.js'
import { formatClock, formatLongDate } from '../lib/format.js'
import { postePrincipal } from '../lib/postes.js'
import { getThemePreference, setThemePreference, subscribeTheme } from '../lib/theme.js'
import { usePageTitle } from '../lib/usePageTitle.js'
import { getLocale, LOCALES, rich, setLocale, t } from '../lib/i18n.js'

const ROLES = {
  etudiant: 'Étudiant',
  marrain_parrain: 'Marraine ou parrain',
  responsable_vie_estudiantine: 'Responsable vie estudiantine',
  administration: 'Administration',
}

const THEMES = [
  { id: 'light', label: 'Clair', icon: Sun },
  { id: 'dark', label: 'Sombre', icon: Moon },
  { id: 'system', label: 'Système', icon: Monitor },
]

/** One line of the account details, replaced by its form while the user edits it. */
function EditableRow({ label, value, hint, badge, editing, canEdit = true, actionLabel = t('Modifier'), onEdit, children }) {
  if (editing) {
    return (
      <div className="details-edit">
        <h3>{label}</h3>
        {children}
      </div>
    )
  }
  return (
    <div className="details-row">
      <div>
        <div className="details-row-head">
          <h3>{label}</h3>
          {badge}
        </div>
        <p>{value}</p>
        {hint && <p className="details-sub">{hint}</p>}
      </div>
      {canEdit && (
        <button type="button" className="button button-quiet" onClick={onEdit} aria-label={`${actionLabel} : ${label}`}>
          {actionLabel}
        </button>
      )}
    </div>
  )
}

function EmailChangeProgress({ pending, onCancelRequest, onRestart, cancelling }) {
  return (
    <div className="email-progress" role="region" aria-label={t('Suivi du changement d’adresse e-mail')}>
      <div className="email-progress-head">
        <span className="badge badge-warn">{t('Changement d’e-mail en cours')}</span>
        <span className="email-progress-exp">
          {t('Expire à {expires_at}', { expires_at: formatClock(pending.expires_at) })}
        </span>
      </div>
      <ol className="stepper">
        <li className="step is-done">
          <span className="step-dot" aria-hidden="true"><Check size={12} strokeWidth={3} /></span>
          <span>{t('Demande envoyée')}</span>
        </li>
        <li className="step is-current">
          <span className="step-dot" aria-hidden="true">2</span>
          <span>{rich('Confirmation sur {adresse}', { adresse: <strong>{pending.masked_email}</strong> })}</span>
        </li>
        <li className="step">
          <span className="step-dot" aria-hidden="true">3</span>
          <span>{t('Adresse activée')}</span>
        </li>
      </ol>
      <div className="email-progress-actions">
        <button type="button" className="button button-outline button-sm" onClick={onRestart}>
          {t('Modifier la nouvelle adresse')}
        </button>
        <button
          type="button"
          className="button button-quiet button-sm"
          onClick={onCancelRequest}
          disabled={cancelling}
        >
          <X size={15} aria-hidden="true" />
          {cancelling ? t('Annulation…') : t('Annuler la demande')}
        </button>
      </div>
    </div>
  )
}

export default function Account() {
  usePageTitle(t('Mon espace'))
  const { user, setUser, refresh } = useAuth()
  const { notify } = useToast()
  const [editing, setEditing] = useState(null)
  const [notice, setNotice] = useState(null)
  const [cancellingEmail, setCancellingEmail] = useState(false)
  const [theme, setTheme] = useState(getThemePreference)

  useEffect(() => subscribeTheme(setTheme), [])
  useEffect(() => { refresh() }, [refresh])

  const poste = postePrincipal(user)
  const titre = poste ? t(poste.fonction) : t(ROLES[user.role] ?? user.role)

  const nameLockedUntil = user.name_change_available_at ? new Date(user.name_change_available_at) : null
  const nameLocked = Boolean(nameLockedUntil && nameLockedUntil > new Date())
  const isStudent = user.role === 'etudiant'
  const restrictions = user.active_restrictions ?? []
  const profileRestricted = restrictions.some((r) => r.key === 'edit_profile')

  const row = (name) => ({
    editing: editing === name,
    onEdit: () => {
      setNotice(null)
      setEditing(name)
    },
  })
  const form = {
    onCancel: () => setEditing(null),
    onDone: (message) => {
      setEditing(null)
      setNotice(message)
      notify(message, 'success')
    },
  }

  const handleThemeChange = (nextTheme) => {
    if (nextTheme === theme) return
    setThemePreference(nextTheme)
    const label = THEMES.find((t) => t.id === nextTheme)?.label ?? nextTheme
    notify(t('Thème « {theme} » activé.', { theme: t(label) }), 'info')
  }

  const handleLocaleChange = async (id) => {
    if (id === getLocale()) return
    try {
      await setLocale(id)
      const { data } = await api.put('/account/locale', { locale: id })
      setUser((previous) => ({ ...previous, ...data }))
      notify(t('Langue du site modifiée.'), 'info')
    } catch (error) {
      notify(error.message, 'error')
    }
  }

  const handleCancelEmailChange = async () => {
    setCancellingEmail(true)
    try {
      setUser((await api.delete('/account/email')).data)
      const msg = t('Demande de changement d’adresse e-mail annulée.')
      setNotice(msg)
      notify(msg, 'info')
    } catch (error) {
      notify(error.message, 'error')
    } finally {
      setCancellingEmail(false)
    }
  }

  return (
      <div className="dash-page">
        <main className="account container">
          <div className="account-header">
            <div>
              <h1>{t('Bonjour {prenom}', { prenom: user.prenom })}</h1>
              <p className="dash-scope">
                <span className="scope-pill">{poste ? `${titre} · ${poste.nom}` : titre}</span>
                <span>{t('Gérez votre profil, votre sécurité et vos préférences d’affichage.')}</span>
              </p>
            </div>
          </div>

          <div className="account-grid">
            <div className="account-sidebar">
              <StudentCard prenom={user.prenom} nom={user.nom} role={titre} structure={poste?.nom} etudiant={user.etudiant} />

              <PhotoPanel disabled={profileRestricted} />

              <section className="panel security-summary" aria-labelledby="security-status-title">
                <h2 id="security-status-title">{t('Sécurité du compte')}</h2>
                <ul className="security-list">
                  <li>
                    <MailCheck size={16} aria-hidden="true" />
                    <span>{t('Adresse e-mail')}</span>
                    <span className={`badge ${user.email_verified ? 'badge-success' : 'badge-warn'}`}>
                      {user.email_verified ? t('Confirmée') : t('En attente')}
                    </span>
                  </li>
                  <li>
                    <Phone size={16} aria-hidden="true" />
                    <span>{t('Téléphone')}</span>
                    <span className={`badge ${user.tel ? 'badge-success' : 'badge-neutral'}`}>
                      {user.tel ? t('Renseigné') : t('Non renseigné')}
                    </span>
                  </li>
                  <li>
                    <ShieldCheck size={16} aria-hidden="true" />
                    <span>{t('Changement de nom')}</span>
                    <span className={`badge ${isStudent ? 'badge-neutral' : nameLocked ? 'badge-warn' : 'badge-success'}`}>
                      {isStudent ? t('Géré par l’administration') : nameLocked ? t('Délai 48 h actif') : t('Disponible')}
                    </span>
                  </li>
                </ul>
              </section>

              <section className="panel theme-panel" aria-labelledby="appearance-title">
                <h2 id="appearance-title">{t('Apparence')}</h2>
                <p className="panel-sub">{t('Choisissez le thème de votre interface.')}</p>
                <div className="theme-switcher" role="radiogroup" aria-label={t('Thème de l’interface')}>
                  {THEMES.map(({ id, label, icon: Icon }) => {
                    const active = theme === id
                    return (
                      <button
                        key={id}
                        type="button"
                        role="radio"
                        aria-checked={active}
                        className={active ? 'theme-option is-active' : 'theme-option'}
                        onClick={() => handleThemeChange(id)}
                      >
                        <Icon size={16} aria-hidden="true" />
                        <span>{t(label)}</span>
                      </button>
                    )
                  })}
                </div>
              </section>

              <section className="panel theme-panel" aria-labelledby="language-title">
                <h2 id="language-title">{t('Langue')}</h2>
                <p className="panel-sub">{t('Choisissez la langue de tout le site.')}</p>
                <div className="theme-switcher" role="radiogroup" aria-label={t('Langue du site')}>
                  {LOCALES.map(({ id, label }) => {
                    const active = getLocale() === id
                    return (
                      <button
                        key={id}
                        type="button"
                        role="radio"
                        lang={id}
                        aria-checked={active}
                        className={active ? 'theme-option is-active' : 'theme-option'}
                        onClick={() => handleLocaleChange(id)}
                      >
                        <span>{label}</span>
                      </button>
                    )
                  })}
                </div>
              </section>
            </div>

            <div className="account-main">
              <Responsabilites postes={user.postes ?? []} />

              <section className="panel details" aria-labelledby="details-title">
                <h2 id="details-title">{t('Paramètres du compte')}</h2>
                <Alert tone="success">{notice}</Alert>
                {restrictions.length > 0 && (
                  <Alert>
                    {t('Restriction administrative active : {actions}. Motif : {motif}', { actions: restrictions.map((r) => r.label).join(', '), motif: restrictions[0].reason })}
                  </Alert>
                )}

                <EditableRow
                  label={t('Nom et téléphone')}
                  value={`${user.prenom} ${user.nom} · ${user.tel || t('téléphone non renseigné')}`}
                  hint={
                    profileRestricted
                      ? t('Modification temporairement restreinte par l’administration.')
                      : nameLocked
                        ? t('Modification du nom limitée à 1 fois toutes les 48 h.')
                        : undefined
                  }
                  badge={nameLocked ? (
                    <span className="badge badge-warn">
                      <Clock size={12} aria-hidden="true" /> 48 h
                    </span>
                  ) : null}
                  canEdit={!profileRestricted}
                  {...row('profile')}
                >
                  <ProfileForm {...form} />
                </EditableRow>

                <EditableRow
                  label={t('Adresse e-mail')}
                  value={user.masked_email ?? user.email}
                  hint={
                    user.is_institutional
                      ? t('Compte institutionnel : adresse gérée par le service informatique.')
                      : user.is_demo
                        ? t('Les comptes de démonstration ne peuvent pas être modifiés.')
                        : profileRestricted
                          ? t('Changement d’adresse restreint par l’administration.')
                          : t('Changement sécurisé en 3 étapes avec confirmation par lien.')
                  }
                  badge={user.is_institutional ? (
                    <span className="badge badge-neutral">
                      <Lock size={12} aria-hidden="true" />{' '}{t('Institutionnel')}
                    </span>
                  ) : null}
                  canEdit={Boolean(user.can_change_email) && !user.pending_email_change && !profileRestricted}
                  {...row('email')}
                >
                  <EmailForm {...form} />
                </EditableRow>

                {user.pending_email_change && editing !== 'email' && (
                  <EmailChangeProgress
                    pending={user.pending_email_change}
                    cancelling={cancellingEmail}
                    onCancelRequest={handleCancelEmailChange}
                    onRestart={() => {
                      setNotice(null)
                      setEditing('email')
                    }}
                  />
                )}

                <EditableRow
                  label={t('Mot de passe')}
                  value="••••••••••••"
                  hint={t('Mise à jour sécurisée par lien envoyé par e-mail (valable 15 minutes).')}
                  actionLabel={t('Réinitialiser')}
                  canEdit={!user.is_demo}
                  {...row('password')}
                >
                  <PasswordResetRequestForm {...form} />
                </EditableRow>

                {user.created_at && <p className="details-note">{t('Compte créé le {created_at}', { created_at: formatLongDate(user.created_at) })}</p>}
              </section>
            </div>
          </div>
        </main>
      </div>
  )
}
