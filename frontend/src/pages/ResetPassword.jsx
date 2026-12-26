import { KeyRound, ShieldCheck } from 'lucide-react'
import { Link, useNavigate, useSearchParams } from 'react-router'
import { useAuth } from '../auth/useAuth.js'
import Alert from '../components/Alert.jsx'
import { PasswordField } from '../components/Field.jsx'
import Modal from '../components/Modal.jsx'
import PasswordRules from '../components/PasswordRules.jsx'
import SubmitButton from '../components/SubmitButton.jsx'
import { useToast } from '../components/useToast.js'
import { api } from '../lib/api.js'
import { useForm } from '../lib/useForm.js'
import { usePageTitle } from '../lib/usePageTitle.js'
import { maskEmail, newPassword, samePassword } from '../lib/validation.js'
import { rich, t } from '../lib/i18n.js'

export default function ResetPassword() {
  usePageTitle(t('Nouveau mot de passe'))
  const [params] = useSearchParams()
  const navigate = useNavigate()
  const { user, setUser } = useAuth()
  const { notify } = useToast()
  const token = params.get('token')
  const email = params.get('email')

  const closeTarget = user ? '/mon-espace' : '/connexion'

  const { values, field, handleSubmit, formError, pending } = useForm({
    initial: { password: '', password_confirmation: '' },
    rules: {
      password: (value, all) => newPassword(value, { ...all, email }),
      password_confirmation: samePassword,
    },
    onSubmit: async (form) => {
      const { message } = await api.post('/reset-password', { ...form, token, email })
      // Resetting the password invalidates existing sessions; send user to login with confirmation.
      if (user) setUser(null)
      notify(message, 'success')
      navigate('/connexion', { replace: true, state: { notice: message, email } })
    },
  })

  if (!token || !email) {
    return (
      <>
        <h1>{t('Lien incomplet')}</h1>
        <Alert>{t('Ce lien de réinitialisation est incomplet ou expiré (valable 15 minutes). Ouvrez-le depuis l’e-mail reçu ou demandez-en un nouveau.')}</Alert>
        <p className="switch">
          <Link to={user ? '/mon-espace' : '/mot-de-passe-oublie'}>
            {user ? t('Retourner à mon espace') : t('Demander un nouveau lien')}
          </Link>
        </p>
      </>
    )
  }

  return (
    <>
      <h1>{t('Réinitialisation sécurisée')}</h1>
      <p className="lead">
        {rich('Complétez la fenêtre de réinitialisation pour définir un nouveau mot de passe pour {adresse}.', { adresse: <strong>{maskEmail(email)}</strong> })}
      </p>

      <Modal
        open
        title={t('Définir un nouveau mot de passe')}
        description={t('Compte : {email}', { email: maskEmail(email) })}
        onClose={() => navigate(closeTarget, { replace: true })}
      >
        <div className="modal-pill-row">
          <span className="badge badge-neutral">
            <KeyRound size={14} aria-hidden="true" />{' '}{t('Lien valable 15 minutes')}
          </span>
          <span className="badge badge-success">
            <ShieldCheck size={14} aria-hidden="true" />{' '}{t('Déconnecte les autres appareils')}
          </span>
        </div>

        <form className="modal-form" onSubmit={handleSubmit} noValidate>
          <Alert>{formError}</Alert>
          <input type="hidden" name="username" autoComplete="username" value={email} readOnly />
          <div>
            <PasswordField
              label={t('Nouveau mot de passe')}
              autoComplete="new-password"
              maxLength={72}
              autoFocus
              {...field('password')}
            />
            <PasswordRules value={values.password} />
          </div>
          <PasswordField
            label={t('Confirmer le mot de passe')}
            autoComplete="new-password"
            maxLength={72}
            {...field('password_confirmation')}
          />
          <div className="modal-actions">
            <SubmitButton pending={pending} pendingLabel={t('Enregistrement…')}>
              {t('Enregistrer le nouveau mot de passe')}
            </SubmitButton>
            <button
              type="button"
              className="button button-quiet"
              onClick={() => navigate(closeTarget, { replace: true })}
            >
              {t('Annuler')}
            </button>
          </div>
        </form>
      </Modal>
    </>
  )
}
