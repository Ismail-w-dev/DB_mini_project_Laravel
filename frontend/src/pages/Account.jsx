import { Check, Clock, Lock, MailCheck, Monitor, Moon, Phone, ShieldCheck, Sun, X } from 'lucide-react'
import { useEffect, useState } from 'react'
import { useAuth } from '../auth/useAuth.js'
import { EmailForm, PasswordResetRequestForm, ProfileForm } from '../components/AccountForms.jsx'
import Alert from '../components/Alert.jsx'
<<<<<<< HEAD
=======
import AppHeader from '../components/AppHeader.jsx'
>>>>>>> 4d04360 (club workflow)
import EnsetLogo from '../components/EnsetLogo.jsx'
import { useToast } from '../components/useToast.js'
import { api } from '../lib/api.js'
import { getThemePreference, setThemePreference, subscribeTheme } from '../lib/theme.js'
import { usePageTitle } from '../lib/usePageTitle.js'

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

const formatDate = (date) => new Intl.DateTimeFormat('fr-FR', { dateStyle: 'long' }).format(new Date(date))
const formatTime = (date) => new Intl.DateTimeFormat('fr-FR', { timeStyle: 'short' }).format(new Date(date))

/** One line of the account details, replaced by its form while the user edits it. */
function EditableRow({ label, value, hint, badge, editing, canEdit = true, actionLabel = 'Modifier', onEdit, children }) {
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
    <div className="email-progress" role="region" aria-label="Suivi du changement d’adresse e-mail">
      <div className="email-progress-head">
        <span className="badge badge-warn">Changement d’e-mail en cours</span>
        <span className="email-progress-exp">
          Expire à {formatTime(pending.expires_at)}
        </span>
      </div>
      <ol className="stepper">
        <li className="step is-done">
          <span className="step-dot" aria-hidden="true"><Check size={12} strokeWidth={3} /></span>
          <span>Demande envoyée</span>
        </li>
        <li className="step is-current">
          <span className="step-dot" aria-hidden="true">2</span>
          <span>Confirmation sur <strong>{pending.masked_email}</strong></span>
        </li>
        <li className="step">
          <span className="step-dot" aria-hidden="true">3</span>
          <span>Adresse activée</span>
        </li>
      </ol>
      <div className="email-progress-actions">
        <button type="button" className="button button-outline button-sm" onClick={onRestart}>
          Modifier la nouvelle adresse
        </button>
        <button
          type="button"
          className="button button-quiet button-sm"
          onClick={onCancelRequest}
          disabled={cancelling}
        >
          <X size={15} aria-hidden="true" />
          {cancelling ? 'Annulation…' : 'Annuler la demande'}
        </button>
      </div>
    </div>
  )
}

