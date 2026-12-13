import { useState } from 'react'
import { useAuth } from '../auth/useAuth.js'
import logo from '../assets/enset-logo.png'
import { EmailForm, PasswordForm, ProfileForm } from '../components/AccountForms.jsx'
import Alert from '../components/Alert.jsx'
import AppHeader from '../components/AppHeader.jsx'
import { usePageTitle } from '../lib/usePageTitle.js'

const ROLES = {
  etudiant: 'Étudiant',
  marrain_parrain: 'Marraine ou parrain',
  responsable_vie_estudiantine: 'Responsable vie estudiantine',
  administration: 'Administration',
}

const formatDate = (date) => new Intl.DateTimeFormat('fr-FR', { dateStyle: 'long' }).format(new Date(date))

/** One line of the account details, replaced by its form while the user edits it. */
function EditableRow({ label, value, editing, onEdit, children }) {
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
        <h3>{label}</h3>
        <p>{value}</p>
      </div>
      <button type="button" className="button button-quiet" onClick={onEdit} aria-label={`Modifier : ${label}`}>
        Modifier
      </button>
    </div>
  )
}

export default function Account() {
  usePageTitle('Mon espace')
  const { user } = useAuth()
  const [editing, setEditing] = useState(null)
  const [notice, setNotice] = useState(null)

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
    },
  }

  return (
    <>
      <AppHeader />

      <main className="account container">
        <h1>Bonjour {user.prenom}</h1>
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
            <h2 id="details-title">Mon compte</h2>
            <Alert tone="success">{notice}</Alert>
            <EditableRow label="Nom et téléphone" value={`${user.prenom} ${user.nom} · ${user.tel || 'téléphone non renseigné'}`} {...row('profile')}>
              <ProfileForm {...form} />
            </EditableRow>
            <EditableRow label="Adresse e-mail" value={user.email} {...row('email')}>
              <EmailForm {...form} />
            </EditableRow>
            <EditableRow label="Mot de passe" value="••••••••" {...row('password')}>
              <PasswordForm {...form} />
            </EditableRow>
            {user.created_at && <p className="details-note">Compte créé le {formatDate(user.created_at)}</p>}
          </section>
        </div>
      </main>
    </>
  )
}
