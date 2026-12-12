import { Link, useNavigate, useSearchParams } from 'react-router'
import Alert from '../components/Alert.jsx'
import { PasswordField } from '../components/Field.jsx'
import PasswordRules from '../components/PasswordRules.jsx'
import SubmitButton from '../components/SubmitButton.jsx'
import { api } from '../lib/api.js'
import { useForm } from '../lib/useForm.js'
import { usePageTitle } from '../lib/usePageTitle.js'
import { newPassword, samePassword } from '../lib/validation.js'

export default function ResetPassword() {
  usePageTitle('Nouveau mot de passe')
  const [params] = useSearchParams()
  const navigate = useNavigate()
  const token = params.get('token')
  const email = params.get('email')

  const { values, field, handleSubmit, formError, pending } = useForm({
    initial: { password: '', password_confirmation: '' },
    rules: { password: newPassword, password_confirmation: samePassword },
    onSubmit: async (form) => {
      const { message } = await api.post('/reset-password', { ...form, token, email })
      navigate('/connexion', { replace: true, state: { notice: message, email } })
    },
  })

  if (!token || !email) {
    return (
      <>
        <h1>Lien incomplet</h1>
        <Alert>Ce lien de réinitialisation est incomplet. Ouvrez-le depuis l’e-mail reçu ou demandez-en un nouveau.</Alert>
        <p className="switch"><Link to="/mot-de-passe-oublie">Demander un nouveau lien</Link></p>
      </>
    )
  }

  return (
    <>
      <h1>Nouveau mot de passe</h1>
      <p className="lead">Pour le compte <strong>{email}</strong></p>
      <form onSubmit={handleSubmit} noValidate>
        <Alert>{formError}</Alert>
        <input type="hidden" name="username" autoComplete="username" value={email} readOnly />
        <div>
          <PasswordField label="Nouveau mot de passe" autoComplete="new-password" maxLength={72} {...field('password')} />
          <PasswordRules value={values.password} />
        </div>
        <PasswordField
          label="Confirmer le mot de passe"
          autoComplete="new-password"
          maxLength={72}
          {...field('password_confirmation')}
        />
        <SubmitButton pending={pending} pendingLabel="Enregistrement…">Enregistrer le mot de passe</SubmitButton>
      </form>
      <p className="switch"><Link to="/mot-de-passe-oublie">Demander un nouveau lien</Link></p>
    </>
  )
}