export default function Account() {
  usePageTitle('Mon espace')
  const { user, setUser } = useAuth()
  const { notify } = useToast()
  const [editing, setEditing] = useState(null)
  const [notice, setNotice] = useState(null)
  const [cancellingEmail, setCancellingEmail] = useState(false)
  const [theme, setTheme] = useState(getThemePreference)

  useEffect(() => subscribeTheme(setTheme), [])

  const nameLockedUntil = user.name_change_available_at ? new Date(user.name_change_available_at) : null
  const nameLocked = Boolean(nameLockedUntil && nameLockedUntil > new Date())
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
    setThemePreference(nextTheme)
    const label = THEMES.find((t) => t.id === nextTheme)?.label ?? nextTheme
    notify(`Thème « ${label} » activé.`, 'info')
  }

  const handleCancelEmailChange = async () => {
    setCancellingEmail(true)
    try {
      setUser((await api.delete('/account/email')).data)
      const msg = 'Demande de changement d’adresse e-mail annulée.'
      setNotice(msg)
      notify(msg, 'info')
    } catch (error) {
      notify(error.message, 'error')
    } finally {
      setCancellingEmail(false)
    }
  }

  return (
<<<<<<< HEAD
=======
    <>
      <AppHeader />

>>>>>>> 4d04360 (club workflow)
      <div className="dash-page">
        <main className="account container">
          <div className="account-header">
            <div>
              <h1>Bonjour {user.prenom}</h1>
              <p className="dash-scope">
                <span className="scope-pill">{ROLES[user.role] ?? user.role}</span>
                <span>Gérez votre profil, votre sécurité et vos préférences d’affichage.</span>
              </p>
            </div>
          </div>

          <div className="account-grid">
            <div className="account-sidebar">
              <section className="card-enset" aria-label="Carte de membre">
                <div className="card-top">
                  <EnsetLogo alt="" width="160" height="65" />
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

              <section className="panel security-summary" aria-labelledby="security-status-title">
                <h2 id="security-status-title">Sécurité du compte</h2>
                <ul className="security-list">
                  <li>
                    <MailCheck size={16} aria-hidden="true" />
                    <span>Adresse e-mail</span>
                    <span className={`badge ${user.email_verified ? 'badge-success' : 'badge-warn'}`}>
                      {user.email_verified ? 'Confirmée' : 'En attente'}
                    </span>
                  </li>
                  <li>
                    <Phone size={16} aria-hidden="true" />
                    <span>Téléphone</span>
                    <span className={`badge ${user.tel ? 'badge-success' : 'badge-neutral'}`}>
                      {user.tel ? 'Renseigné' : 'Non renseigné'}
                    </span>
                  </li>
                  <li>
                    <ShieldCheck size={16} aria-hidden="true" />
                    <span>Changement de nom</span>
                    <span className={`badge ${nameLocked ? 'badge-warn' : 'badge-success'}`}>
                      {nameLocked ? 'Délai 48 h actif' : 'Disponible'}
                    </span>
                  </li>
                </ul>
              </section>

              <section className="panel theme-panel" aria-labelledby="appearance-title">
                <h2 id="appearance-title">Apparence</h2>
                <p className="panel-sub">Choisissez le thème de votre interface.</p>
                <div className="theme-switcher" role="radiogroup" aria-label="Thème de l’interface">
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
                        <span>{label}</span>
                      </button>
                    )
                  })}
                </div>
              </section>
            </div>

            <section className="panel details" aria-labelledby="details-title">
              <h2 id="details-title">Paramètres du compte</h2>
              <Alert tone="success">{notice}</Alert>
              {restrictions.length > 0 && (
                <Alert>
                  {`Restriction administrative active : ${restrictions.map((r) => r.label).join(', ')}. Motif : ${restrictions[0].reason}`}
                </Alert>
              )}

              <EditableRow
                label="Nom et téléphone"
                value={`${user.prenom} ${user.nom} · ${user.tel || 'téléphone non renseigné'}`}
                hint={
                  profileRestricted
                    ? 'Modification temporairement restreinte par l’administration.'
                    : nameLocked
                      ? 'Modification du nom limitée à 1 fois toutes les 48 h.'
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
                label="Adresse e-mail"
                value={user.masked_email ?? user.email}
                hint={
                  user.is_institutional
                    ? 'Compte institutionnel : adresse gérée par le service informatique.'
                    : user.is_demo
                      ? 'Les comptes de démonstration ne peuvent pas être modifiés.'
                      : profileRestricted
                        ? 'Changement d’adresse restreint par l’administration.'
                        : 'Changement sécurisé en 3 étapes avec confirmation par lien.'
                }
                badge={user.is_institutional ? (
                  <span className="badge badge-neutral">
                    <Lock size={12} aria-hidden="true" /> Institutionnel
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
                label="Mot de passe"
                value="••••••••••••"
                hint="Mise à jour sécurisée par lien envoyé par e-mail (valable 15 minutes)."
                actionLabel="Réinitialiser"
                canEdit={!user.is_demo}
                {...row('password')}
              >
                <PasswordResetRequestForm {...form} />
              </EditableRow>

              {user.created_at && <p className="details-note">Compte créé le {formatDate(user.created_at)}</p>}
            </section>
          </div>
        </main>
      </div>
<<<<<<< HEAD
=======
    </>
>>>>>>> 4d04360 (club workflow)
  )
}
