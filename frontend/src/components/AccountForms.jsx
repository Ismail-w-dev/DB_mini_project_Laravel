import { Clock, Mail } from 'lucide-react'
import { useAuth } from '../auth/useAuth.js'
import { api } from '../lib/api.js'
import { useForm } from '../lib/useForm.js'
import { email, personName, phone, required, studentEmail } from '../lib/validation.js'
import Alert from './Alert.jsx'
import { PasswordField, TextField } from './Field.jsx'
import SubmitButton from './SubmitButton.jsx'

const currentPassword = required('Saisissez votre mot de passe actuel.')

const formatDateTime = (iso) =>
  new Intl.DateTimeFormat('fr-FR', { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(iso))

/* Forms that verify the current password before saving changes. */
function AccountForm({ form, submitLabel, onCancel, children }) {
  return (
    <form className="account-form" onSubmit={form.handleSubmit} noValidate>
      <Alert>{form.formError}</Alert>
      {children}
      <PasswordField
        label="Mot de passe actuel"
        autoComplete="current-password"
        hint="Demandé pour protéger votre compte."
        {...form.field('current_password')}
      />
      <div className="form-actions">
        <SubmitButton pending={form.pending} pendingLabel="Enregistrement…">{submitLabel}</SubmitButton>
        <button type="button" className="button button-quiet" onClick={onCancel}>Annuler</button>
      </div>
    </form>
  )
}

export function ProfileForm({ onDone, onCancel }) {
  const { user, setUser } = useAuth()
  const nameLockedUntil = user.name_change_available_at ? new Date(user.name_change_available_at) : null
  const nameLocked = Boolean(nameLockedUntil && nameLockedUntil > new Date())

  const form = useForm({
    initial: { prenom: user.prenom, nom: user.nom, tel: user.tel ?? '', current_password: '' },
    rules: {
      prenom: personName('Saisissez votre prénom.'),
      nom: personName('Saisissez votre nom.'),
      tel: phone,
      current_password: currentPassword,
    },
    onSubmit: async (values) => {
      const payload = nameLocked
        ? { ...values, prenom: user.prenom, nom: user.nom }
        : values
      setUser((await api.put('/account/profile', payload)).data)
      onDone('Vos informations ont été modifiées.')
    },
  })

  return (
    <AccountForm form={form} submitLabel="Enregistrer" onCancel={onCancel}>
      {nameLocked && (
        <div className="info-banner" role="status">
          <Clock size={16} aria-hidden="true" />
          <span>
            Le prénom et le nom ne peuvent être modifiés qu’une fois toutes les 48 h (prochaine modification possible le{' '}
            <strong>{formatDateTime(user.name_change_available_at)}</strong>). Vous pouvez toujours modifier votre téléphone.
          </span>
        </div>
      )}
      <div className="form-grid">
        <TextField
          label="Prénom"
          autoComplete="given-name"
          maxLength={100}
          disabled={nameLocked}
          autoFocus={!nameLocked}
          {...form.field('prenom')}
        />
        <TextField
          label="Nom"
          autoComplete="family-name"
          maxLength={100}
          disabled={nameLocked}
          {...form.field('nom')}
        />
      </div>
      <TextField
        label="Téléphone"
        type="tel"
        autoComplete="tel"
        maxLength={20}
        autoFocus={nameLocked}
        {...form.field('tel')}
      />
    </AccountForm>
  )
}

export function EmailForm({ onDone, onCancel }) {
  const { user, setUser } = useAuth()
  const isStudent = user.role === 'etudiant'
  const form = useForm({
    initial: { email: '', current_password: '' },
    rules: { email: isStudent ? studentEmail : email, current_password: currentPassword },
    onSubmit: async (values) => {
      const response = await api.post('/account/email', { ...values, email: values.email.trim() })
      if (response.data) setUser(response.data)
      onDone(response.message)
    },
  })

  return (
    <AccountForm form={form} submitLabel="Envoyer le lien de confirmation" onCancel={onCancel}>
      <TextField
        label="Nouvelle adresse e-mail"
        type="email"
        autoComplete="email"
        maxLength={150}
        hint={isStudent ? 'prenom.nom-etu@etu.univh2c.ma' : undefined}
        autoFocus
        {...form.field('email')}
      />
    </AccountForm>
  )
}

/**
 * Users cannot change their password directly in account settings:
 * they confirm their email address to receive a 15-minute reset link opening the reset modal.
 */
export function PasswordResetRequestForm({ onDone, onCancel }) {
  const { user } = useAuth()
  const form = useForm({
    initial: { email: '' },
    rules: { email },
    onSubmit: async (values) => {
      const { message } = await api.post('/account/password-reset-link', { email: values.email.trim() })
      onDone(message)
    },
  })

  return (
    <form className="account-form" onSubmit={form.handleSubmit} noValidate>
      <div className="info-banner">
        <Mail size={16} aria-hidden="true" />
        <span>
          Par sécurité, le mot de passe se met à jour uniquement via un lien reçu par e-mail, valable{' '}
          <strong>15 minutes</strong>.
        </span>
      </div>
      <Alert>{form.formError}</Alert>
      <TextField
        label="Confirmez votre adresse e-mail"
        type="email"
        autoComplete="username"
        maxLength={150}
        hint={`Adresse associée au compte : ${user.masked_email}`}
        autoFocus
        {...form.field('email')}
      />
      <div className="form-actions">
        <SubmitButton pending={form.pending} pendingLabel="Envoi du lien…">
          Envoyer le lien de réinitialisation (15 min)
        </SubmitButton>
        <button type="button" className="button button-quiet" onClick={onCancel}>Annuler</button>
      </div>
    </form>
  )
}
