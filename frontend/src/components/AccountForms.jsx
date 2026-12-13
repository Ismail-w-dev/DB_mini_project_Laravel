import { useAuth } from '../auth/useAuth.js'
import { api } from '../lib/api.js'
import { useForm } from '../lib/useForm.js'
import { email, newPassword, phone, required, samePassword, studentEmail } from '../lib/validation.js'
import Alert from './Alert.jsx'
import { PasswordField, TextField } from './Field.jsx'
import PasswordRules from './PasswordRules.jsx'
import SubmitButton from './SubmitButton.jsx'

const currentPassword = required('Saisissez votre mot de passe actuel.')

/* Every form asks for the current password, which Laravel checks. */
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
  const form = useForm({
    initial: { prenom: user.prenom, nom: user.nom, tel: user.tel ?? '', current_password: '' },
    rules: {
      prenom: required('Saisissez votre prénom.'),
      nom: required('Saisissez votre nom.'),
      tel: phone,
      current_password: currentPassword,
    },
    onSubmit: async (values) => {
      setUser((await api.put('/account/profile', values)).data)
      onDone('Vos informations ont été modifiées.')
    },
  })

  return (
    <AccountForm form={form} submitLabel="Enregistrer" onCancel={onCancel}>
      <div className="form-grid">
        <TextField label="Prénom" autoComplete="given-name" maxLength={100} autoFocus {...form.field('prenom')} />
        <TextField label="Nom" autoComplete="family-name" maxLength={100} {...form.field('nom')} />
      </div>
      <TextField label="Téléphone" optional type="tel" autoComplete="tel" maxLength={20} {...form.field('tel')} />
    </AccountForm>
  )
}

export function EmailForm({ onDone, onCancel }) {
  const { user } = useAuth()
  const isStudent = user.role === 'etudiant'
  const form = useForm({
    initial: { email: '', current_password: '' },
    rules: { email: isStudent ? studentEmail : email, current_password: currentPassword },
    onSubmit: async (values) => {
      const { message } = await api.post('/account/email', { ...values, email: values.email.trim() })
      onDone(message)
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

export function PasswordForm({ onDone, onCancel }) {
  const form = useForm({
    initial: { password: '', password_confirmation: '', current_password: '' },
    rules: { password: newPassword, password_confirmation: samePassword, current_password: currentPassword },
    onSubmit: async (values) => onDone((await api.put('/account/password', values)).message),
  })

  return (
    <AccountForm form={form} submitLabel="Changer le mot de passe" onCancel={onCancel}>
      <div>
        <PasswordField
          label="Nouveau mot de passe"
          autoComplete="new-password"
          maxLength={72}
          autoFocus
          {...form.field('password')}
        />
        <PasswordRules value={form.values.password} />
      </div>
      <PasswordField
        label="Confirmer le nouveau mot de passe"
        autoComplete="new-password"
        maxLength={72}
        {...form.field('password_confirmation')}
      />
    </AccountForm>
  )
}
